<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use UAMSWeb\Aether\Shared\Validation\ValidationRuleRegistry;

/**
 * The CMS Specialty Code and Health Care Provider Taxonomy Code rules, registered by name with the
 * shared rule registry so a blueprint's Rules field resolves them.
 *
 * @command  vendor/bin/pest tests/Integration/Rules/IdentifierRulesTest.php
 */

/**
 * Validate one value against a rule name and return the messages recorded for it.
 *
 * @return list<string>
 */
function identifierRuleMessages(string $rule, mixed $value): array
{
    // Run the registered rule through the validator, as a blueprint's Rules field does
    $validator = Validator::make(['code' => $value], ['code' => $rule]);

    /** @var list<string> $messages */
    $messages = $validator->errors()->get('code');

    return $messages;
}

it('accepts a value that matches the format', function (string $rule, string $value): void {
    // Expect no message for a well-formed code
    expect(identifierRuleMessages($rule, $value))->toBe([]);
})->with([
    'CMS, letter and digit' => ['cms_specialty_code', 'A1'],
    'CMS, two digits' => ['cms_specialty_code', '12'],
    'taxonomy, digits letters digits and X' => ['health_care_provider_taxonomy_code', '207Q00000X'],
    'taxonomy, two letters' => ['health_care_provider_taxonomy_code', '123AB4567X'],
]);

it('refuses a value that does not match the format, with the rule message', function (string $rule, string $value, string $message): void {
    // Expect the one message the rule records, naming the format
    expect(identifierRuleMessages($rule, $value))->toBe([$message]);
})->with(function (): array {
    $cms = "The value must be a valid Centers for Medicare & Medicaid Services Specialty Code with exactly one uppercase alphanumeric character followed by one digit (e.g., 'A1' or '12').";
    $taxonomy = "The value must be a valid code from the Health Care Provider Taxonomy Code Set beginning with three digits, followed by two alphanumeric characters, four digits and 'X' (e.g., '123AB4567X').";

    return [
        'CMS, lowercase letter' => ['cms_specialty_code', 'a1', $cms],
        'CMS, no digit' => ['cms_specialty_code', 'AB', $cms],
        'CMS, three characters' => ['cms_specialty_code', 'A12', $cms],
        'CMS, trailing newline' => ['cms_specialty_code', "A1\n", $cms],
        'taxonomy, missing X' => ['health_care_provider_taxonomy_code', '207Q000000', $taxonomy],
        'taxonomy, lowercase x' => ['health_care_provider_taxonomy_code', '207Q00000x', $taxonomy],
        'taxonomy, letters in the leading three' => ['health_care_provider_taxonomy_code', 'A07Q00000X', $taxonomy],
        'taxonomy, trailing newline' => ['health_care_provider_taxonomy_code', "207Q00000X\n", $taxonomy],
    ];
});

it('lists the CMS rule under its display name and leaves the taxonomy rule to Statamic', function (): void {
    // Read the display names the registry holds
    $names = app(ValidationRuleRegistry::class)->displayNames();

    // Expect the CMS name and no entry for the taxonomy rule
    expect($names)->toHaveKey('cms_specialty_code', 'Centers for Medicare & Medicaid Services (CMS) Specialty Code')
        ->and($names)->not->toHaveKey('health_care_provider_taxonomy_code');
});
