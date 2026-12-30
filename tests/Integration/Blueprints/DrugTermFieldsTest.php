<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Statamic\Facades\Antlers;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\Facades\YAML;
use Statamic\Fields\Field;
use Statamic\Fields\Value;
use Statamic\Fieldtypes\Terms;
use Statamic\Taxonomies\LocalizedTerm;
use Statamic\Taxonomies\Taxonomy as TaxonomyInstance;
use Statamic\Taxonomies\Term as TermInstance;

/**
 * The `drugs` term fields of treatments, conditions and medical tests and their structured data
 * (UAMS-Web/aether-clinical#414, #415, #416).
 */
/**
 * @return array<mixed>|string|null
 */
function drugBlueprintField(string $blueprint, string $handle): array|string|null
{
    $contents = YAML::file(dirname(__DIR__, 3)."/resources/collection-blueprints/{$blueprint}.yaml")->parse();

    $fields = collect(Arr::wrap(data_get($contents, 'tabs')))
        ->flatMap(fn (mixed $tab): array => Arr::wrap(data_get($tab, 'sections')))
        ->flatMap(fn (mixed $section): array => Arr::wrap(data_get($section, 'fields')));

    $found = data_get($fields->firstWhere('handle', $handle), 'field');

    return is_array($found) || is_string($found) ? $found : null;
}

it('chooses drugs terms', function (string $blueprint, string $handle, ?array $conditions): void {
    $field = drugBlueprintField($blueprint, $handle);

    expect($field)->toMatchArray(['type' => 'terms', 'taxonomies' => ['drugs'], 'create' => false])
        ->and($field['if'] ?? null)->toBe($conditions);
})->with([
    'treatment drugs' => ['clinical_services/clinical_service', 'schema_drugs', ['schema_type.selections' => 'contains TherapeuticProcedure', 'schema_drug_query' => 'equals true']],
    'test affected by' => ['clinical_services/clinical_service', 'schema_affected_by', ['schema_type.selections' => 'contains MedicalTest']],
    'condition drugs' => ['clinical_conditions/clinical_condition', 'schema_drugs', null],
    'secondary prevention' => ['clinical_conditions/clinical_condition', 'schema_secondary_prevention_drugs', null],
    'possible treatment' => ['clinical_conditions/clinical_condition', 'schema_possible_treatment_drugs', null],
]);

it('has no inline drug rows, and keeps the treatment relationships', function (): void {
    expect(drugBlueprintField('clinical_services/clinical_service', 'schema_drug'))->toBeNull()
        ->and(drugBlueprintField('clinical_conditions/clinical_condition', 'schema_possible_treatment'))->not->toBeNull()
        ->and(drugBlueprintField('clinical_conditions/clinical_condition', 'schema_secondary_prevention'))->not->toBeNull();
});

/**
 * @param  array<int, array<string, mixed>>  $terms
 */
function schemaDrugs(array $terms): string
{
    return (string) Antlers::parse('{{ drug_nodes :terms="chosen" }}', ['chosen' => $terms], true);
}

it('names each chosen drug with its names, status and RxCUI', function (): void {
    $json = schemaDrugs([
        ['name' => 'Advil', 'proprietary_name' => ['Advil'], 'non_proprietary_name' => ['ibuprofen', 'ibuprofen sodium'], 'drug_prescription_status' => 'PrescriptionOnly', 'rxcui' => '5640'],
        ['title' => 'Aspirin', 'drug_prescription_status' => 'false', 'rxcui' => ''],
    ]);

    expect(json_decode($json, true, flags: JSON_THROW_ON_ERROR))->toBe([
        ['@type' => 'Drug', 'name' => 'Advil', 'proprietaryName' => 'Advil', 'nonProprietaryName' => ['ibuprofen', 'ibuprofen sodium'], 'prescriptionStatus' => 'https://schema.org/PrescriptionOnly', 'rxcui' => '5640'],
        ['@type' => 'Drug', 'name' => 'Aspirin'],
    ]);
});

it('emits nothing when no drug is chosen', function (): void {
    expect(schemaDrugs([]))->toBe('')
        ->and(schemaDrugs([['name' => ' ']]))->toBe('');
});

it('runs as a tag where the entry holds the drug fields, as a schema template renders it', function (string $field): void {
    $terms = [['name' => 'Advil']];
    $context = ['schema_drugs' => $terms, $field => $terms];

    $json = (string) Antlers::parse('{{ drug_nodes :terms="'.$field.'" }}', $context, true);

    expect(json_decode($json, true, flags: JSON_THROW_ON_ERROR))->toBe([['@type' => 'Drug', 'name' => 'Advil']]);
})->with(['schema_drugs', 'schema_affected_by', 'schema_possible_treatment_drugs', 'schema_secondary_prevention_drugs']);

it('reads real terms from the augmented value of a terms field', function (): void {
    $taxonomy = mustBe(TaxonomyInstance::class, Taxonomy::make('drugs'), 'the drugs taxonomy');
    $taxonomy->save();

    $term = mustBe(TermInstance::class, Term::make('advil'), 'a drug term');
    $term->taxonomy('drugs');

    $localized = mustBe(LocalizedTerm::class, $term->inDefaultLocale(), 'the term localization');
    $localized->data(['title' => 'Advil', 'rxcui' => '5640']);
    $localized->save();

    $fieldtype = (new Terms)->setField(new Field('schema_drugs', ['type' => 'terms', 'taxonomies' => ['drugs']]));
    $context = ['schema_drugs' => new Value(['advil'], 'schema_drugs', $fieldtype)];

    $json = (string) Antlers::parse('{{ drug_nodes :terms="schema_drugs" }}', $context, true);

    expect(json_decode($json, true, flags: JSON_THROW_ON_ERROR))->toBe([['@type' => 'Drug', 'name' => 'Advil', 'rxcui' => '5640']]);
});
