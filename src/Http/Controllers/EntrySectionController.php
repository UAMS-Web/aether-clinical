<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Site;
use Statamic\Http\Controllers\FrontendController;
use Statamic\Sites\Site as SiteContract;
use Statamic\View\View;
use UAMSWeb\Aether\Clinical\Sections\SectionStrategies;
use UAMSWeb\Aether\Clinical\Sections\SectionStrategy;

/**
 * Renders an entry's "virtual subpage" sections (UAMS-Web/uams-statamic-archive#1058):
 * `/{entry}/{section}` serves each relationship-derived section of an entry at its own
 * URL at any nesting depth. Which entries have sections, and which ones, is each
 * {@see SectionStrategy}'s to say (UAMS-Web/uams-statamic#160).
 *
 * This custom route bypasses Statamic's normal DataResponse pipeline, so it must
 * reproduce its guards itself: it renders the section ONLY for a published,
 * publicly-visible entry whose section resolves. Anything else, such as a draft,
 * a restricted entry, an entry with no sections, or a real page whose last URL segment
 * merely happens to be a section token (e.g. `/about/locations`), is **delegated to the
 * normal front end** ({@see FrontendController::index}) for the full URL, so the
 * route never discloses draft content and never 404s (shadows) a legitimate page.
 */
class EntrySectionController extends Controller
{
    /**
     * @param  SectionStrategies  $strategies  The kinds of entry that have section pages.
     */
    public function __construct(
        private readonly SectionStrategies $strategies
    ) {}

    /**
     * Render the section, or fall through to the normal front end.
     */
    public function __invoke(Request $request, string $entry, string $section): mixed
    {
        /** @var SiteContract $site */
        $site = Site::current();
        $siteHandle = $site->handle();

        if (is_string($siteHandle)) {
            foreach ($this->strategies->all() as $strategy) {
                $payload = $this->payload($strategy, $entry, $section, $siteHandle);

                if ($payload !== null) {
                    // The section is its own page, so the head names this address and not the entry's
                    return $this->renderSection($strategy->template(), [
                        'permalink' => $request->url(),
                        'robots_canonical_meta' => null,
                    ] + $payload);
                }
            }
        }

        // Not a renderable section: behave exactly like the Statamic catch-all
        // for the full URL. Render a real page (incl. one whose last segment is a
        // section token), and 404 / protect draft or restricted content.
        return app(FrontendController::class)->index($request);
    }

    /**
     * Whether the entry may be rendered publicly: published and not
     * editors-only or password-protected. Mirrors the front-end publish + visibility
     * gate (UAMS-Web/uams-statamic-archive#223) the custom route would otherwise bypass.
     */
    public function isPubliclyRenderable(Entry $entry): bool
    {
        return $entry->status() === 'published'
            && $entry->value('editors_only') !== true
            && $entry->value('password_protected') !== true;
    }

    /**
     * One strategy's data for the address, or null when it has no public page there.
     *
     * @param  SectionStrategy  $strategy  The strategy to ask.
     * @param  string  $path  The address before the section.
     * @param  string  $section  The section's token.
     * @param  string  $site  The handle of the current site.
     * @return array<string, mixed>|null
     */
    private function payload(SectionStrategy $strategy, string $path, string $section, string $site): ?array
    {
        $found = $strategy->find($path, $site);

        return $found instanceof Entry && $this->isPubliclyRenderable($found)
            ? $strategy->resolve($found, $section)
            : null;
    }

    /**
     * Render the section view through the front-end View pipeline (layout +
     * cascade + augmentation of the loaded entry), mirroring
     * {@see FrontendController::route}.
     *
     * @param  string  $template  The strategy's section view.
     * @param  array<string, mixed>  $payload
     */
    private function renderSection(string $template, array $payload): Response
    {
        $load = $payload['load'] ?? null;

        // The fluent View setters return $this but are untyped in the stubs, so
        // apply them as statements on the one typed instance rather than chaining.
        /** @var View $view */
        $view = app(View::class);
        $view->template($template);
        $view->layout(config('statamic.system.layout', 'layout'));
        $view->with($payload);
        $view->cascadeContent(is_string($load) ? EntryFacade::find($load) : null);

        return response($view->render(), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
