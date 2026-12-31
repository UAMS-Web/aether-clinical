<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Statamic\Facades\Antlers;
use Statamic\Fields\Values;

/**
 * The item name settings of the `uams_fad_settings` global (UAMS-Web/aether-clinical#411).
 *
 * @param  array<string, mixed>  $settings
 * @param  array<string, mixed>  $context
 */
function renderFadName(string $template, array $settings, array $context = []): string
{
    return (string) Antlers::parse($template, ['uams_fad_settings' => $settings, ...$context], true);
}

dataset('item kinds', [
    'provider', 'location', 'location_descendant', 'expertise', 'expertise_descendant',
    'clinical_resource', 'clinical_resource_type', 'conditions', 'treatments',
]);

it('prints the plural setting, or the singular one for one item', function (string $kind): void {
    $settings = [$kind.'_single_name' => 'Thing', $kind.'_plural_name' => 'Things'];

    expect(renderFadName("{{ fad_name:{$kind} fallback='Old' }}", $settings))->toBe('Things')
        ->and(renderFadName("{{ fad_name:{$kind} fallback='Old' count='1' }}", $settings))->toBe('Thing')
        ->and(renderFadName("{{ fad_name:{$kind} fallback='Old' count='2' }}", $settings))->toBe('Things')
        ->and(renderFadName("{{ fad_name:{$kind} fallback='Old' single='true' }}", $settings))->toBe('Thing');
})->with('item kinds');

it('prints the fallback as written when the setting is empty', function (string $kind): void {
    $template = "{{ fad_name:{$kind} fallback='Old Words' format='Related [name]' }}";

    expect(renderFadName($template, [$kind.'_plural_name' => '  ']))->toBe('Old Words')
        ->and(renderFadName($template, []))->toBe('Old Words');
})->with('item kinds');

it('puts the setting into the format and escapes the result', function (): void {
    $template = "{{ fad_name:conditions fallback='Old' format='Related [name]' }}";

    expect(renderFadName($template, ['conditions_plural_name' => 'A & <B>']))->toBe('Related A &amp; &lt;B&gt;')
        ->and(renderFadName("{{ fad_name:conditions fallback='Old' raw='true' }}", ['conditions_plural_name' => 'A & <B>']))->toBe('A & <B>');
});

it('passes the name to a partial parameter', function (): void {
    $views = sys_get_temp_dir().'/item-names-'.uniqid('', true);
    mkdir($views);
    file_put_contents($views.'/fad_name_probe.antlers.html', '<h2>{{ heading }}</h2>');
    app('view')->addLocation($views);

    try {
        $html = renderFadName(
            "{{ partial:fad_name_probe heading=\"{fad_name:conditions fallback='Old' format='Related [name]'}\" }}",
            ['conditions_plural_name' => 'Illnesses']
        );
    } finally {
        File::deleteDirectory($views);
    }

    expect($html)->toBe('<h2>Related Illnesses</h2>');
});

it('prints the names on a real template', function (): void {
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');

    $html = renderFadName('{{ partial:clinical_expertise/archive_header }}', ['expertise_plural_name' => 'Specialties']);

    expect($html)->toContain('>Specialties</span></h1>');
});

it('leaves no placeholder in the fallback of a provider with no short name', function (): void {
    $text = renderFadName("{{ fad_name:location fallback='Where [Provider Short Name] Practices' }}", [], ['display_name_short_with_prefix' => ['text' => '']]);

    expect($text)->toBe('Where  Practices');
});

it('fills the short name from a group value, as a provider page holds it', function (mixed $value): void {
    $out = (string) Antlers::parse(
        "{{ fad_name:location setting='heading' }}",
        ['uams_fad_settings' => ['heading' => "Where [Provider Short Name] practices, [Provider Short Name's] places"], 'display_name_short_with_prefix' => $value],
        true
    );

    expect(trim($out))->toBe('Where Dr. Kirk practices, Dr. Kirk&#039;s places');
})->with([
    'group values' => [new Values(['text' => 'Dr. Kirk'])],
    'array' => [['text' => 'Dr. Kirk']],
]);
