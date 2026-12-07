<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Search\Result;
use UAMSWeb\Aether\Clinical\Search\AreaOfExpertiseSectionDocument;
use UAMSWeb\Aether\Clinical\Search\AreaOfExpertiseSuggestionPresenter;
use UAMSWeb\Aether\Search\Contracts\EntryVisibility;
use UAMSWeb\Aether\Search\Support\EntrySuggestionPresenter;

uses(MockeryPHPUnitIntegration::class);

covers(AreaOfExpertiseSuggestionPresenter::class);

/**
 * Behavior of `AreaOfExpertiseSuggestionPresenter::present`: an Area of Expertise section
 * subpage becomes a suggestion only while its Area of Expertise exists and the reader may see
 * it, and every other hit goes to the add-on's entry presenter.
 *
 * @command  vendor/bin/pest tests/Integration/Search/AreaOfExpertiseSuggestionPresenterTest.php
 */

/**
 * A presenter whose visibility rule answers `$visible` for every entry.
 */
function aoeSuggestionPresenter(bool $visible): AreaOfExpertiseSuggestionPresenter
{
    $visibility = new readonly class($visible) implements EntryVisibility
    {
        public function __construct(private bool $visible) {}

        public function canView(Entry $entry): bool
        {
            return $this->visible;
        }
    };

    return new AreaOfExpertiseSuggestionPresenter(new EntrySuggestionPresenter($visibility), $visibility);
}

/**
 * The search result for one section subpage of the `aoe-1` Area of Expertise.
 */
function aoeSuggestionSectionResult(): Result
{
    return new Result(
        new AreaOfExpertiseSectionDocument('aoe-1', 'locations', 'Cancer Care: Locations', '/cancer-care/locations', 'default'),
        AreaOfExpertiseSectionDocument::REFERENCE_PREFIX,
    );
}

it('hands a hit that is not a section subpage to the entry presenter', function (): void {
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('value')->with('title')->andReturn('Cancer Care');
    $entry->shouldReceive('url')->andReturn('/cancer-care');
    $entry->shouldReceive('collectionHandle')->andReturn('areas_of_expertise');

    // The entry presenter's empty label shows the suggestion came from it, not from this presenter
    expect(aoeSuggestionPresenter(true)->present(new Result($entry, 'entry')))
        ->toBe(['title' => 'Cancer Care', 'url' => '/cancer-care', 'type' => '']);
});

it('presents a section subpage of a visible Area of Expertise', function (): void {
    EntryFacade::shouldReceive('find')->once()->with('aoe-1')->andReturn(Mockery::mock(Entry::class));

    expect(aoeSuggestionPresenter(true)->present(aoeSuggestionSectionResult()))
        ->toBe(['title' => 'Cancer Care: Locations', 'url' => '/cancer-care/locations', 'type' => 'Area of Expertise']);
});

it('drops a section subpage whose Area of Expertise the reader may not see', function (): void {
    EntryFacade::shouldReceive('find')->once()->with('aoe-1')->andReturn(Mockery::mock(Entry::class));

    expect(aoeSuggestionPresenter(false)->present(aoeSuggestionSectionResult()))->toBeNull();
});

it('drops a section subpage whose Area of Expertise no longer exists', function (): void {
    EntryFacade::shouldReceive('find')->once()->with('aoe-1')->andReturn(null);

    expect(aoeSuggestionPresenter(true)->present(aoeSuggestionSectionResult()))->toBeNull();
});
