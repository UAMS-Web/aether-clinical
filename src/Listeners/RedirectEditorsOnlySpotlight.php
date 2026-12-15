<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Listeners;

use Illuminate\Http\Response;
use Statamic\Entries\Collection;
use Statamic\Entries\Entry;
use Statamic\Events\ResponseCreated;
use Statamic\Sites\Site;
use UAMSWeb\Aether\Clinical\Support\Spotlights\HiddenSpotlights;

/**
 * Sends a reader who may not open an "Editors Only" provider's spotlight to the collection's
 * landing page, else the site root, and keeps the page an editor opens out of the static cache.
 */
final readonly class RedirectEditorsOnlySpotlight
{
    public function __construct(private HiddenSpotlights $spotlights) {}

    /**
     * Rewrite the rendered response of a hidden spotlight.
     */
    public function handle(ResponseCreated $event): void
    {
        // A live preview is the editor looking at what they are editing
        if (request()->isLivePreview()) {
            return;
        }

        $entry = $event->data;
        $response = $event->response;

        if (! $entry instanceof Entry || ! $response->isSuccessful() || ! $this->spotlights->isHidden($entry)) {
            return;
        }

        if ($this->spotlights->mayOpen()) {
            // Never cache the page an editor sees: the next reader of the URL may be the public
            $response->headers->set('X-Statamic-Private', 'true');

            return;
        }

        $response->setStatusCode(Response::HTTP_FOUND);
        $response->headers->set('Location', $this->destination($entry));
        $response->setContent('');
    }

    /**
     * The published mount of the entry's collection, else the root of its site.
     */
    private function destination(Entry $entry): string
    {
        $collection = $entry->collection();
        $mount = $collection instanceof Collection ? $collection->mount() : null;
        $url = $mount instanceof Entry && $mount->status() === 'published' ? $mount->url() : null;

        if (\is_string($url) && $url !== '') {
            return $url;
        }

        $site = $entry->site();
        $url = $site instanceof Site ? $site->url() : null;

        return \is_string($url) && $url !== '' ? $url : '/';
    }
}
