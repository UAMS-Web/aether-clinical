<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Support\Locations;

/**
 * How providers practicing at a location can qualify for a clinical provider profile.
 *
 * The backing values are what a location's `provider_qualification` field stores, decided on
 * `UAMS-Web/aether-clinical#185` and `#186`.
 */
enum ProviderQualification: string
{
    /**
     * The field on the `clinical_locations` `location` blueprint.
     */
    public const string FIELD = 'provider_qualification';

    case UsualRules = 'usual_rules';
    case EveryProvider = 'every_provider';
    case TreatmentTeam = 'treatment_team';

    /**
     * The choice a stored value means. A location with no stored value, or one that is not a
     * choice, follows the usual rules only.
     *
     * @param  mixed  $value  The location's stored value
     */
    public static function fromStored(mixed $value): self
    {
        return \is_string($value) ? self::tryFrom($value) ?? self::UsualRules : self::UsualRules;
    }
}
