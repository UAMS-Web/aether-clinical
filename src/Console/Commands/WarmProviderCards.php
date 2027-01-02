<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Statamic\Entries\Entry as EntryModel;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blink;
use Statamic\Facades\Entry;
use Statamic\Stache\Query\EntryQueryBuilder;

/**
 * Renders the card of each provider who can be listed, so the first visitor of a page finds it stored
 * (UAMS-Web/aether-clinical#591). Run it in the deploy steps and after an import. A card already
 * stored is not rendered again, so an interrupted run is simply run again.
 */
#[Description('Store the HTML of each provider card before a visitor asks for it')]
#[Signature('clinical:warm-provider-cards {--offset=0 : Providers to skip} {--limit=0 : Providers to do, 0 for all}')]
class WarmProviderCards extends Command
{
    /**
     * The two forms the cards are listed in: with the filter values of an area's page, and without.
     */
    private const array VARIANTS = [
        '{{ include:find_a_doc/provider_cards :providers="providers" }}',
        '{{ include:find_a_doc/provider_cards :providers="providers" fad_facet="true" }}',
    ];

    public function handle(): int
    {
        /** @var EntryQueryBuilder $query */
        $query = Entry::query();
        $query->where('collection', 'people');
        $query->where('clinical_provider_profile_eligible_query', true);
        $query->whereStatus('published');
        $query->orderBy('slug');

        /** @var Collection<int, EntryModel> $people */
        $people = $query->get();

        $limit = (int) $this->option('limit');
        $people = $people->slice((int) $this->option('offset'), $limit > 0 ? $limit : null);

        $this->withProgressBar($people->chunk(25), function (Collection $chunk): void {
            foreach (self::VARIANTS as $template) {
                Antlers::parse($template, ['providers' => $chunk->values()->all()], true);
            }

            // What was read for these cards is not needed for the next ones
            Blink::flush();
        });

        $this->newLine();
        $this->info(sprintf('Stored the cards of %d providers.', $people->count()));

        return self::SUCCESS;
    }
}
