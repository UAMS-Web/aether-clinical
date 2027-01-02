<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Support;

use Composer\InstalledVersions;
use Illuminate\Support\Str;
use Statamic\Entries\Entry as EntryModel;
use Statamic\Facades\Blink;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Sites\Site as SiteModel;

/**
 * What says that something stored about a provider's card is still right, read without building the
 * person or anything else (UAMS-Web/aether-clinical#609).
 *
 * It holds the stored values of the person and of the entries the person links to, so a changed one
 * makes a new key with no event. What is worked out from somewhere else (a degree or credential
 * term, a parent location's city, a facility, a global setting) is covered by one shared version,
 * which is replaced when one of those is saved.
 */
final class ProviderCardMark
{
    /**
     * Where the shared version is kept.
     */
    private const string VERSION = 'aether-clinical::provider-card::version';

    /**
     * The shared version. A missing one, as after a flushed cache, is made new, so nothing stored
     * before is used again.
     */
    public static function version(): string
    {
        /** @var string */
        return Blink::once(self::VERSION, static fn (): mixed => cache()->rememberForever(self::VERSION, static fn (): string => Str::random(16)));
    }

    /**
     * Replace the shared version, which leaves every stored card unused.
     */
    public static function renew(): void
    {
        cache()->forever(self::VERSION, Str::random(16));
        Blink::forget(self::VERSION);
    }

    /**
     * Where the mark of one asset is kept, which `RenewProviderCardPortrait` changes.
     */
    public static function portraitKey(string $path): string
    {
        return 'aether-clinical::provider-card::portrait::'.\hash('sha256', $path);
    }

    /**
     * How long something is kept, in days, or `null` when nothing is to be stored.
     */
    public static function days(): ?int
    {
        $days = config('aether-clinical.provider_card_cache_days');
        $days = \is_numeric($days) ? (int) $days : 30;

        return $days > 0 && ! request()->isLivePreview() ? $days : null;
    }

    /**
     * The parts of a key that stand for one provider.
     *
     * @return list<mixed>
     */
    public static function of(EntryModel $person): array
    {
        return [
            // The code that reads and prints, and what decides the addresses
            InstalledVersions::getReference('uams-web/aether-clinical'),
            self::site(),
            config('app.key'),
            config('statamic.assets.image_manipulation'),
            self::version(),
            // The person and what the person links to, as stored
            $person->id(),
            $person->slug(),
            $person->status(),
            $person->data(),
            \array_map(static fn (string $path): mixed => cache()->get(self::portraitKey($path)), self::ids($person->get('portrait'))),
            \array_map(self::linked(...), self::ids($person->get('clinical_locations'))),
            \array_map(self::linked(...), self::ids($person->get('clinical_specializations'))),
            \array_map(self::linked(...), self::ids($person->get('expertise'))),
        ];
    }

    /**
     * The current site's handle and address, asked once for a request: with no current site set,
     * finding it tests the request's address against every site.
     *
     * @return array{mixed, mixed}
     */
    private static function site(): array
    {
        /** @var array{mixed, mixed} */
        return Blink::once('aether-clinical::provider-card-site', static function (): array {
            /** @var SiteModel $site */
            $site = Site::current();

            return [$site->handle(), $site->absoluteUrl()];
        });
    }

    /**
     * The state and stored values of a linked entry (a dated one goes public with no save), read once for a request however many people link to it.
     *
     * @return list<mixed>
     */
    private static function linked(string $id): array
    {
        /** @var list<mixed> */
        return Blink::once('aether-clinical::provider-card-linked::'.$id, static function () use ($id): array {
            $entry = Entry::find($id);

            return $entry instanceof EntryModel ? [$id, $entry->slug(), $entry->status(), $entry->data()] : [$id];
        });
    }

    /**
     * @return list<string>
     */
    private static function ids(mixed $value): array
    {
        return \array_values(\array_filter(\is_array($value) ? $value : [$value], \is_string(...)));
    }
}
