<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Facades\Stache;
use Symfony\Component\Yaml\Yaml;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;

/**
 * The Providers block can render its list as a Name and Title table (UAMS-Web/aether-clinical#238).
 *
 * The table partial is rendered over provider arrays, and the block template and the fieldset are read
 * for the parts a full block render cannot reach without a host application: which branch the Layout
 * value selects, that the no-results guard still wraps every branch, and the field's place and condition.
 *
 * @command  vendor/bin/pest tests/Integration/Views/FadProviderTableLayoutTest.php
 */
beforeEach(function (): void {
    Stache::clear();
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
});

/**
 * Render the table partial over a list of providers.
 *
 * @param  list<array<string, mixed>>  $providers  The providers, as the block's collection yields them.
 * @param  string  $caption  The block heading.
 * @return string The rendered table.
 */
function renderProviderTable(array $providers, string $caption = 'Top Doctors'): string
{
    return (string) Antlers::parse(
        '{{ partial:page_builder/components/fad_provider_table :fad_table_items="providers" :fad_table_caption="caption" }}',
        ['providers' => $providers, 'caption' => $caption],
        true,
    );
}

/**
 * A provider as the collection loop yields it.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function tableProvider(string $name, ?string $title, string $url, array $overrides = []): array
{
    return array_merge([
        'url' => $url,
        'display_name_full_with_clinical_credentials' => ['text' => $name],
        'clinical_title' => $title,
    ], $overrides);
}

/**
 * A file's text, with line endings normalized.
 *
 * @param  string  $path  Path relative to the package root.
 * @return string The file's contents.
 */
function tableLayoutSource(string $path): string
{
    return str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 3).'/'.$path));
}

it('renders one row per provider, in the order given, with a linked name and the clinical title', function (): void {
    $html = renderProviderTable([
        tableProvider('Jane Doe, MD', 'Cardiologist', '/people/jane-doe'),
        tableProvider('John Roe, MD', 'Urologist', '/people/john-roe'),
    ]);

    preg_match_all('/<tr>\s*<th scope="row"><a href="([^"]+)">([^<]+)<\/a><\/th>\s*<td>([^<]*)<\/td>\s*<\/tr>/', $html, $rows, PREG_SET_ORDER);

    expect($rows)->toHaveCount(2)
        ->and(array_map(fn (array $row): array => array_slice($row, 1), $rows))->toBe([
            ['/people/jane-doe', 'Jane Doe, MD', 'Cardiologist'],
            ['/people/john-roe', 'John Roe, MD', 'Urologist'],
        ]);
});

it('names the table from the block heading and scopes every header cell', function (): void {
    $html = renderProviderTable([
        tableProvider('Jane Doe, MD', 'Cardiologist', '/people/jane-doe'),
        tableProvider('John Roe, MD', 'Urologist', '/people/john-roe'),
    ]);

    expect($html)->toContain('<caption class="sr-only">Top Doctors</caption>')
        ->and(substr_count($html, '<th scope="col">'))->toBe(2)
        ->and($html)->toContain('<th scope="col">Name</th>')
        ->and($html)->toContain('<th scope="col">Title</th>')
        ->and(substr_count($html, '<th scope="row">'))->toBe(2)
        ->and($html)->toContain('<table class="table table-striped provider-table">')
        ->and($html)->toContain('<div class="table-responsive">');
});

it('points the name at the supplied profile URL when there is one', function (): void {
    $html = renderProviderTable([
        tableProvider('Jane Doe, MD', 'Cardiologist', '/people/jane-doe', ['profile_url' => '/provider/jane-doe']),
    ]);

    expect($html)->toContain('<a href="/provider/jane-doe">')
        ->and($html)->not->toContain('/people/jane-doe');
});

it('leaves the title cell empty for a provider with no clinical title', function (): void {
    $html = renderProviderTable([tableProvider('Jane Doe, MD', null, '/people/jane-doe')]);

    expect($html)->toMatch('/<td><\/td>/');
});

