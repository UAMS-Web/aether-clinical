<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Statamic\Tags\Tags;
use UAMSWeb\Aether\Clinical\Support\EntryOptions;

/**
 * The options of a filter list over one collection, without loading its entries.
 *
 * ```
 * {{ clinical_entry_options from="clinical_services" }}{{ slug }} {{ title }}{{ /clinical_entry_options }}
 * ```
 *
 * `from` is the collection handle, `site` a site other than the current one, and
 * `hide_editors_only="true"` leaves "Editors Only" entries out. Each row also
 * carries `alternate_name` as stored, without its disabled rows.
 */
final class ClinicalEntryOptions extends Tags
{
    /**
     * The published entries of the collection, in title order.
     *
     * @return list<array{slug: string, title: string, alternate_name: mixed}>
     */
    public function index(): array
    {
        $from = $this->params->get('from');
        if (! \is_string($from) || $from === '') {
            return [];
        }

        $site = $this->params->get('site');

        return EntryOptions::for(
            $from,
            \is_string($site) && $site !== '' ? $site : null,
            (bool) $this->params->bool('hide_editors_only', false),
        );
    }
}
