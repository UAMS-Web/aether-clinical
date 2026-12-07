<?php

declare(strict_types=1);

// cspell:ignore negationbe

/**
 * Validation messages the add-on's rules report, read as `aether-clinical::validation.<key>`.
 *
 * A host overrides a line in `lang/vendor/aether-clinical/en/validation.php`.
 *
 * `:negationbe` is the `negation` parameter (`'not '` or `''`) written against the word
 * it qualifies, so the message reads "must not be" or "must be" with no doubled space.
 */
return [
    'specialty_taxonomy_term_type' => [
        'invalid_rule_config' => 'The specialty taxonomy term rule uses unknown parameters ":alias". Use the same token as in `query_scopes` (e.g., `specialty`, `subspecialty_acgme`, `medical_research_specialty`) or a comma form such as `specialty,medical`, `subspecialty,non-medical`, or shorthand `medical_specialty`.',
        'not_found' => 'The selected specialty taxonomy term (:id) could not be found.',
        'wrong_taxonomy' => 'The selected term (:id) is not in the taxonomy required for this rule (found: :taxonomy).',
        'wrong_type' => 'The selected term (:id) has specialty/subspecialty type ":type" but must have type ":expected" for this rule.',
        'wrong_medical_query' => 'The selected term (:id) must :negationbe flagged as a medical research specialty or subspecialty (found: :actual).',
    ],
];
