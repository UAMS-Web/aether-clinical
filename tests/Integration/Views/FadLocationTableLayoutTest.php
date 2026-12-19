<?php

declare(strict_types=1);

use Statamic\Assets\AssetContainer as AssetContainerInstance;
use Statamic\Entries\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Stache;
use Statamic\Facades\Taxonomy;
use Statamic\Fields\FieldsetRepository;
use Symfony\Component\Yaml\Yaml;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\FormatPhoneStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\People\Fieldtypes\PersonName;

/**
 * The Locations block can render its list as a table with chosen contact columns (UAMS-Web/aether-clinical#239).
 *
 * The table partial is rendered over location arrays for the columns, the empty cells and the pagination
 * markup. The block is rendered over saved entries for the layout choice and for the listing rule: both
 * layouts list every published location that is not Editors Only. The fieldset is read for the fields' places,
 * defaults and conditions.
 *
 * @command  vendor/bin/pest tests/Integration/Views/FadLocationTableLayoutTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    // Behind the stand-ins, the page builder's own views supply the footer link partial and its button
    app('view')->addLocation(dirname(__DIR__, 3).'/vendor/uams-web/aether-page-builder/resources/views');
    app(FieldsetRepository::class)->setDirectory(dirname(__DIR__, 2).'/Fixtures/HostFieldsets');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('format_phone', FormatPhoneStandIn::class);
});

/**
 * Render the table partial over a list of locations.
 *
 * @param  list<array<string, mixed>>  $locations  The locations, as the block's collection yields them.
 * @param  array<array-key, mixed>|null  $columns  The block's `table_columns` value.
 * @param  array<string, mixed>  $pagination  The block's pagination values (`paginate`, `per_page`, `namespace`).
 * @return string The rendered table.
 */
function renderLocationTable(array $locations, ?array $columns = null, array $pagination = []): string
{
    return (string) Antlers::parse(
        '{{ partial:page_builder/components/fad_location_table :fad_table_items="locations" :fad_table_caption="caption" :fad_table_columns="columns" :fad_table_paginate="paginate" :fad_table_per_page="per_page" :fad_table_namespace="namespace" }}',
        [
            'locations' => $locations,
            'caption' => 'Where to find us',
            'columns' => $columns,
            'paginate' => $pagination['paginate'] ?? false,
            'per_page' => $pagination['per_page'] ?? null,
            'namespace' => $pagination['namespace'] ?? 'module-1',
        ],
        true,
    );
}

/**
 * A location as the collection loop yields it.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function tableLocation(string $title, array $overrides = []): array
{
    return array_merge([
        'title' => $title,
        'url' => '/locations/'.strtolower(str_replace(' ', '-', $title)),
        'phone' => '+15015550100',
        'phone_appointment_new' => '+15015550111',
        'shared_phone_number' => false,
        'shared_phone' => null,
        'fax' => '+15015550122',
        'takes_referrals' => true,
    ], $overrides);
}

/**
 * The text of each cell of each body row, in order.
 *
 * @return list<list<string>>
 */
function locationTableCells(string $html): array
{
    preg_match_all('/<tr[^>]*>\s*<th scope="row">.*?<\/tr>/s', $html, $rows);

    return array_map(function (string $row): array {
        preg_match_all('/<(?:th|td)[^>]*>(.*?)<\/(?:th|td)>/s', $row, $cells);

        return array_map(fn (string $cell): string => trim(preg_replace('/\s+/', ' ', strip_tags($cell)) ?? ''), $cells[1]);
    }, $rows[0]);
}

/**
 * A file's text, with line endings normalized.
 *
 * @param  string  $path  Path relative to the package root.
 * @return string The file's contents.
 */
function locationLayoutSource(string $path): string
{
    return str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 3).'/'.$path));
}

it('renders one row per location with a linked name and the default phone columns', function (): void {
    $html = renderLocationTable([tableLocation('Main Campus'), tableLocation('North Clinic')], ['general_phone', 'appointment_phone']);

    expect(locationTableCells($html))->toBe([
        ['Main Campus', '501-555-0100', '501-555-0111'],
        ['North Clinic', '501-555-0100', '501-555-0111'],
    ])
        ->and($html)->toContain('<th scope="row"><a href="/locations/main-campus">Main Campus</a></th>')
        ->and($html)->toContain('<a href="tel:+15015550100">501-555-0100</a>')
        ->and($html)->toContain('<a href="tel:+15015550111">501-555-0111</a>');
});

