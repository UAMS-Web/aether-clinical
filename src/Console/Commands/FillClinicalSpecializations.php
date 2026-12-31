<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;
use Throwable;
use UAMSWeb\Aether\Clinical\Nppes\IndividualTaxonomyCodes;
use UAMSWeb\Aether\Clinical\Nppes\NpiTaxonomyCode;
use UAMSWeb\Aether\Clinical\Nppes\NppesException;
use UAMSWeb\Aether\Clinical\Nppes\NppesRegistry;
use UAMSWeb\Aether\Clinical\Nppes\PrimaryTaxonomyStatus;
use UAMSWeb\Aether\People\Support\TraineeType;

/**
 * Compare each provider's Clinical Specialization with the primary taxonomy code on their NPI
 * record, and with `--write` fill the empty ones (UAMS-Web/aether-clinical#363).
 *
 * A provider here is a person the Clinical Specialization field applies to and who has a stored
 * `npi`. A field that already holds a value is never changed, and neither is an entry with unpublished
 * changes, whose publishing would replace whatever was written to the published entry.
 */
#[Description("Compare each provider's Clinical Specialization with the primary taxonomy on their NPI record")]
#[Signature('nppes:fill-specializations {--write : Fill the empty fields}')]
class FillClinicalSpecializations extends Command
{
    private const string FIELD = 'clinical_specializations';

    private const string FILL = 'fill';

    private const string DIFFERS = 'differs';

    private const string RIGHT = 'already right';

    private const string UNPUBLISHED = 'has unpublished changes';

    private const string NO_ANSWER = 'no answer';

    private const string FAILED = 'lookup or save failed';

    /**
     * Report each provider under one heading, and write when asked to.
     *
     * @return int The exit status: a failure when any provider could not be looked up or saved
     */
    public function handle(NppesRegistry $registry, IndividualTaxonomyCodes $codes): int
    {
        $write = $this->option('write') === true;
        $report = [self::FILL => [], self::UNPUBLISHED => [], self::DIFFERS => [], self::NO_ANSWER => [], self::FAILED => [], self::RIGHT => []];

        foreach ($this->providers() as $person) {
            [$heading, $detail] = $this->compare($person, $registry, $codes, $write);
            $line = sprintf('%s [%s]%s', $this->text($person->get('title')), $this->text($person->id()), $detail === '' ? '' : ': '.$detail);
            $report[$heading][] = $line;

            // Say each write as it happens, so a run that stops partway still shows what changed
            if ($write && $heading === self::FILL) {
                $this->line('Saved '.$line);
            }
        }

        foreach ($report as $heading => $lines) {
            $label = $heading === self::FILL ? ($write ? 'filled' : 'would fill') : $heading;
            $this->info(sprintf('%s (%d)', ucfirst($label), count($lines)));

            foreach ($lines as $line) {
                $this->line('  '.$line);
            }
        }

        return $report[self::FAILED] === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * The heading one provider belongs under, and what to say beside their name.
     *
     * @return array{string, string}
     */
    private function compare(Entry $person, NppesRegistry $registry, IndividualTaxonomyCodes $codes, bool $write): array
    {
        try {
            $record = $registry->taxonomyCodes($this->text($person->get('npi')));
        } catch (NppesException $nppesException) {
            return [self::FAILED, $nppesException->getMessage()];
        }

        if ($record === null) {
            return [self::NO_ANSWER, 'the registry has no record of the NPI'];
        }

        $status = $codes->classifyPrimary($record);
        $code = array_find($record, static fn (NpiTaxonomyCode $code): bool => $code->primary)->code ?? '';
        $entry = $status === PrimaryTaxonomyStatus::Individual ? $codes->entry($code) : null;

        if (! $entry instanceof Entry) {
            return [self::NO_ANSWER, match ($status) {
                PrimaryTaxonomyStatus::Student => sprintf('%s is the student code', $code),
                PrimaryTaxonomyStatus::Grouping => sprintf('%s only groups other codes', $code),
                PrimaryTaxonomyStatus::None => 'the record marks no primary code',
                default => sprintf('no Clinical Specialization entry for %s', $code),
            }];
        }

        // Anything stored counts as a value, an entry ID or not
        $held = array_values(array_filter((array) $person->get(self::FIELD), static fn (mixed $value): bool => $value !== null && $value !== ''));
        $id = $this->text($entry->id());

        if ($held === [$id]) {
            return [self::RIGHT, ''];
        }

        if ($held !== []) {
            return [self::DIFFERS, sprintf('the primary code is %s', $code)];
        }

        if ($person->revisionsEnabled() && $person->hasWorkingCopy()) {
            return [self::UNPUBLISHED, sprintf('publish or discard them, then fill %s', $code)];
        }

        if ($write) {
            $person->set(self::FIELD, [$id]);

            try {
                $saved = $person->save() !== false;
            } catch (Throwable $throwable) {
                report($throwable);
                $saved = false;
            }

            if (! $saved) {
                return [self::FAILED, sprintf('%s was not saved', $code)];
            }
        }

        return [self::FILL, $code];
    }

    /**
     * The people the field applies to who have an NPI, each once. A localization is left out,
     * since the field is not localized.
     *
     * @return iterable<Entry>
     */
    private function providers(): iterable
    {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', 'people');

        $found = $query->get();

        foreach (is_iterable($found) ? $found : [] as $person) {
            if ($person instanceof Entry && ! $person->hasOrigin() && $this->isProvider($person)) {
                yield $person;
            }
        }
    }

    /**
     * Whether the Clinical Specialization field applies to a person and an NPI is stored.
     */
    private function isProvider(Entry $person): bool
    {
        $type = $person->get(TraineeType::FIELD);

        return $this->text($person->get('npi')) !== ''
            && filter_var($person->get('clinical_role_query'), FILTER_VALIDATE_BOOLEAN)
            && filter_var($person->get('direct_patient_care_query'), FILTER_VALIDATE_BOOLEAN)
            && ! TraineeType::isResident($type)
            && ! in_array('fellow', (array) $type, true);
    }

    /**
     * A stored value as trimmed text; empty for anything that is neither text nor a whole number.
     */
    private function text(mixed $value): string
    {
        return is_string($value) || is_int($value) ? trim((string) $value) : '';
    }
}
