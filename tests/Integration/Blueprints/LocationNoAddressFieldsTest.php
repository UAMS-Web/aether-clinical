<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;
use UAMSWeb\Aether\Clinical\Computeds\Registration\ClinicalLocationsStructureComputedsRegistrar as Types;

/**
 * A virtual location and an in-home service need no address (UAMS-Web/aether-clinical#367).
 *
 * @command  vendor/bin/pest tests/Integration/Blueprints/LocationNoAddressFieldsTest.php
 */

/**
 * The configuration of one field of the location blueprint, wherever it sits.
 *
 * @param  mixed  $node  The part of the blueprint searched.
 */
function locationFieldConfig(mixed $node, string $handle): mixed
{
    if (! is_array($node)) {
        return null;
    }

    if (($node['handle'] ?? null) === $handle) {
        return $node['config'] ?? $node['field'] ?? null;
    }

    return array_reduce($node, static fn (mixed $found, mixed $child): mixed => $found ?? locationFieldConfig($child, $handle));
}

it('hides and does not require the field for the two types with nowhere to go', function (string $handle): void {
    $blueprint = Yaml::parseFile(servedResourcePath('collection-blueprints/clinical_locations/location.yaml'));
    $config = (array) locationFieldConfig($blueprint, $handle);

    expect(((array) ($config['if'] ?? []))['location_types'] ?? null)
        ->toBe('custom notContainsAny:'.Types::VIRTUAL_CARE_TERM.','.Types::IN_HOME_CARE_TERM)
        ->and($config['validate'] ?? [])->toContain('sometimes');
})->with(['address', 'map', 'regions']);
