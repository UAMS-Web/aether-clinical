<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Listeners;

use Illuminate\Support\Str;
use Statamic\Assets\Asset;
use Statamic\Events\AssetDeleted;
use Statamic\Events\AssetReuploaded;
use Statamic\Events\AssetSaved;
use UAMSWeb\Aether\Clinical\Support\ProviderCardMark;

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
        /** @var Asset $asset */
        $asset = $event->asset;
        $path = $asset->path();

        if (\is_string($path)) {
            cache()->forever(ProviderCardMark::portraitKey($path), Str::random(16));
        }
    }
}
