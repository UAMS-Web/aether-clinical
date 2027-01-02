<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Statamic\Entries\Entry as EntryModel;
use Statamic\Facades\Entry;
use Statamic\Fields\Value;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Clinical\Support\ProviderCardMark;

/**
 * Stores the HTML of one provider card, as `{{ provider_card_cache }}card{{ /provider_card_cache }}`
 * (UAMS-Web/aether-clinical#591). A card costs far more to render than to read back, and a section
 * can list hundreds.
 *
 * The key is made from stored values ({@see ProviderCardMark}), so nothing has to clear a stored
 * card: a change to the person or to an entry the person links to makes a new key. Who is listed is
 * decided by the caller, never from the store. Anything without a stored person behind it renders as
 * it did, and so does a card that `provider_card_list` stores itself.
 */
final class ProviderCardCache extends Tags
{
    public const string PREFIX = 'aether-clinical::provider-card::';

    /**
     * The context value `provider_card_list` sets, so the card is not stored twice.
     */
    public const string STORED_BY_LIST = 'provider_card_stored_by_list';

    public function index(): string
    {
        $days = ProviderCardMark::days();
        $key = $days === null || $this->context->get(self::STORED_BY_LIST) ? null : $this->key();

        if ($key === null) {
            return (string) $this->parse();
        }

        /** @var string */
        return cache()->remember($key, now()->addDays((int) $days), fn (): string => (string) $this->parse());
    }

    /**
     * The key of the card, or `null` when it is not a stored person's.
     */
    private function key(): ?string
    {
        $id = $this->plain($this->context->get('id'));
        $person = \is_string($id) && $id !== '' ? Entry::find($id) : null;

        if (! $person instanceof EntryModel || $person->collectionHandle() !== 'people') {
            return null;
        }

        return self::PREFIX.\hash('sha256', \serialize([
            $this->content,
            // How the caller asked for it
            $this->plain($this->context->get('fad_facet')),
            $this->plain($this->context->get('hide_locations')),
            $this->plain($this->context->get('card_class')),
            $this->plain($this->context->get('profile_url')),
            ...ProviderCardMark::of($person),
        ]));
    }

    private function plain(mixed $value): mixed
    {
        return $value instanceof Value ? $value->raw() ?? $value->value() : $value;
    }
}
