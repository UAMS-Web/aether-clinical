<?php

declare(strict_types=1);

use UAMSWeb\Aether\Clinical\Search\AreaOfExpertiseSuggestionPresenter;
use UAMSWeb\Aether\Search\Contracts\SuggestionPresenter;

/**
 * The add-on binds its suggestion presenter with `bindIf`, so it supplies the presenter only while
 * the host has not bound its own and only while this provider registers ahead of aether-search's.
 *
 * @command vendor/bin/pest tests/Integration/Search/AreaOfExpertiseSuggestionPresenterBindingTest.php
 */
it('resolves the Area of Expertise presenter for the suggestion contract', function (): void {
    $presenter = app()->make(SuggestionPresenter::class);

    expect($presenter::class)->toBe(AreaOfExpertiseSuggestionPresenter::class);
});
