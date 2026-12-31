<?php

declare(strict_types=1);

use Illuminate\View\FileViewFinder;
use Statamic\Entries\Collection as CollectionInstance;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Stache;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\Taxonomies\Taxonomy as TaxonomyInstance;
use Statamic\Taxonomies\Term as TermInstance;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\PassThroughStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * An area of expertise page filters its providers by clinical title and region and its locations by
 * region, with Find-a-Doc's markup (UAMS-Web/aether-clinical#538). The site's `fadFilter` script does
 * the filtering; these tests cover what it reads.
 *
 * @command  vendor/bin/pest tests/Integration/Views/ExpertiseRelatedFiltersTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    $finder = mustBe(FileViewFinder::class, app('view')->getFinder(), 'the view finder');
    $finder->prependLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    $finder->prependLocation(dirname(__DIR__, 3).'/resources/views');
    foreach (['regions', 'location_types'] as $handle) {
        mustBe(TaxonomyInstance::class, Taxonomy::make($handle), 'the taxonomy')->save();
    }
    foreach (['northwest' => 'Northwest Arkansas', 'central' => 'Central Arkansas'] as $slug => $title) {
        $term = mustBe(TermInstance::class, Term::make($slug), 'a term')->taxonomy('regions');
        $term->dataForLocale('default', ['title' => $title]);
        $term->save();
    }
    mustBe(CollectionInstance::class, Collection::make('clinical_specializations'), 'the collection')->save();
    foreach ([
        'surgery' => ['title' => 'Surgery', 'title_occupation' => 'Surgeon'],
        'cardiology' => ['title' => 'Cardiology', 'title_occupation' => 'Cardiologist'],
        'allergy' => ['title' => 'Allergy', 'title_occupation' => 'Allergist'],
    ] as $slug => $data) {
        mustBe(EntryInstance::class, Entry::make(), 'an entry')->collection('clinical_specializations')->id($slug)->slug($slug)->data($data)->save();
    }
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('statamic.modifiers')->put('clinical_provider_eligible', PassThroughStandIn::class);
});

/**
 * The given number of providers, each a surgeon in Central Arkansas, the last also a cardiologist.
 *
 * @return list<array<string, mixed>>
 */
function filteredProviders(int $count): array
{
    return array_map(static fn (int $number): array => [
        'title' => sprintf('Sorting name %02d', $number),
        'url' => "/people/provider-{$number}",
        'display_name_full_with_clinical_credentials' => ['text' => sprintf('Provider %02d, M.D.', $number)],
        'clinical_locations' => [],
        'clinical_specializations' => $number === $count
            ? [['id' => 'surgery', 'slug' => 'surgery'], ['id' => 'cardiology', 'slug' => 'cardiology']]
            : [['id' => 'surgery', 'slug' => 'surgery']],
        'regions' => [['slug' => 'central']],
    ], range(1, $count));
}

/**
 * Render the related sections of an area, or of a clinical resource, with the white space between tags removed.
 *
 * @param  array<string, mixed>  $page
 */
function areaFiltersHtml(array $page, string $view = 'clinical_expertise/related'): string
{
    $html = (string) Antlers::parse('{{ partial:'.$view.' }}', $page + ['title' => 'Heart Care', 'url' => '/expertise/heart'], true);

    return (string) preg_replace('/>\s+</', '><', $html);
}

it('prints the provider filter of Find-a-Doc between the heading and the cards', function (): void {
    $html = areaFiltersHtml(['clinical_providers' => filteredProviders(2)]);

    expect($html)->toContain('x-data="fadFilter([\'specialty\', \'region\'], \'provider\', \'providers\')" data-fad-namespace="provider"')
        ->toContain('<div class="ajax-filter" id="provider-ajax-filter"><h3 class="sr-only">Filter the Providers</h3><form action="" method="get" @submit.prevent><div class="form-row align-items-center justify-content-center">')
        ->toContain('<option value="">Any Clinical Title</option><option value="cardiology">Cardiologist</option><option value="surgery">Surgeon</option></select>')
        ->toContain('<option value="">Any Region</option><option value="central">Central Arkansas</option><option value="northwest" disabled>Northwest Arkansas</option></select>')
        ->toContain('<input type="button" id="provider_clear" name="provider_clear" value="Reset" class="btn btn-outline-primary" @click="reset()">')
        ->toMatch('/<\/div><hr><div class="card-list-container">/')
        ->not->toContain('Allergist')
        ->not->toContain('location-ajax-filter');
});

it('gives each provider card the values the filter reads', function (): void {
    $html = areaFiltersHtml(['clinical_providers' => filteredProviders(2)]);

    expect(substr_count($html, 'data-fad-card'))->toBe(2)
        ->and($html)->toContain('data-specialty="surgery" data-region="central"')
        ->toContain('data-specialty="surgery cardiology" data-region="central"');
});

it('opens the rest of a long provider list when a filter is chosen', function (): void {
    $html = areaFiltersHtml(['clinical_providers' => filteredProviders(19)]);

    expect(substr_count($html, 'data-fad-card'))->toBe(19)
        ->and($html)->toContain('<details class="aoe-related-more" x-effect="if (Object.values(filters).some(Boolean)) { $el.open = true }">')
        ->and(substr_count($html, 'Sorry, there are no providers matching your filter criteria.'))->toBe(1);
});

it('prints the location filter of Find-a-Doc, with no clinical titles', function (): void {
    $html = areaFiltersHtml(['clinical_locations' => [
        ['title' => 'East Clinic', 'url' => '/location/east', 'resolved_regions' => ['northwest']],
        ['title' => 'West Clinic', 'url' => '/location/west', 'resolved_regions' => []],
    ]]);

    expect($html)->toContain('x-data="fadFilter([\'region\'], \'location\', \'locations\')" data-fad-namespace="location"')
        ->toContain('<div class="ajax-filter" id="location-ajax-filter"><h3 class="sr-only">Filter the Locations</h3>')
        ->toContain('<option value="central" disabled>Central Arkansas</option><option value="northwest">Northwest Arkansas</option>')
        ->toContain('id="location_clear"')
        ->toContain('data-region="northwest"')
        ->toContain('Sorry, there are no locations matching your filter criteria.')
        ->not->toContain('Clinical Title')
        ->not->toContain('provider-ajax-filter')
        ->and(substr_count($html, 'data-fad-card'))->toBe(2);
});

it('does not offer a region that only the area itself has', function (): void {
    $provider = filteredProviders(1)[0];
    unset($provider['regions']);
    $html = areaFiltersHtml([
        'regions' => [['slug' => 'central']],
        'resolved_regions' => ['central'],
        'clinical_providers' => [$provider],
        'clinical_locations' => [['title' => 'East Clinic', 'url' => '/location/east']],
    ]);

    expect(substr_count($html, '<option value="central" disabled>'))->toBe(2);
});

it('has no filter on a clinical resource page', function (): void {
    $html = areaFiltersHtml([
        'clinical_providers' => filteredProviders(19),
        'clinical_locations' => [['title' => 'East Clinic', 'url' => '/location/east']],
    ], 'clinical_resources/related');

    expect($html)->toContain('Provider 01, M.D.')
        ->toContain('East Clinic')
        ->not->toContain('ajax-filter')
        ->not->toContain('data-fad-card')
        ->not->toContain('x-effect')
        ->not->toContain('no-results');
});
