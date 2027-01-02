<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Listeners;

use Statamic\Events\AssetDeleted;
use Statamic\Events\AssetReuploaded;
use Statamic\Events\AssetSaved;
use UAMSWeb\Aether\Clinical\Tags\ProviderCardCache;

/**
 * Give a changed asset a new mark in the stored provider cards' keys (UAMS-Web/aether-clinical#591).
 *
 * A portrait's focal point is kept on the asset, not on the person, and it changes the addresses of
 * the card's images. The mark is read by path, so a stored card needs no asset lookup.
 */
class RenewProviderCardPortrait
{
    /**
     * @param  AssetSaved|AssetReuploaded|AssetDeleted  $event  The change to an asset.
     */
    public function handle(AssetSaved|AssetReuploaded|AssetDeleted $event): void
    {
        cache()->forever(ProviderCardCache::portraitKey((string) $event->asset->path()), bin2hex(random_bytes(8)));
    }
}
