<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Listeners;

use Statamic\Entries\Entry;
use Statamic\Events\CollectionTreeSaved;
use Statamic\Events\EntryDeleted;
use Statamic\Events\EntrySaved;
use Statamic\Events\GlobalVariablesSaved;
use Statamic\Events\TermDeleted;
use Statamic\Events\TermSaved;
use Statamic\Structures\CollectionTree;
use UAMSWeb\Aether\Clinical\Support\ProviderCardMark;

/**
 * Replace the stored provider cards' shared version when something a card reads through another
 * entry or setting changes (UAMS-Web/aether-clinical#609).
 *
 * A person's own save is not one: it changes that person's key only.
 */
class RenewProviderCardVersion
{
    /**
     * The collections whose entries a card reads.
     */
    private const array COLLECTIONS = ['clinical_locations', 'clinical_specializations', 'clinical_expertise', 'points_of_interest'];

    /**
     * @param  EntrySaved|EntryDeleted|TermSaved|TermDeleted|GlobalVariablesSaved|CollectionTreeSaved  $event  The change.
     */
    public function handle(EntrySaved|EntryDeleted|TermSaved|TermDeleted|GlobalVariablesSaved|CollectionTreeSaved $event): void
    {
        if ($event instanceof EntrySaved || $event instanceof EntryDeleted) {
            /** @var Entry $entry */
            $entry = $event->entry;

            if (! \in_array($entry->collectionHandle(), self::COLLECTIONS, true)) {
                return;
            }
        }

        if ($event instanceof CollectionTreeSaved) {
            /** @var CollectionTree $tree */
            $tree = $event->tree;

            if (! \in_array($tree->handle(), self::COLLECTIONS, true)) {
                return;
            }
        }

        ProviderCardMark::renew();
    }
}
