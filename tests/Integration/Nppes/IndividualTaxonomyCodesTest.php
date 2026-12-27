<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Statamic\Entries\Entry as EntryInstance;
use UAMSWeb\Aether\Clinical\Nppes\IndividualTaxonomyCodes;
use UAMSWeb\Aether\Clinical\Nppes\NpiTaxonomyCode;
use UAMSWeb\Aether\Clinical\Nppes\PrimaryTaxonomyStatus;

covers(IndividualTaxonomyCodes::class, PrimaryTaxonomyStatus::class);

/**
 * Classifying the primary code on an NPI record, and the codes that can replace it
 * (UAMS-Web/uams-statamic#276).
 *
 * @command vendor/bin/pest tests/Integration/Nppes/IndividualTaxonomyCodesTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('individual-taxonomy-codes');

    taxonomyEntry('internal-medicine', ['title' => 'Internal Medicine Physician', 'code' => '207R00000X', 'code_valid' => true, 'extension_query' => false]);
    taxonomyEntry('dentist', ['title' => 'Dentist', 'code' => '122300000X', 'code_valid' => true, 'extension_query' => false]);
    taxonomyEntry('pathology', ['title' => 'Pathology', 'code' => '207Z00000X', 'code_valid' => false, 'extension_query' => false]);
    taxonomyEntry('dental-providers', ['title' => 'Dental Providers', 'code_valid' => false, 'extension_query' => false]);
    // Extensions store no code-set fields; these two do, so only the extension mark can leave them out
    taxonomyEntry('nursing-support', ['title' => 'Nursing Support', 'code' => '999900000X', 'code_valid' => true, 'extension_query' => true]);
    taxonomyEntry('unpublished', ['title' => 'Chiropractor', 'code' => '111N00000X', 'code_valid' => true, 'extension_query' => false], false);
});

afterEach(function (): void {
    File::deleteDirectory(storage_path('framework/testing/individual-taxonomy-codes'));
});

/**
 * Save a `clinical_specializations` entry.
 *
 * @param  array<string, mixed>  $data
 */
function taxonomyEntry(string $slug, array $data, bool $published = true): void
{
    $entry = new EntryInstance;
    $entry->collection('clinical_specializations');
    $entry->locale('default');
    $entry->id($slug);
    $entry->slug($slug);
    $entry->published($published);
    $entry->data($data);
    $entry->saveQuietly();
}

it('classifies the primary code', function (string $code, PrimaryTaxonomyStatus $status, bool $asks): void {
    $classified = new IndividualTaxonomyCodes()->classifyPrimary([
        new NpiTaxonomyCode('122300000X', 'Dentist', false),
        new NpiTaxonomyCode($code, '', true),
    ]);

    expect($classified)->toBe($status)
        ->and($classified->shouldAsk())->toBe($asks);
})->with([
    'a valid individual code' => ['207R00000X', PrimaryTaxonomyStatus::Individual, true],
    'the student code' => ['390200000X', PrimaryTaxonomyStatus::Student, false],
    'a code that only groups others' => ['207Z00000X', PrimaryTaxonomyStatus::Grouping, false],
    "a hospital's code" => ['282N00000X', PrimaryTaxonomyStatus::NotIndividual, false],
    "an extension's code" => ['999900000X', PrimaryTaxonomyStatus::NotIndividual, false],
    "an unpublished entry's code" => ['111N00000X', PrimaryTaxonomyStatus::NotIndividual, false],
]);

it('has nothing to ask about when no code is primary', function (): void {
    $codes = new IndividualTaxonomyCodes;

    expect($codes->classifyPrimary([]))->toBe(PrimaryTaxonomyStatus::None)
        ->and($codes->classifyPrimary([new NpiTaxonomyCode('207R00000X', '', false)]))->toBe(PrimaryTaxonomyStatus::None)
        ->and(PrimaryTaxonomyStatus::None->shouldAsk())->toBeFalse();
});

it('offers the valid codes by title, with no extension, grouping code or unpublished entry', function (): void {
    $ids = [];

    foreach (new IndividualTaxonomyCodes()->replacements()->get() as $entry) {
        $ids[] = $entry instanceof EntryInstance ? $entry->id() : null;
    }

    expect($ids)->toBe(['dentist', 'internal-medicine']);
});
