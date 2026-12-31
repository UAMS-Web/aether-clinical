<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;

/**
 * The address on the clinical location card (UAMS-Web/aether-clinical#527).
 *
 * @command  vendor/bin/pest tests/Integration/Views/LocationCardAddressTest.php
 */
beforeEach(function (): void {
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
});

it('prints a comma after the city only when a state follows it', function (array $address, string $printed): void {
    $html = (string) Antlers::parse('{{ partial:clinical_locations/card }}', ['title' => 'Clinic', 'resolved_street_address' => '4301 W Markham St', ...$address], true);

    preg_match('~<p class="card-address".*?</p>~s', $html, $found);
    $text = trim((string) preg_replace('~\s+~', ' ', strip_tags(str_replace('<br>', ' ', $found[0] ?? ''))));

    expect($text)->toBe($printed);
})->with([
    'city and state' => [['resolved_city' => 'Little Rock', 'resolved_state' => 'AR', 'resolved_postal_code' => '72205'], '4301 W Markham St Little Rock, AR 72205'],
    'city only' => [['resolved_city' => 'Little Rock', 'resolved_postal_code' => '72205'], '4301 W Markham St Little Rock 72205'],
    'state only' => [['resolved_state' => 'AR', 'resolved_postal_code' => '72205'], '4301 W Markham St AR 72205'],
]);
