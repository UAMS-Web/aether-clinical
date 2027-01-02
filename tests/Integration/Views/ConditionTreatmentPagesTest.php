<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\View\FileViewFinder;
use Statamic\Entries\Collection as CollectionInstance;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Stache;
use Statamic\Facades\Taxonomy;
use Statamic\Taxonomies\Taxonomy as TaxonomyInstance;
use UAMSWeb\Aether\Clinical\MedlinePlus\MedlinePlusTopics;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\JumpLinksStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\PassThroughStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;
use UAMSWeb\Aether\PageBuilder\Fieldtypes\PageBuilder;

/**
 * A condition and a treatment page print the sections of the WordPress page, in its order, each only
 * when the entry has something for it, and answer only at a published entry's address
 * (UAMS-Web/aether-clinical#645).
 *
 * @command  vendor/bin/pest tests/Integration/Views/ConditionTreatmentPagesTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    $finder = mustBe(FileViewFinder::class, app('view')->getFinder(), 'the view finder');
    $finder->prependLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    $finder->prependLocation(dirname(__DIR__, 3).'/resources/views');
    $finder->prependLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsArticle');
    foreach (['regions', 'location_types'] as $handle) {
        mustBe(TaxonomyInstance::class, Taxonomy::make($handle), 'the taxonomy')->save();
    }
    app('statamic.tags')->put('jump_links', JumpLinksStandIn::class);
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('statamic.modifiers')->put('clinical_provider_eligible', PassThroughStandIn::class);
});

/**
 * One related entry of each kind a condition or treatment page lists.
 *
 * @return array<string, mixed>
 */
function conditionPageRelations(): array
{
    return [
        'clinical_resources' => [['title' => 'Heart Guide', 'slug' => 'guide', 'url' => '/resources/guide', 'blueprint' => 'article']],
        'clinical_services' => [['title' => 'Stent', 'url' => '/treatment/stent/'], ['title' => 'Ablation']],
        'clinical_conditions' => [['title' => 'Angina', 'url' => '/condition/angina/']],
        'clinical_providers' => [['title' => 'Smith, Jo', 'slug' => 'jo', 'url' => '/people/jo', 'display_name_full_with_clinical_credentials' => ['text' => 'Jo Smith, M.D.'], 'clinical_locations' => []]],
        'clinical_locations' => [['title' => 'Heart Clinic', 'slug' => 'clinic', 'url' => '/location/clinic']],
        'clinical_expertise' => [['title' => 'Heart Care', 'slug' => 'heart', 'url' => '/expertise/heart']],
    ];
}

/**
 * Render a condition or treatment page.
 *
 * @param  array<string, mixed>  $page
 */
function conditionPageHtml(string $view, array $page): string
{
    return (string) Antlers::parse('{{ partial:'.$view.' }}', $page + ['title' => 'Arrhythmia'], true);
}

/**
 * The ids of the page's sections, in the order they print.
 *
 * @return list<string>
 */
function conditionPageSections(string $html): array
{
    preg_match_all('/id="(related-resources|treatments|conditions|providers|locations|expertise|appointment-info)"/', $html, $ids);

    return $ids[1];
}

it('prints the sections of a condition in the order of the WordPress page', function (): void {
    $html = conditionPageHtml('clinical_conditions/show', conditionPageRelations() + ['alternate_name' => [['text' => 'Irregular Heartbeat']]]);

    expect(conditionPageSections($html))->toBe(['related-resources', 'treatments', 'providers', 'locations', 'expertise', 'appointment-info'])
        ->and($html)->toContain(
            '[article Condition]',
            'Also called: Irregular Heartbeat',
            'Resources Related to Arrhythmia',
            'Treatments and Procedures Related to Arrhythmia',
            'Providers Diagnosing or Treating Arrhythmia',
            'Note that every provider listed below may not perform or prescribe all treatments or procedures related to Arrhythmia.',
            'Locations Where Providers Treat Arrhythmia',
            'Note that the treatment of Arrhythmia may not be <em>performed</em> at every location listed below.',
            'Areas of Expertise for Arrhythmia',
            'Make an Appointment',
        )
        ->and(strpos($html, 'Ablation'))->toBeLessThan((int) strpos($html, '>Stent<'));
});

