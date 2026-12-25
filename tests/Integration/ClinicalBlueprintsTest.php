<?php

declare(strict_types=1);

use Statamic\Facades\Blueprint;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\Field;
use Statamic\Fields\FieldsetRepository;
use UAMSWeb\Aether\Clinical\ServiceProvider;
use UAMSWeb\Aether\Clinical\Tests\HostFieldsetReferences;

/**
 * The clinical blueprints and fieldsets are served from the add-on (UAMS-Web/aether-clinical#6).
 *
 * The collection blueprints keep their handles and field handles. The fieldsets that only the
 * clinical side reaches, `uamsweb_common_fad`, the two `uamsweb_common` fields only the clinical side
 * uses, the eight `uamsweb_common_identifiers` and `uamsweb_common_fad_hours_rule` fields only the
 * clinical side reaches (UAMS-Web/uams-statamic#1876) and the Find a Doc block fieldsets are served as
 * `aether-clinical::<handle>`, and the blueprints and fieldsets import them by that name. A
 * fieldset another add-on serves is named by that add-on's namespace (`aether-shared::` and
 * others, UAMS-Web/aether-clinical#106); only a fieldset the host alone keeps is imported by its
 * bare handle.
 *
 * The host's own fieldsets are stood in for by `tests/Fixtures/HostFieldsets/`, which
 * `scripts/generate-host-fieldset-stubs.php` writes from the add-on's references.
 *
 * @command  vendor/bin/pest tests/Integration/ClinicalBlueprintsTest.php
 */
beforeEach(function (): void {
    // Read host fieldsets from the stand-ins, as the host would from its own directory
    app(FieldsetRepository::class)->setDirectory(__DIR__.'/../Fixtures/HostFieldsets');
});

/**
 * The blueprint handles each clinical collection serves, in the order its files sort.
 */
const SERVED_BLUEPRINTS = [
    'clinical_conditions' => ['clinical_condition'],
    'clinical_expertise' => ['basic_page', 'clinical_expertise', 'landing_page'],
    'clinical_locations' => ['basic_page', 'landing_page', 'location'],
    'clinical_resources' => ['article', 'audio', 'document', 'infographic', 'provider_spotlight', 'video'],
    'clinical_services' => ['clinical_service'],
    'clinical_specializations' => ['clinical_specialization'],
    'patient_types' => ['patient_type'],
];

it('serves the sixteen clinical blueprints under their collections', function (): void {
    foreach (SERVED_BLUEPRINTS as $collection => $handles) {
        // Read the handles the collection's namespace serves
        $served = Blueprint::in("collections/{$collection}")->keys()->sort()->values()->all();

        expect($served)->toBe($handles);
    }

    expect(array_sum(array_map(count(...), SERVED_BLUEPRINTS)))->toBe(16);
});

it('resolves every field of every clinical blueprint', function (string $collection, string $handle): void {
    // Find the blueprint, and resolve its imports and field references
    $blueprint = Blueprint::in("collections/{$collection}")->get($handle);
    if (! $blueprint instanceof StatamicBlueprint) {
        throw new LogicException("The {$collection} collection serves no {$handle} blueprint.");
    }

    // Expect at least one field, and a title among them
    expect($blueprint->fields()->all()->isNotEmpty())->toBeTrue()
        ->and($blueprint->hasField('title'))->toBeTrue();
})->with(function (): array {
    $cases = [];
    foreach (SERVED_BLUEPRINTS as $collection => $handles) {
        foreach ($handles as $handle) {
            $cases["{$collection}/{$handle}"] = [$collection, $handle];
        }
    }

    return $cases;
});

