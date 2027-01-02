<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Composer\InstalledVersions;
use Statamic\Entries\Entry as EntryModel;
use Statamic\Facades\Blink;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Fields\Value;
use Statamic\Sites\Site as SiteModel;
use Statamic\Tags\Tags;

/**
 * Stores the HTML of one provider card, as `{{ provider_card_cache }}card{{ /provider_card_cache }}`
 * (UAMS-Web/aether-clinical#591).
 *
 * The key is made from what the card prints, so nothing has to clear a stored card: a change to the
 * person, to the portrait's asset, to an assigned location, to a specialization or an area of
 * expertise, to the card's template, to the site or to the add-on makes a new key. Who is listed is decided by the caller,
 * never from the store. Anything without a stored person behind it renders as it did.
 */
final class ProviderCardCache extends Tags
{
    public const string PREFIX = 'aether-clinical::provider-card::';

    public function index(): string
    {
        $key = $this->key();

        if ($key === null) {
            return (string) $this->parse();
        }

        $days = config('aether-clinical.provider_card_cache_days');

        return cache()->remember(
            $key,
            now()->addDays(\is_numeric($days) ? (int) $days : 30),
            fn (): string => (string) $this->parse(),
        );
    }

    /**
     * Where the mark of one asset is kept, which `RenewProviderCardPortrait` changes.
     */
    public static function portraitKey(string $path): string
    {
        return self::PREFIX.'portrait::'.\hash('sha256', $path);
    }

    /**
     * The key of the card, or `null` when it is not to be stored.
     */
    private function key(): ?string
    {
        $days = config('aether-clinical.provider_card_cache_days');

        if ((\is_numeric($days) && (int) $days <= 0) || request()->isLivePreview()) {
            return null;
        }

        $id = $this->plain($this->context->get('id'));
        $person = \is_string($id) && $id !== '' ? Entry::find($id) : null;

        if (! $person instanceof EntryModel || $person->collectionHandle() !== 'people') {
            return null;
        }

        $parts = [
            // The code and the template that print the card
            InstalledVersions::getReference('uams-web/aether-clinical'),
            $this->content,
            // Where it is printed, and what decides the image addresses
            $this->site(),
            config('app.key'),
            config('statamic.assets.image_manipulation'),
            // How the caller asked for it
            $this->plain($this->context->get('fad_facet')),
            $this->plain($this->context->get('hide_locations')),
            $this->plain($this->context->get('card_class')),
            $this->plain($this->context->get('profile_url')),
            // The person, and the values worked out from other entries and terms
            $person->id(),
            $person->slug(),
            $person->url(),
            $person->published(),
            $person->data(),
            \array_map(static fn (string $path): mixed => cache()->get(self::portraitKey($path)), $this->ids($person->get('portrait'))),
            $this->plain($this->context->get('fad_facet')) ? $this->computed($person, 'regions') : null,
            $this->computed($person, 'display_name_full_with_clinical_credentials'),
            $this->computed($person, 'display_name_short_with_prefix'),
            $this->computed($person, 'clinical_title'),
            \array_map($this->location(...), $this->ids($person->get('clinical_locations'))),
            \array_map($this->linked(...), $this->ids($person->get('clinical_specializations'))),
            \array_map($this->linked(...), $this->ids($person->get('expertise'))),
        ];

        return self::PREFIX.\hash('sha256', \serialize($parts));
    }

    /**
     * The current site's handle and address, asked once for a request: with no current site set,
     * finding it tests the request's address against every site.
     *
     * @return array{mixed, mixed}
     */
    private function site(): array
    {
        /** @var array{mixed, mixed} */
        return Blink::once(self::PREFIX.'site', static function (): array {
            /** @var SiteModel $site */
            $site = Site::current();

            return [$site->handle(), $site->absoluteUrl()];
        });
    }

    /**
     * What a card prints of one location, read once for a request however many people are there.
     *
     * @return list<mixed>
     */
    private function location(string $id): array
    {
        /** @var list<mixed> */
        return Blink::once(self::PREFIX.'location::'.$id, function () use ($id): array {
            $location = Entry::find($id);

            if (! $location instanceof EntryModel) {
                return [$id];
            }

            return [
                $id,
                $location->published(),
                $location->get('editors_only'),
                $location->value('title'),
                $location->value('regions'),
                $this->computed($location, 'resolved_city'),
                $this->computed($location, 'is_mobile_unit'),
            ];
        });
    }

    /**
     * The slug and state of a specialization or an area of expertise, read once for a request.
     *
     * @return list<mixed>
     */
    private function linked(string $id): array
    {
        /** @var list<mixed> */
        return Blink::once(self::PREFIX.'linked::'.$id, function () use ($id): array {
            $entry = Entry::find($id);

            return $entry instanceof EntryModel ? [$id, $entry->slug(), $entry->published()] : [$id];
        });
    }

    private function computed(EntryModel $entry, string $handle): mixed
    {
        return $this->plain($entry->value($handle));
    }

    private function plain(mixed $value): mixed
    {
        return $value instanceof Value ? $value->raw() ?? $value->value() : $value;
    }

    /**
     * @return list<string>
     */
    private function ids(mixed $value): array
    {
        return \array_values(\array_filter(\is_array($value) ? $value : [$value], \is_string(...)));
    }
}
