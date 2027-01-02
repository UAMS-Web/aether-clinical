<?php

declare(strict_types=1);

use UAMSWeb\Aether\Clinical\Support\Lists\WordPressListQuery;

/**
 * The translation of a WordPress list address (UAMS-Web/aether-clinical#621).
 */
function wordPressListQuery(): WordPressListQuery
{
    return new WordPressListQuery(
        static fn (string $collection, array $ids): array => array_values(array_map(
            static fn (int $id): string => "{$collection}-{$id}",
            array_filter($ids, static fn (int $id): bool => $id !== 404),
        )),
        static fn (string $value): ?string => $value === 'doe-jane-a' ? 'jane-a-doe' : null,
    );
}

it('names each filter and value as the list does', function (string $list, array $from, array $to): void {
    expect(wordPressListQuery()->translate($list, $from))->toBe($to);
})->with([
    'location types, several' => ['location', ['_location_type' => 'primary-care,hospital'], ['type' => ['primary-care', 'hospital']]],
    'one region and an area by id' => ['location', ['_location_region' => 'central', '_location_aoe' => '12'], ['region' => 'central', 'expertise' => 'clinical_expertise-12']],
    'providers' => [
        'provider',
        ['_alpha' => 'B', '_primary_care' => '1', '_locations' => '5,6', '_physician_gender' => 'female', '_paged' => '2'],
        ['alpha' => 'B', 'primary_care' => 'yes', 'location' => ['clinical_locations-5', 'clinical_locations-6'], 'gender' => 'female', 'page' => '2'],
    ],
    'resources' => [
        'clinical-resource',
        ['_resource_type' => 'text,doc', '_resource_provider' => 'doe-jane-a', '_resource_conditions' => 'asthma'],
        ['type' => ['article', 'document'], 'provider' => 'jane-a-doe', 'condition' => 'asthma'],
    ],
]);

it('leaves out what names nothing here, and keeps other parameters', function (): void {
    $query = wordPressListQuery();

    expect($query->translate('location', ['_location_aoe' => '404', '_location_type' => '<b>', '_paged' => '1', '_sort' => 'x', 'utm_source' => 'news']))
        ->toBe(['utm_source' => 'news'])
        ->and($query->translate('clinical-resource', ['_resource_provider' => 'nobody', '_resource_type' => ['x']]))
        ->toBe([]);
});

it('does not touch an address without a WordPress name for that list', function (string $list, array $from): void {
    expect(wordPressListQuery()->translate($list, $from))->toBeNull();
})->with([
    'the names here' => ['location', ['type' => 'primary-care', 'page' => '2']],
    "another list's name" => ['location', ['_alpha' => 'B']],
    'a name that is not a filter' => ['provider', ['_ga' => '1.2']],
    'not a list' => ['news', ['_paged' => '2']],
]);

it('is never translated twice', function (): void {
    $query = wordPressListQuery();
    $once = $query->translate('provider', ['_alpha' => 'B', '_paged' => '3']);

    expect($query->translate('provider', $once ?? []))->toBeNull();
});