it('adds no column that was not chosen', function (array $columns, array $headers): void {
    $html = renderLocationTable([tableLocation('Main Campus')], $columns);

    preg_match_all('/<th scope="col">([^<]*)<\/th>/', $html, $found);

    expect($found[1])->toBe($headers)
        ->and(count(locationTableCells($html)[0]))->toBe(count($headers));
})->with([
    'none' => [[], ['Name']],
    'general phone' => [['general_phone'], ['Name', 'Information']],
    'appointment phone' => [['appointment_phone'], ['Name', 'Appointments']],
    'fax' => [['fax'], ['Name', 'Fax']],
    'all three' => [['general_phone', 'appointment_phone', 'fax'], ['Name', 'Information', 'Appointments', 'Fax']],
]);

it('reads the chosen columns when the host augments the checkboxes into key, value and label objects', function (array $keys, array $headers): void {
    // The host's checkboxes fieldtype hands a template `{key, value, label}` objects, not the stored strings (UAMS-Web/aether-clinical#245).
    $labels = ['general_phone' => 'General Information Phone Number', 'appointment_phone' => 'Appointments Phone Number', 'fax' => 'Fax'];
    $augmented = [];

    foreach ($labels as $key => $label) {
        if (in_array($key, $keys, true)) {
            $augmented[] = ['key' => $key, 'value' => $key, 'label' => $label];
        }
    }

    $html = renderLocationTable([tableLocation('Main Campus')], $augmented);

    preg_match_all('/<th scope="col">([^<]*)<\/th>/', $html, $found);

    expect($found[1])->toBe($headers)
        ->and(count(locationTableCells($html)[0]))->toBe(count($headers));
})->with([
    'general phone' => [['general_phone'], ['Name', 'Information']],
    'fax' => [['fax'], ['Name', 'Fax']],
    'all three' => [['general_phone', 'appointment_phone', 'fax'], ['Name', 'Information', 'Appointments', 'Fax']],
]);

it('shows no contact column for a block saved before the field existed', function (): void {
    $html = renderLocationTable([tableLocation('Main Campus')]);

    expect(locationTableCells($html))->toBe([['Main Campus']]);
});

it('shows the fax as text with the purpose label the profile uses', function (bool $takesReferrals, string $label): void {
    $html = renderLocationTable([tableLocation('Main Campus', ['takes_referrals' => $takesReferrals])], ['fax']);

    expect(locationTableCells($html))->toBe([['Main Campus', '501-555-0122 ('.$label.')']])
        ->and($html)->not->toContain('tel:+15015550122');
})->with([
    'takes referrals' => [true, 'Referrals Fax'],
    'does not' => [false, 'Records Fax'],
]);

it('uses the one shared number for both phone columns when the location shares it', function (): void {
    $html = renderLocationTable([
        tableLocation('Clinic', ['shared_phone_number' => true, 'shared_phone' => '+18705550199']),
    ], ['general_phone', 'appointment_phone']);

    expect(locationTableCells($html))->toBe([['Clinic', '870-555-0199', '870-555-0199']]);
});

it('uses the separate numbers when the shared switch is off, even if a shared number is stored', function (): void {
    $html = renderLocationTable([
        tableLocation('Clinic', ['shared_phone_number' => false, 'shared_phone' => '+18705550199']),
    ], ['general_phone', 'appointment_phone']);

    expect(locationTableCells($html))->toBe([['Clinic', '501-555-0100', '501-555-0111']]);
});

it('leaves a cell empty for a location with no value, without a placeholder', function (): void {
    $html = renderLocationTable([
        tableLocation('No Numbers', ['phone' => null, 'phone_appointment_new' => null, 'fax' => null]),
        tableLocation('Has Numbers'),
    ], ['general_phone', 'appointment_phone', 'fax']);

    expect(locationTableCells($html))->toBe([
        ['No Numbers', '', '', ''],
        ['Has Numbers', '501-555-0100', '501-555-0111', '501-555-0122 (Referrals Fax)'],
    ])
        ->and($html)->not->toContain('N/A')
        ->and($html)->not->toContain('&mdash;');
});

