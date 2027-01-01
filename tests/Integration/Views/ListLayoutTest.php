<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;

/**
 * The layout the clinical list pages share (`find_a_doc/list_layout`).
 *
 * @command  vendor/bin/pest tests/Integration/Views/ListLayoutTest.php
 */
it('prints the filter heading first in its column, then "Close filters"', function (): void {
    $html = (string) Antlers::parse('{{ partial:find_a_doc/list_layout filters_heading="Search Providers" }}', [], true);

    expect($html)->toMatch('~id="list-filters"[^>]*>\s*<h2 class="h4">Search Providers</h2>\s*<button[^>]*aria-label="Close filters"~');
});

it('marks the list for the script that updates it in place', function (): void {
    $html = (string) Antlers::parse('{{ partial:find_a_doc/list_layout filters_heading="Search Providers" }}', [], true);

    expect($html)->toContain('data-clinical-list', 'data-clinical-results', 'data-clinical-loading hidden')
        ->toMatch('~<script type="module" src="[^"]*/vendor/aether-clinical/frontend/list-updates\.js\?v=[0-9a-f]{8}"></script>~');
});
