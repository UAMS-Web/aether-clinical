<?php

declare(strict_types=1);

use Statamic\Assets\AssetContainer as AssetContainerInstance;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Fields\FieldsetRepository;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\JumpLinksStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * The provider cards of a clinical resource page show each provider's clinical title.
 *
 * @command  vendor/bin/pest tests/Integration/Views/ClinicalResourceProviderCardsTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('clinical');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app(FieldsetRepository::class)->setDirectory(dirname(__DIR__, 2).'/Fixtures/HostFieldsets');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('statamic.tags')->put('jump_links', JumpLinksStandIn::class);

    // The host's asset containers, which the person blueprint's portrait fields name
    foreach (['portraits', 'portraits_wide'] as $handle) {
        $directory = sys_get_temp_dir().'/provider-cards-'.uniqid('', true);
        config()->set("filesystems.disks.{$handle}", ['driver' => 'local', 'root' => $directory, 'url' => "/{$handle}"]);
        $container = mustBe(AssetContainerInstance::class, AssetContainer::make($handle), 'the asset container');
        $container->disk($handle);
        $container->save();
    }

    foreach (['clinical_locations', 'clinical_specializations', 'people'] as $handle) {
        $collection = CollectionFacade::make($handle);
        $collection->title($handle);
        $collection->routes('/'.$handle.'/{slug}');
        $collection->save();
    }

    providerCardEntry('clinical_locations', 'downtown', ['title' => 'Downtown']);
    providerCardEntry('clinical_specializations', 'heart', ['title' => 'Heart', 'title_specialization_patient' => 'Cardiologist']);
});

/**
 * Save one entry whose id is its slug.
 *
 * @param  array<string, mixed>  $data
 */
function providerCardEntry(string $collection, string $slug, array $data): void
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
 * A provider the list shows.
 *
 * @param  array<string, mixed>  $data
 */
function providerCardPerson(string $slug, array $data = []): void
{
    providerCardEntry('people', $slug, [
        'uams_worker_query' => true,
        'uams_worker_subtype' => 'employee',
        'uams_employee_subtype' => 'regular',
        'trainee_type' => 'none',
        'clinical_role_query' => true,
        'direct_patient_care_query' => true,
        'clinical_locations' => ['downtown'],
        'credentials' => ['md'],
        'title' => $slug,
        // A person with no display name has no card
        'display_name_full_with_clinical_credentials' => ['text' => $slug],
        ...$data,
    ]);
}

/**
 * The clinical title each provider card shows, '' for a card with none.
 *
 * @param  list<string>  $providers
 * @return list<string>
 */
function providerCardTitles(array $providers): array
{
    $html = (string) Antlers::parse('{{ partial:clinical_resources/related }}', [
        'clinical_providers' => $providers,
        // The page's own value, which no card may take
        'clinical_title' => 'Page Title',
    ], true);

    preg_match_all('~<h3 class="card-title h6">(.*?)</h3>~s', $html, $headings);

    return array_map(
        static fn (string $heading): string => preg_match('~<span class="subtitle">(.*?)</span>~s', $heading, $found) === 1 ? $found[1] : '',
        $headings[1]
    );
}

it("shows each provider's own clinical title, and none for a provider without one", function (): void {
    providerCardPerson('ann', ['clinical_specializations' => ['heart']]);
    providerCardPerson('bo');

    expect(providerCardTitles(['ann', 'bo']))->toBe(['Cardiologist', '']);
});

it('shows the clinical title on the cards behind "Load all providers"', function (): void {
    $slugs = array_map(static fn (int $number): string => 'p'.$number, range(1, 19));
    foreach ($slugs as $slug) {
        providerCardPerson($slug, ['clinical_specializations' => ['heart']]);
    }

    expect(providerCardTitles($slugs))->toBe(array_fill(0, 19, 'Cardiologist'));
});