it('serves the fourteen moved fieldsets under the add-on namespace', function (string $handle): void {
    // The people add-on's person blueprint still imports `uamsweb_common_fad` bare, from the host, so the
    // host stand-in for it is present; the host keeps its own `uamsweb_common`, `uamsweb_common_fad_hours_rule`
    // and `uamsweb_common_identifiers`, the second of which the person blueprint also reads bare, so its stand-in
    // is present; every other moved fieldset has no bare copy
    $keptByHost = ['uamsweb_common_fad', 'uamsweb_common', 'uamsweb_common_fad_hours_rule', 'uamsweb_common_identifiers'];
    $bare = in_array($handle, $keptByHost, true) ? true : Fieldset::find($handle) === null;

    expect(Fieldset::find("aether-clinical::{$handle}"))->not->toBeNull()
        ->and($bare)->toBeTrue();
})->with([
    'uamsweb_audio_segment_remote_url',
    'uamsweb_block_fad_clinical_resources',
    'uamsweb_block_fad_expertise',
    'uamsweb_block_fad_locations',
    'uamsweb_block_fad_providers',
    'uamsweb_clinical_resource_related',
    'uamsweb_clinical_resource_subject_matter',
    'uamsweb_common',
    'uamsweb_common_fad',
    'uamsweb_common_fad_hours_rule',
    'uamsweb_common_identifiers',
    'uamsweb_common_people_google_clinical',
    'uamsweb_entry_search',
    'uamsweb_publish_dependency',
]);

it('carries the fifteen moved page-builder fields under their unchanged handles', function (): void {
    $expected = [
        'uamsweb_common' => ['bard_simple_lists_links_h4', 'standard_content_modification'],
        'uamsweb_common_fad' => [
            'epic_dep_ids', 'providers', 'location_types', 'service_line_multiple', 'facility', 'facility_level',
            'ontology_fpage_intro', 'ontology_fpage_excerpt_query', 'ontology_fpage_excerpt',
            'ontology_fpage_featured_image', 'clinical_specializations_multiple', 'cta_bars', 'podcast_topic_name',
        ],
    ];

    foreach ($expected as $handle => $fields) {
        // Read the handles the add-on's copy of the fieldset serves
        $fieldset = Fieldset::find("aether-clinical::{$handle}");
        $served = $fieldset?->fields()->all()->keys()->all() ?? [];

        expect(array_diff($fields, $served))->toBe([], "{$handle} is missing a moved field");
    }
});

it('carries the eight moved identifier and hours-rule fields, and no others', function (): void {
    // The fields only the clinical side reaches (UAMS-Web/uams-statamic#1876); the host keeps the rest
    // of both fieldsets
    $expected = [
        'uamsweb_common_fad_hours_rule' => ['days'],
        'uamsweb_common_identifiers' => [
            'ahaid', 'cms_specialty_code', 'health_care_provider_taxonomy_code', 'isco_08_code',
            'onet_soc_occupation_code', 'rxcui', 'va_substation_id',
        ],
    ];

    foreach ($expected as $handle => $fields) {
        // Read the handles the add-on's copy of the fieldset serves
        $fieldset = Fieldset::find("aether-clinical::{$handle}");
        $served = $fieldset?->fields()->all()->keys()->all() ?? [];
        sort($served);

        expect($served)->toBe($fields, "{$handle} does not serve exactly the moved fields");
    }
});

it('references the eight moved fields only by the add-on namespace', function (): void {
    // Read the host fieldsets and field handles the add-on still references bare
    $bare = HostFieldsetReferences::read(dirname(__DIR__, 2));

    expect(array_intersect($bare['uamsweb_common_fad_hours_rule'] ?? [], ['days']))->toBe([])
        ->and(array_intersect($bare['uamsweb_common_identifiers'] ?? [], [
            'ahaid', 'cms_specialty_code', 'health_care_provider_taxonomy_code', 'isco_08_code',
            'onet_soc_occupation_code', 'rxcui', 'va_substation_id',
        ]))->toBe([]);
});

it('ships exactly the fourteen fieldsets and no others', function (): void {
    $shipped = array_map(
        fn (string $path): string => basename($path, '.yaml'),
        glob(__DIR__.'/../../resources/fieldsets/*.yaml') ?: [],
    );
    sort($shipped);

    expect($shipped)->toHaveCount(14);
});