it('escapes the name, the title and the caption', function (): void {
    $html = renderProviderTable(
        [tableProvider('<script>alert(1)</script>', '<img src=x onerror=y>', '/people/x')],
        '<b>Heading</b> & more',
    );

    expect($html)->not->toContain('<script>')
        ->and($html)->not->toContain('<img src=x')
        ->and($html)->not->toContain('<b>')
        ->and($html)->toContain('&amp; more');
});

/**
 * The offset of a needle in a template, failing the test when it is absent.
 *
 * @param  string  $haystack  The template text.
 * @param  string  $needle  The text to find.
 * @param  int  $offset  Where to start looking.
 * @return int The offset of the first match.
 */
function templateOffset(string $haystack, string $needle, int $offset = 0): int
{
    $position = strpos($haystack, $needle, $offset);

    if ($position === false) {
        throw new RuntimeException('Not found in the template: '.$needle);
    }

    return $position;
}

it('selects the table only for a Layout of table, and only after the filtering branch', function (): void {
    $block = tableLayoutSource('resources/views/page_builder/_uamsweb_block_fad_providers.antlers.html');
    $filtering = templateOffset($block, '{{ if enable_filtering }}');
    $table = templateOffset($block, "{{ elseif layout == 'table' }}");

    expect(substr_count($block, "layout == 'table'"))->toBe(1)
        ->and(substr_count($block, 'partial:page_builder/components/fad_provider_table'))->toBe(1)
        ->and($filtering)->toBeLessThan($table)
        ->and($table)->toBeLessThan(templateOffset($block, '{{ else }}', $table));
});

it('keeps the table inside the no-results guard, so an empty list renders no section', function (): void {
    $block = tableLayoutSource('resources/views/page_builder/_uamsweb_block_fad_providers.antlers.html');
    $guard = templateOffset($block, '{{ if no_results }}');
    $elseOfGuard = templateOffset($block, '{{ else }}', $guard);
    $table = templateOffset($block, 'partial:page_builder/components/fad_provider_table');

    expect($elseOfGuard)->toBeGreaterThan($guard)
        ->and($table)->toBeGreaterThan($elseOfGuard)
        ->and($table)->toBeLessThan(templateOffset($block, '{{ /collection:people }}'));
});

it('leaves the two card lists as they were, so a block with no Layout renders the cards', function (): void {
    $block = tableLayoutSource('resources/views/page_builder/_uamsweb_block_fad_providers.antlers.html');

    expect($block)->toContain('{{ partial:page_builder/components/fad_provider_card fad_facet="true" card_class="provider-card" }}')
        ->and($block)->toContain('{{ partial:page_builder/components/fad_provider_card card_class="provider-card" }}')
        ->and(substr_count($block, 'partial:page_builder/components/fad_provider_card'))->toBe(2)
        ->and($block)->not->toContain("layout == 'cards'");
});

it('declares the Layout field with Cards and Table, defaulting to Cards, shown only while filtering is off', function (): void {
    /** @var array{fields: list<array{handle: string, field?: array<string, mixed>}>} $fieldset */
    $fieldset = Yaml::parse(tableLayoutSource('resources/fieldsets/uamsweb_block_fad_providers.yaml'));
    $handles = array_column($fieldset['fields'], 'handle');
    $at = array_flip($handles);
    $layout = $fieldset['fields'][$at['layout'] ?? -1]['field'] ?? [];

    expect($handles)->toContain('layout')
        ->and($at['layout'])->toBeGreaterThan($at['section_display_settings'])
        ->and($at['layout'])->toBeLessThan($at['more_query'])
        ->and($layout['type'])->toBe('button_group')
        ->and($layout['options'])->toBe([['key' => 'cards', 'value' => 'Cards'], ['key' => 'table', 'value' => 'Table']])
        ->and($layout['default'])->toBe('cards')
        ->and($layout['if'])->toBe(['enable_filtering' => 'equals false']);
});
