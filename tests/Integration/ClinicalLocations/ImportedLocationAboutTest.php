<?php

declare(strict_types=1);

use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Entry;

it('renders saved imported About content before and after a rerun', function (): void {
    $entry = mustBe(StatamicEntry::class, Entry::make(), 'the location entry');
    $entry->collection('clinical_locations');
    $entry->blueprint('location');
    $entry->locale('default');
    $entry->id('imported-clinic-about');
    $entry->slug('clinic');
    $entry->published(true);

    // The importer saves an empty attrs array on ordinary paragraphs, including list items.
    $paragraph = static fn (array $content): array => ['type' => 'paragraph', 'attrs' => [], 'content' => $content];
    $text = static fn (string $copy): array => ['type' => 'text', 'text' => $copy];
    $lead = $paragraph([
        $text('Arrive at the front desk. '),
        [...$text('Check your appointment'), 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://example.test/appointments']]]],
    ]);
    $section = static fn (string $copy): array => [
        'id' => 'imported-description',
        'type' => 'section',
        'enabled' => true,
        'heading' => 'Services',
        'body' => [
            $paragraph([[...$text($copy), 'marks' => [['type' => 'bold']]]]),
            ['type' => 'bulletList', 'content' => [['type' => 'listItem', 'content' => [$paragraph([$text('Lab services')])]]]],
        ],
    ];
    $affiliation = [
        'id' => 'imported-affiliation',
        'type' => 'affiliation',
        'enabled' => true,
        'body' => [$paragraph([$text('Part of the teaching clinic network.')])],
    ];

    $entry->data([
        'title' => 'Clinic',
        'about' => [$lead],
        'description_sections' => [$section('Primary care is available.'), $affiliation],
    ]);
    expect($entry->save())->not->toBeFalse();

    $render = static function (): string {
        $current = mustBe(StatamicEntry::class, Entry::find('imported-clinic-about'), 'the saved location');
        $scope = $current->toDeferredAugmentedArray(['title', 'about', 'description_sections']);
        if (! \is_array($scope)) {
            throw new RuntimeException('Could not build the location About view data.');
        }

        return (string) Antlers::parse('{{ partial:clinical_locations/profile_overview }}', $scope, true);
    };

    expect($render())->toContain(
        'Arrive at the front desk.',
        'href="https://example.test/appointments"',
        '<h3>Services</h3>',
        '<strong>Primary care is available.</strong>',
        'Lab services',
        'Part of the teaching clinic network.',
    );

    // A rerun can replace one section while retaining the lead and affiliation already on disk.
    $entry->set('description_sections', [$section('Walk-in visits are available.'), $affiliation]);
    expect($entry->save())->not->toBeFalse();

    expect($render())
        ->toContain(
            'Arrive at the front desk.',
            'href="https://example.test/appointments"',
            '<h3>Services</h3>',
            '<strong>Walk-in visits are available.</strong>',
            'Lab services',
            'Part of the teaching clinic network.',
        )
        ->not->toContain('Primary care is available.');
});
