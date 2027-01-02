<?php

declare(strict_types=1);

use Illuminate\View\FileViewFinder;
use Statamic\Assets\AssetContainer as AssetContainerInstance;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Fields\FieldsetRepository;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\CspNonceStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\FormatPhoneStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\PassThroughStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * The provider profile's area and location cards, its primary location mark, and the headings
 * it lists under "On this page" (UAMS-Web/aether-clinical#489).
 *
 * @command  vendor/bin/pest tests/Integration/Views/ProviderProfileSectionsTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('clinical');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    mustBe(FileViewFinder::class, app('view')->getFinder(), 'the view finder')->prependLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');

    // The add-on's own cards, ahead of the stand-ins for them
    mustBe(FileViewFinder::class, app('view')->getFinder(), 'the view finder')->prependLocation(dirname(__DIR__, 3).'/resources/views');

    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('statamic.tags')->put('csp_nonce', CspNonceStandIn::class);
    app('statamic.modifiers')->put('format_phone', FormatPhoneStandIn::class);
    app(FieldsetRepository::class)->setDirectory(dirname(__DIR__, 2).'/Fixtures/HostFieldsets');

    // The host's asset container, which the location blueprint's image fields name
    config()->set('filesystems.disks.images', ['driver' => 'local', 'root' => sys_get_temp_dir().'/profile-sections-'.uniqid('', true), 'url' => '/images']);
    $container = mustBe(AssetContainerInstance::class, AssetContainer::make('images'), 'the asset container');
    $container->disk('images');
    $container->save();

    foreach (['people', 'clinical_expertise', 'clinical_locations'] as $handle) {
        $collection = CollectionFacade::make($handle);
        $collection->title($handle);
        $collection->routes('/'.$handle.'/{slug}');
        $collection->save();
    }
});

/**
 * Save one published entry whose id is its slug.
 *
 * @param  array<string, mixed>  $data
 */
function profileSectionsEntry(string $collection, string $slug, array $data): void
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection($collection);
    $entry->id($slug);
    $entry->slug($slug);
    $entry->published(true);
    $entry->data($data);
    $entry->saveQuietly();
}

/**
 * The profile of a provider related to every saved area and location, plus the given values.
 *
 * @param  array<string, mixed>  $scope
 */
function profileSectionsHtml(array $scope = []): string
{
    $related = [];
    foreach (['expertise' => 'clinical_expertise', 'clinical_locations' => 'clinical_locations'] as $field => $collection) {
        /** @var EntryQueryBuilder $query */
        $query = Entry::query();
        $query->where('collection', $collection);
        $related[$field] = $query;
    }

    return str_replace('&nbsp;', ' ', (string) Antlers::parse('{{ partial:people/provider/profile }}', [...$related, ...$scope], true));
}

it('shows areas of expertise and locations as cards, the first location marked primary', function (): void {
    profileSectionsEntry('clinical_expertise', 'heart', ['title' => 'Heart Care', 'excerpt' => 'Care for the heart.']);
    profileSectionsEntry('clinical_expertise', 'lung', ['title' => 'Lung Care']);
    profileSectionsEntry('clinical_locations', 'first', ['title' => 'First Clinic', 'phone' => '+15016867000']);
    profileSectionsEntry('clinical_locations', 'second', ['title' => 'Second Clinic']);

    // The person's own excerpt must not describe a card whose entry has none
    $html = profileSectionsHtml(['excerpt' => 'Person text']);

    expect(substr_count($html, 'expertise-card'))->toBe(2)
        ->and($html)->toContain('Care for the heart.')
        ->not->toContain('Person text')
        ->toContain('tel:+15016867000')
        ->and(substr_count($html, 'Primary Location</span>'))->toBe(1)
        ->and($html)->toMatch('~First Clinic</a>\s*<span class="subtitle"><span class="sr-only">, </span>Primary Location</span>\s*</h3>.*Second Clinic~s')
        // Both lists are centered, as on the WordPress profile
        ->not->toContain('card-align-left');
});

it('marks only the headings of the sections that rendered for "On this page"', function (): void {
    profileSectionsEntry('clinical_locations', 'first', ['title' => 'First Clinic']);

    $html = profileSectionsHtml(['bio' => '<p>Biography.</p>']);

    preg_match_all('/<h2 data-jump-link="([^"]*)"/', $html, $found);

    expect($found[1])->toBe(['About', 'Locations'])
        ->and($html)->toContain('<!--jump-links-->');
});

it('orders the headings as the WordPress provider page does', function (): void {
    profileSectionsEntry('clinical_expertise', 'heart', ['title' => 'Heart Care']);
    profileSectionsEntry('clinical_locations', 'first', ['title' => 'First Clinic']);

    $html = profileSectionsHtml([
        'bio' => '<p>Biography.</p>',
        'clinical_focus' => '<p>Focus.</p>',
        'member_of' => [['organization' => 'State Society']],
        'awards' => [['title' => 'Award']],
        'conditions' => [['title' => 'Asthma']],
        'treatments' => [['title' => 'Physical therapy']],
    ]);

    preg_match_all('/<h2\b[^>]* data-jump-link="([^"]*)"/', $html, $found);

    expect($found[1])->toBe(['About', 'Credentials', 'Awards', 'Conditions', 'Treatments &amp; Procedures', 'Areas of Expertise', 'Locations']);
});

it('heads the credentials as the WordPress provider page does', function (): void {
    foreach (['certifications_by_kind', 'certification_heading'] as $modifier) {
        app('statamic.modifiers')->put($modifier, PassThroughStandIn::class);
    }

    $html = profileSectionsHtml([
        'certifications' => [['activity' => 'Board Certification']],
        'member_of' => [['organization' => 'State Society']],
    ]);

    expect($html)->toContain('>Professional Certifications</h3>', '>Associations</h3>')
        ->not->toContain('Professional Memberships');
});

it('names the parent inside the heading of a location card', function (array $parent, string $expected): void {
    $html = (string) Antlers::parse('{{ partial:clinical_locations/card }}', ['title' => 'Sickbay', 'url' => '/location/sickbay', ...$parent], true);

    preg_match('~<h2 class="card-title h5">.*?</h2>~s', $html, $heading);

    expect(trim(strip_tags($heading[0] ?? '')))->toMatch($expected)
        ->and($html)->not->toContain('<p class="card-parent"');
})->with([
    'none' => [[], '~^Sickbay$~'],
    'linked' => [['parent_location_name' => 'Main Hospital', 'parent_location_url' => '/location/main-hospital'], '~^Sickbay\s+\(Part of Main Hospital\)$~'],
    'with "the"' => [['parent_location_name' => 'Main Hospital', 'parent_location_prepend_the' => true], '~^Sickbay\s+\(Part of the Main Hospital\)$~'],
]);