it('names the table from the block heading and scopes every header cell', function (): void {
    $html = renderLocationTable([tableLocation('Main Campus')], ['general_phone', 'fax']);

    expect($html)->toContain('<caption class="sr-only">Where to find us</caption>')
        ->and(substr_count($html, '<th scope="col">'))->toBe(3)
        ->and(substr_count($html, '<th scope="row">'))->toBe(1)
        ->and($html)->toContain('<table class="table table-striped location-table">')
        ->and($html)->toContain('<div class="table-responsive">');
});

it('escapes the name and the caption', function (): void {
    $html = (string) Antlers::parse(
        '{{ partial:page_builder/components/fad_location_table :fad_table_items="locations" :fad_table_caption="caption" }}',
        ['locations' => [tableLocation('<b>Evil</b> & Co')], 'caption' => '<i>Heads</i> "up"'],
        true,
    );

    expect($html)->not->toContain('<b>Evil</b>')
        ->and($html)->toContain('&lt;b&gt;Evil&lt;/b&gt; &amp; Co')
        ->and($html)->toContain('<caption class="sr-only">Heads &quot;up&quot;</caption>');
});

it('adds no pager markup, row markers or script when pagination is off', function (): void {
    $html = renderLocationTable([tableLocation('Main Campus')], ['general_phone']);

    expect($html)->not->toContain('fadTablePager')
        ->and($html)->not->toContain('data-fad-row')
        ->and($html)->not->toContain('<nav')
        ->and($html)->not->toContain('<script');
});

it('renders every row when pagination is on, none hidden, with the page size on the wrapper', function (): void {
    $locations = array_map(fn (int $number): array => tableLocation('Location '.$number), range(1, 30));
    $html = renderLocationTable($locations, ['general_phone'], ['paginate' => true, 'per_page' => 5]);

    expect(substr_count($html, '<tr data-fad-row>'))->toBe(30)
        ->and($html)->toContain('data-per-page="5"')
        ->and($html)->toContain('x-data="fadTablePager"')
        ->and(preg_match('/<tr[^>]*\bhidden\b/', $html))->toBe(0);
});

it('labels the page controls, hides them in the server HTML and adds a polite status region and one script', function (): void {
    $html = renderLocationTable([tableLocation('Main Campus')], [], ['paginate' => true, 'per_page' => 5, 'namespace' => 'module-7']);

    expect($html)->toContain('<nav class="fad-table-pager-nav" aria-label="Where to find us pages" id="module-7-pager" hidden></nav>')
        ->and($html)->toContain('role="status" aria-live="polite" data-fad-pager-status')
        ->and(substr_count($html, '<script'))->toBe(1)
        ->and($html)->toContain("window.Alpine.data('fadTablePager'");
});

it('lets the page buttons wrap through the style object rather than a markup style attribute', function (): void {
    // Seven or more page buttons are wider than a 320 px container, so the group must wrap (UAMS-Web/aether-clinical#246).
    $html = renderLocationTable([tableLocation('Main Campus')], [], ['paginate' => true, 'per_page' => 5]);

    expect($html)->toContain("list.style.display = 'flex';")
        ->and($html)->toContain("list.style.flexWrap = 'wrap';")
        ->and($html)->toContain("list.style.gap = '0.25rem';")
        ->and($html)->not->toContain("'btn-group'")
        ->and($html)->not->toMatch('/<(?:nav|div)[^>]*\bstyle=/');
});

it('falls back to 12 rows a page for a missing, zero, negative or empty page size', function (mixed $perPage): void {
    $html = renderLocationTable([tableLocation('Main Campus')], [], ['paginate' => true, 'per_page' => $perPage]);

    expect($html)->toContain('data-per-page="12"');
})->with([
    'missing' => [null],
    'zero' => ['0'],
    'negative' => ['-3'],
    'empty' => [''],
]);