it('prints the sections of a treatment in the order of the WordPress page', function (): void {
    $html = conditionPageHtml('clinical_services/show', conditionPageRelations());

    expect(conditionPageSections($html))->toBe(['related-resources', 'conditions', 'providers', 'locations', 'expertise', 'appointment-info'])
        ->and($html)->toContain(
            '[article Treatment/Procedure]',
            'Conditions Related to Arrhythmia',
            'Providers Performing or Prescribing Arrhythmia',
            'Note that every provider listed below may not perform or prescribe Arrhythmia for all conditions related to it.',
            'Locations Providing Arrhythmia',
            'Note that Arrhythmia may not be <em>performed</em> at every location listed below.',
        )
        ->not->toContain('Also called');
});

it('prints only the appointment section for an entry with nothing related', function (string $view): void {
    expect(conditionPageSections(conditionPageHtml($view, [])))->toBe(['appointment-info']);
})->with(['clinical_conditions/show', 'clinical_services/show']);

it('escapes the title in every heading', function (string $view): void {
    $html = conditionPageHtml($view, ['title' => '<b>A</b>'] + conditionPageRelations());

    expect($html)->not->toContain('<b>A</b>')->toContain('&lt;b&gt;A&lt;/b&gt;');
})->with(['clinical_conditions/show', 'clinical_services/show']);

it('links the full resources list only for more than four resources', function (int $count, bool $linked): void {
    $resources = array_map(static fn (int $n): array => ['title' => "Guide {$n}", 'url' => "/resources/{$n}", 'blueprint' => 'article'], range(1, $count));
    $html = conditionPageHtml('clinical_conditions/show', ['clinical_resources' => $resources, 'entry_resources_url' => '/resources?condition=a']);

    expect(str_contains($html, 'href="/resources?condition=a"'))->toBe($linked);
})->with([[4, false], [5, true]]);

it('answers at the address of a published entry and not of an unpublished one', function (string $collection, string $root): void {
    PageBuilder::register();
    $directory = isolateStacheAndBlueprintsIn('condition-pages');
    $pages = mustBe(CollectionInstance::class, Collection::make($collection), 'the collection');
    $pages->routes("/{$root}/{slug}/");
    $pages->template("{$collection}/show");
    $pages->layout('layout');
    $pages->save();
    foreach (['shown' => true, 'draft' => false] as $slug => $published) {
        $entry = mustBe(EntryInstance::class, Entry::make(), 'the entry');
        $entry->collection($collection);
        $entry->slug($slug);
        $entry->data(['title' => $slug]);
        $entry->published($published);
        $entry->save();
    }

    $this->get("/{$root}/shown/")->assertOk()->assertSee('id="appointment-info"', false);
    $this->get("/{$root}/draft/")->assertNotFound();

    File::deleteDirectory($directory);
})->with([['clinical_conditions', 'condition'], ['clinical_services', 'treatment']]);

it('lists locations and areas in title order whatever their letter case', function (string $view): void {
    $named = static fn (string $title): array => ['title' => $title, 'slug' => str_replace(' ', '-', $title), 'url' => '/'.str_replace(' ', '-', $title)];
    $html = conditionPageHtml($view, [
        'clinical_locations' => [$named('Young Clinic'), $named('de Queen Clinic')],
        'clinical_expertise' => [$named('Vein Care'), $named('eNT Care')],
    ]);

    expect(strpos($html, 'de Queen Clinic'))->toBeLessThan((int) strpos($html, 'Young Clinic'))
        ->and(strpos($html, 'eNT Care'))->toBeLessThan((int) strpos($html, 'Vein Care'));
})->with(['clinical_conditions/show', 'clinical_services/show']);

it('prints the MedlinePlus text of an entry with a code', function (string $view): void {
    Http::preventStrayRequests();
    Http::fake(['connect.medlineplus.gov/*' => Http::response((string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/MedlinePlus/icd-i65-2.json'))]);
    app(MedlinePlusTopics::class)->for('icd', 'I65.2');
    app()->terminate();

    expect(conditionPageHtml($view, ['medline_code_type' => 'icd', 'medline_code_id' => 'I65.2']))->toContain('<p>Your carotid arteries', 'Courtesy of')
        ->and(conditionPageHtml($view, []))->not->toContain('Courtesy of');
})->with(['clinical_conditions/show', 'clinical_services/show']);
