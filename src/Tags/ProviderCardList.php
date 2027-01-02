<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Statamic\Contracts\Data\Augmentable;
use Statamic\Entries\Entry as EntryModel;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Clinical\Support\ProviderCardMark;
use UAMSWeb\Aether\People\Support\ListNormalizer;

/**
 * Prints the card of each provider of a list, as
 * `{{ provider_card_list :providers="providers" }}card{{ /provider_card_list }}`
 * (UAMS-Web/aether-clinical#609).
 *
 * A stored card is printed without building the person: a template loop over the people would build
 * every field of every one of them before the card inside it was looked for. The pair is parsed only
 * for a person who has no stored card, and gets that person's values as a loop would give them.
 */
final class ProviderCardList extends Tags
{
    private const string PREFIX = 'aether-clinical::provider-card::';

    public function index(): string
    {
        $days = ProviderCardMark::days();
        $html = '';

        foreach ((new ListNormalizer)->normalize($this->params->get('providers')) as $person) {
            if ($days === null || ! $person instanceof EntryModel || $person->collectionHandle() !== 'people') {
                $html .= $this->card($person);

                continue;
            }

            $key = self::PREFIX.\hash('sha256', \serialize([
                $this->content,
                (bool) $this->context->get('fad_facet'),
                (bool) $this->context->get('hide_locations'),
                ...ProviderCardMark::of($person),
            ]));

            /** @var string $stored */
            $stored = cache()->remember($key, now()->addDays($days), fn (): string => $this->card($person));
            $html .= $stored;
        }

        return $html;
    }

    /**
     * The pair parsed for one person. The card inside is stored by this tag, not by its own.
     */
    private function card(mixed $person): string
    {
        $this->context->put(ProviderCardCache::STORED_BY_LIST, true);

        return (string) $this->parseLoop([$person instanceof Augmentable ? $person->toDeferredAugmentedArray() : $person]);
    }
}
