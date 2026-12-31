<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Listeners;

use Spatie\Blink\Blink as SpatieBlink;
use Statamic\Events\CollectionTreeSaved;
use Statamic\Events\EntryDeleted;
use Statamic\Events\EntrySaved;
use Statamic\Facades\Blink;
use UAMSWeb\Aether\Clinical\Computeds\ProviderPeople\ProviderLayerListingComputedValues;

/**
 * Forget the locations' regions kept for the providers' `regions` value (UAMS-Web/aether-clinical#472).
 *
 * A location takes its regions from its parent or facility, so any saved or deleted entry, or any
 * moved one, may change another location's answer, and all are forgotten.
 */
class ForgetLocationRegions
{
    /**
     * Empty the kept answers.
     *
     * @param  EntrySaved|EntryDeleted|CollectionTreeSaved  $event  The save, deletion or move.
     */
    public function handle(EntrySaved|EntryDeleted|CollectionTreeSaved $event): void
    {
        /** @var SpatieBlink $known */
        $known = Blink::store(ProviderLayerListingComputedValues::LOCATION_REGIONS);

        $known->flush();
    }
}
