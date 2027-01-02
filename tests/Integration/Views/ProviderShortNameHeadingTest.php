<?php

declare(strict_types=1);

use Statamic\Entries\Entry as EntryObject;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;

/**
 * The provider page's locations and related resources headings, rendered from a `people` entry
 * whose short name is a computed group, as on a site (UAMS-Web/aether-clinical#495).
 *
 * @command  vendor/bin/pest tests/Integration/Views/ProviderShortNameHeadingTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('clinical');
});

/**
 * The headings of the provider profile, as the template writes them, for a person with the
 * given short name.
 *
 * @return list<string>
 */
function providerHeadings(string $shortName): array
{
    CollectionFacade::make('people')->save();
    CollectionFacade::computed('people', 'display_name_short_with_prefix', fn (): array => ['text' => $shortName]);

    $blueprint = Blueprint::make('provider');
    $blueprint->setNamespace('collections.people');
    $blueprint->setContents(['fields' => [
        ['handle' => 'title', 'field' => ['type' => 'text']],
        ['handle' => 'display_name_short_with_prefix', 'field' => [
            'type' => 'group',
            'visibility' => 'computed',
            'fields' => [['handle' => 'text', 'field' => ['type' => 'text']]],
        ]],
    ]]);
    $blueprint->save();

    /** @var EntryObject $person */
    $person = Entry::make();
    $person->collection('people');
    $person->blueprint('provider');
    $person->id('person');
    $person->slug('person');
    $person->data(['title' => 'Kirk, James']);
    $person->save();

    $found = mustBe(EntryObject::class, Entry::find('person'), 'the person');
    $source = (string) file_get_contents(servedResourcePath('views/people/provider/_profile.antlers.html'));
    preg_match_all('/heading="\{(fad_name:heading [^}]+)\}"/', $source, $matches);

    /** @var array<string, mixed> $context */
    $context = $found->toDeferredAugmentedArray();

    return array_map(
        fn (string $tag): string => trim((string) Antlers::parse('{{ '.$tag.' }}', $context, true)),
        $matches[1]
    );
}

it('names the provider in the profile headings', function (): void {
    expect(providerHeadings('Dr. Kirk'))->toBe([
        'Resources Related to Dr. Kirk',
        'Conditions Diagnosed or Treated by Dr. Kirk',
        'Medical Treatments and Procedures Performed or Prescribed by Dr. Kirk',
        'Locations Where Dr. Kirk Practices',
    ]);
});

it('leaves no doubled or trailing space for a provider with no short name', function (): void {
    expect(providerHeadings(''))->toBe([
        'Resources Related to',
        'Conditions Diagnosed or Treated by',
        'Medical Treatments and Procedures Performed or Prescribed by',
        'Locations Where Practices',
    ]);
});
