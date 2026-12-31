<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Nppes;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;

/**
 * Classifies the primary code on an NPI record, and offers the codes that can replace it.
 *
 * The `clinical_specializations` collection is the source of which codes an individual may hold
 * (UAMS-Web/uams-statamic#276). It holds the individual side of the National Uniform Claim
 * Committee's code set (https://taxonomy.nucc.org/), and each entry's `code_valid` says whether
 * the code may be held or only groups others. It has no entry for an organization's code.
 */
final class IndividualTaxonomyCodes
{
    /**
     * "Student in an Organized Health Care Education/Training Program". The collection leaves it
     * out because it is not a specialty, so it is named here.
     */
    public const string STUDENT = '390200000X';

    private const string COLLECTION = 'clinical_specializations';

    /**
     * Classify the primary code among those on an NPI record.
     *
     * @param  list<NpiTaxonomyCode>  $codes  The codes `NppesRegistry::taxonomyCodes()` returned
     */
    public function classifyPrimary(array $codes): PrimaryTaxonomyStatus
    {
        $primary = array_find($codes, fn (NpiTaxonomyCode $code): bool => $code->primary);

        if ($primary === null) {
            return PrimaryTaxonomyStatus::None;
        }

        if ($primary->code === self::STUDENT) {
            return PrimaryTaxonomyStatus::Student;
        }

        $entry = $this->entry($primary->code);

        if (! $entry instanceof Entry) {
            return PrimaryTaxonomyStatus::NotIndividual;
        }

        return $entry->get('code_valid') === true
            ? PrimaryTaxonomyStatus::Individual
            : PrimaryTaxonomyStatus::Grouping;
    }

    /**
     * The entry of the national code set that holds a code, or null when there is none.
     */
    public function entry(string $code): ?Entry
    {
        $query = $this->codeSet();
        $query->where('code', $code);

        $entry = $query->first();

        return $entry instanceof Entry ? $entry : null;
    }

    /**
     * The entries a provider may pick to replace their primary code, by title.
     *
     * A UAMS extension is left out because the registry would refuse it, and so is a code that
     * only groups others.
     */
    public function replacements(): EntryQueryBuilder
    {
        $query = $this->codeSet();
        $query->where('code_valid', true);
        $query->orderBy('title');

        return $query;
    }

    /**
     * The published entries that belong to the national code set, without UAMS's extensions.
     */
    private function codeSet(): EntryQueryBuilder
    {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', self::COLLECTION);
        $query->where('extension_query', '!=', true);
        $query->whereStatus('published');

        return $query;
    }
}