it('gives two paginated blocks their own control ids', function (): void {
    $first = renderLocationTable([tableLocation('A')], [], ['paginate' => true, 'namespace' => 'module-1']);
    $second = renderLocationTable([tableLocation('B')], [], ['paginate' => true, 'namespace' => 'module-2']);

    expect($first)->toContain('id="module-1-pager"')
        ->and($second)->toContain('id="module-2-pager"')
        ->and($first)->not->toContain('module-2-pager');
});

it('shares one pager script with the providers table', function (): void {
    $locations = locationLayoutSource('resources/views/page_builder/components/_fad_location_table.antlers.html');
    $providers = locationLayoutSource('resources/views/page_builder/components/_fad_provider_table.antlers.html');

    expect($locations)->toContain('{{ partial:page_builder/components/fad_table_pager_script }}')
        ->and($providers)->toContain('{{ partial:page_builder/components/fad_table_pager_script }}')
        ->and($providers)->not->toContain('<script');
});

/**
 * A saved, published location.
 */
function savedLocationEntry(string $slug, string $title, bool $editorsOnly = false, bool $published = true): Entry
{
    /** @var Entry $entry */
    $entry = EntryFacade::make();
    $entry->collection('clinical_locations');
    $entry->id('clinical_locations-'.$slug);
    $entry->slug($slug);
    $entry->published($published);
    $entry->data(['title' => $title, 'editors_only' => $editorsOnly, 'phone' => '+15015550100']);
    $entry->saveQuietly();

    return $entry;
}

/**
 * Render the Locations block with the given settings.
 *
 * @param  array<string, mixed>  $settings  The block's own fields.
 */
function renderLocationsBlock(array $settings = []): string
{
    return (string) Antlers::parse('{{ partial:page_builder/uamsweb_block_fad_locations }}', array_merge([
        'block_heading' => 'Our locations',
        'block_description' => 'Where to find us',
        'background_color' => 'bg-white',
        'more_query' => true,
        'more_heading' => 'More',
        'more_button_text' => 'All',
        'more_button_url' => '/all',
    ], $settings), true);
}

describe('the block over saved locations', function (): void {
    beforeEach(function (): void {
        /** @var Collection $collection */
        $collection = CollectionFacade::make('clinical_locations');
        $collection->save();

        // The containers the saved entries' image fields name, and the taxonomies their blueprint reads
        foreach (['images', 'portraits'] as $handle) {
            config()->set('filesystems.disks.location-table-'.$handle, ['driver' => 'local', 'root' => sys_get_temp_dir().'/aether-clinical-location-table-'.$handle, 'url' => '/'.$handle]);
            $container = mustBe(AssetContainerInstance::class, AssetContainer::make($handle), 'the asset container');
            $container->disk('location-table-'.$handle);
            $container->save();
        }

        PersonName::register();

        foreach (['regions', 'location_types'] as $handle) {
            /** @var Statamic\Taxonomies\Taxonomy $taxonomy */
            $taxonomy = Taxonomy::make($handle);
            $taxonomy->save();
        }

        savedLocationEntry('open-page', 'Open Page');
        savedLocationEntry('another-open', 'Another Open');
        savedLocationEntry('staff-page', 'Staff Page', editorsOnly: true);
        savedLocationEntry('draft-page', 'Draft Page', published: false);
    });

    it('lists every published, public location in both layouts, and drops the Editors Only and draft ones', function (string $layout): void {
        $html = renderLocationsBlock(['layout' => $layout, 'table_columns' => ['general_phone']]);

        expect($html)->toContain('Open Page')
            ->and($html)->toContain('Another Open')
            ->and($html)->not->toContain('Staff Page')
            ->and($html)->not->toContain('Draft Page');
    })->with(['cards' => ['cards'], 'table' => ['table']]);

    it('renders the same cards as before when no layout was ever saved', function (): void {
        $saved = renderLocationsBlock();
        $cards = renderLocationsBlock(['layout' => 'cards']);

        expect($saved)->toBe($cards)
            ->and($saved)->toContain('<div class="card h-100')
            ->and($saved)->not->toContain('<table');
    });

    it('renders a table, and no cards, when the layout is table', function (): void {
        $html = renderLocationsBlock(['layout' => 'table', 'table_columns' => ['general_phone']]);

        expect($html)->toContain('<table class="table table-striped location-table">')
            ->and($html)->not->toContain('card h-100')
            ->and(locationTableCells($html))->toBe([
                ['Another Open', '501-555-0100'],
                ['Open Page', '501-555-0100'],
            ]);
    });

    it('passes the pagination settings and the block id to the table', function (): void {
        $html = renderLocationsBlock(['layout' => 'table', 'table_paginate' => true, 'table_per_page' => 1, 'page_builder_block_auto_id' => 'module-9']);

        expect($html)->toContain('data-per-page="1"')
            ->and(substr_count($html, '<tr data-fad-row>'))->toBe(2);
    });

    it('lists every location with no paging when pagination is off', function (): void {
        $html = renderLocationsBlock(['layout' => 'table', 'table_paginate' => false, 'table_per_page' => 1]);

        expect($html)->not->toContain('fadTablePager')
            ->and(count(locationTableCells($html)))->toBe(2);
    });
});