it('keeps the host fieldset stand-ins in step with the references', function (): void {
    // Read the host fieldsets the add-on references, with the field handles read from each
    $references = HostFieldsetReferences::read(dirname(__DIR__, 2));

    // Read the stand-ins on disk, other than those the people add-on's person blueprint imports from the
    // host: no clinical file references them, but the person blueprint the provider tests save does
    $forPeopleBlueprints = ['uamsweb_common_address', 'uamsweb_common_fad', 'uamsweb_common_google', 'uamsweb_common_identifiers', 'uamsweb_common_link', 'uamsweb_common_status', 'uamsweb_computed', 'uamsweb_entry_seo_meta', 'uamsweb_entry_seo_robots', 'uamsweb_entry_sitemap', 'uamsweb_schema_basic', 'uamsweb_schema_descriptions'];
    $stubs = [];
    foreach (glob(__DIR__.'/../Fixtures/HostFieldsets/*.yaml') ?: [] as $file) {
        if (in_array(basename($file, '.yaml'), $forPeopleBlueprints, true)) {
            continue;
        }

        $stubs[basename($file, '.yaml')] = true;
    }

    expect(array_keys($stubs))->toBe(array_keys($references));
});

it('imports no moved fieldset by its bare handle', function (): void {
    // Read the bare references the stand-ins stand for
    $bare = array_keys(HostFieldsetReferences::read(dirname(__DIR__, 2)));

    expect(array_intersect($bare, [
        'uamsweb_common_address',
        'uamsweb_common_block',
        'uamsweb_common_block_footer_link',
        'uamsweb_common_fad',
        'uamsweb_entry_search',
        'uamsweb_publish_dependency',
        'uamsweb_clinical_resource_related',
        'uamsweb_clinical_resource_subject_matter',
        'uamsweb_audio_segment_remote_url',
        'uamsweb_block_fad_clinical_resources',
        'uamsweb_block_fad_expertise',
        'uamsweb_block_fad_locations',
        'uamsweb_block_fad_providers',
        'uamsweb_common_people_google_clinical',
    ]))->toBe([]);
});

it('imports no add-on-served fieldset by its bare handle', function (): void {
    // Read the handles of the fieldsets the installed add-ons serve
    $served = array_map(
        fn (string $path): string => basename($path, '.yaml'),
        glob(__DIR__.'/../../vendor/uams-web/*/resources/fieldsets/*.yaml') ?: [],
    );

    // A bare handle resolves only against the host's own fieldsets, which the host deletes once an add-on
    // serves them (UAMS-Web/uams-statamic#1703), so every reference to one names the serving add-on
    // (UAMS-Web/aether-clinical#106)
    $bare = array_keys(HostFieldsetReferences::read(dirname(__DIR__, 2)));

    expect($served)->toContain('uamsweb_common', 'uamsweb_common_fad_hours')
        ->and(array_values(array_intersect($bare, $served)))->toBe([]);
});

it('names a served fieldset and field in every reference to another add-on', function (): void {
    $root = dirname(__DIR__, 2);
    $files = [
        ...glob("{$root}/resources/fieldsets/*.yaml") ?: [],
        ...glob("{$root}/resources/collection-blueprints/*/*.yaml") ?: [],
    ];

    // Read each namespaced reference, including those in nested sets that loading a blueprint does not resolve
    $references = [];
    foreach ($files as $file) {
        preg_match_all('/^\s+(?:- )?(?:import|field): (aether-(?!clinical::)[a-z-]+::[A-Za-z0-9_]+)(?:\.([A-Za-z0-9_]+))?\s*$/m', (string) file_get_contents($file), $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $references[$match[1]][] = $match[2] ?? '';
        }
    }

    expect($references)->toHaveKeys([
        'aether-geography::uamsweb_creativework_location',
        'aether-page-builder::page_builder',
        'aether-page-builder::uamsweb_block_cta',
        'aether-shared::uamsweb_audio_segment_local_file',
        'aether-shared::uamsweb_common',
        'aether-shared::uamsweb_common_contact',
        'aether-shared::uamsweb_common_fad',
        'aether-shared::uamsweb_common_images',
        'aether-shared::uamsweb_common_video',
        'aether-shared::uamsweb_post_creator',
        'aether-shared::uamsweb_post_settings',
    ]);

    // Expect each fieldset to be served, with each field read from it
    foreach ($references as $reference => $handles) {
        $fieldset = Fieldset::find($reference);

        expect($fieldset)->not->toBeNull("{$reference} is not served");

        $fields = array_values(array_filter(array_unique($handles)));
        if ($fields !== []) {
            expect(array_diff($fields, $fieldset?->fields()->all()->keys()->all() ?? []))->toBe([], "{$reference} is missing a field");
        }
    }
});