/**
 * A block fieldset's fields, keyed by handle, with their order.
 *
 * @param  string  $path  Path of the fieldset relative to the package root.
 * @return array{handles: list<string>, fields: array<string, array<string, mixed>>} The handles in order, and each field's settings.
 */
function blockFieldsetFields(string $path): array
{
    /** @var array{fields: list<array{handle: string, field?: array<string, mixed>}>} $fieldset */
    $fieldset = Yaml::parse(locationLayoutSource($path));

    return [
        'handles' => array_column($fieldset['fields'], 'handle'),
        'fields' => array_column(array_map(fn (array $entry): array => ['handle' => $entry['handle'], 'field' => $entry['field'] ?? []], $fieldset['fields']), 'field', 'handle'),
    ];
}

it('puts the layout, the column and the pagination fields in the Display Settings section, after the background color', function (): void {
    ['handles' => $handles, 'fields' => $fields] = blockFieldsetFields('resources/fieldsets/uamsweb_block_fad_locations.yaml');
    $start = (int) array_search('background_color', $handles, true);

    expect(array_slice($handles, $start, 6))->toBe(['background_color', 'layout', 'table_columns', 'table_paginate', 'table_per_page', 'more_query'])
        ->and($fields['layout']['type'])->toBe('button_group')
        ->and($fields['layout']['default'])->toBe('cards')
        ->and($fields['layout']['options'])->toBe([['key' => 'cards', 'value' => 'Cards'], ['key' => 'table', 'value' => 'Table']])
        ->and($fields['table_columns']['type'])->toBe('checkboxes')
        ->and($fields['table_columns']['default'])->toBe(['general_phone', 'appointment_phone'])
        ->and(array_column(mustBeArray($fields['table_columns']['options'], 'the column options'), 'key'))->toBe(['general_phone', 'appointment_phone', 'fax'])
        ->and($fields['table_columns']['if'])->toBe(['layout' => 'equals table'])
        ->and($fields['table_paginate']['default'])->toBeFalse()
        ->and($fields['table_paginate']['if'])->toBe(['layout' => 'equals table'])
        ->and($fields['table_per_page']['default'])->toBe(12)
        ->and($fields['table_per_page']['validate'])->toContain('min:1')
        ->and($fields['table_per_page']['if'])->toBe(['layout' => 'equals table', 'table_paginate' => 'equals true']);
});

it('declares the same layout and pagination fields as the Providers block', function (): void {
    $locations = blockFieldsetFields('resources/fieldsets/uamsweb_block_fad_locations.yaml')['fields'];
    $providers = blockFieldsetFields('resources/fieldsets/uamsweb_block_fad_providers.yaml')['fields'];

    // The Providers layout field is also hidden while reader filtering is on and says "provider" in its help text;
    // this block has no filtering switch. Everything the editor chooses between is the same.
    foreach (['type', 'display', 'options', 'default', 'localizable'] as $key) {
        expect($locations['layout'][$key])->toBe($providers['layout'][$key]);
    }

    foreach (['table_paginate', 'table_per_page'] as $handle) {
        expect($locations[$handle])->toBe($providers[$handle]);
    }
});