it('registers the clinical collections from the provider', function (): void {
    expect(array_keys(SERVED_BLUEPRINTS))->toBe(ServiceProvider::COLLECTION_BLUEPRINT_DIRECTORIES);
});

it('takes "Editors Only" from the shared status fieldset', function (string $collection, string $handle): void {
    /** @var StatamicBlueprint $blueprint */
    $blueprint = Blueprint::in("collections/{$collection}")->get($handle);

    // Read each field's type by handle
    $types = $blueprint->fields()->all()->map(fn (mixed $field): mixed => $field instanceof Field ? $field->type() : null)->all();

    // The shared toggle replaces the status select, and the date is the unconditional one
    expect($types)->toHaveKey('editors_only', 'toggle')
        ->toHaveKey('date', 'date')
        ->not->toHaveKey('status_and_visibility');
})->with([
    ['clinical_expertise', 'basic_page'],
    ['clinical_expertise', 'landing_page'],
    ['clinical_locations', 'basic_page'],
    ['clinical_locations', 'landing_page'],
]);

it('carries the featured image credit toggle on an area of expertise', function (): void {
    /** @var StatamicBlueprint $blueprint */
    $blueprint = Blueprint::in('collections/clinical_expertise')->get('clinical_expertise');

    // The host's cover-image fieldset owns the field, so the stand-in serves it under the same handle
    expect($blueprint->hasField('featured_image_credit_query'))->toBeTrue();
});

it('carries a Press Ganey location ID list on a location, a replicator of text IDs kept the same on every site', function (): void {
    /** @var StatamicBlueprint $blueprint */
    $blueprint = Blueprint::in('collections/clinical_locations')->get('location');
    $field = $blueprint->field('press_ganey_id');

    if (! $field instanceof Field) {
        throw new LogicException('The location blueprint has no press_ganey_id field.');
    }

    $item = 'sets.new_set_group.sets.new_set.fields.0';

    expect($field->type())->toBe('replicator')
        ->and($field->display())->toBe('Press Ganey Location ID(s)')
        ->and($field->isLocalizable())->toBeFalse()
        ->and(data_get($field->config(), $item.'.handle'))->toBe('item')
        ->and(data_get($field->config(), $item.'.field.type'))->toBe('text')
        ->and(data_get($field->config(), $item.'.field.validate'))->toBe(['required'])
        ->and($blueprint->hasField('npi'))->toBeTrue();
});

it('carries an optional Patient Type(s) selection on a location, over the patient types collection', function (): void {
    /** @var StatamicBlueprint $blueprint */
    $blueprint = Blueprint::in('collections/clinical_locations')->get('location');
    $field = $blueprint->field('patient_types');

    if (! $field instanceof Field) {
        throw new LogicException('The location blueprint has no patient_types field.');
    }

    $config = $field->config();

    expect($field->type())->toBe('entries')
        ->and($field->display())->toBe('Patient Type(s)')
        ->and($field->isLocalizable())->toBeFalse()
        ->and($field->isRequired())->toBeFalse()
        ->and($config['collections'] ?? null)->toBe(['patient_types'])
        ->and($config['select_across_sites'] ?? null)->toBeTrue()
        ->and($config['create'] ?? null)->toBeFalse()
        ->and($config['mode'] ?? null)->toBe('select');
});
