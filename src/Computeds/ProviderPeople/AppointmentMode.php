<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Computeds\ProviderPeople;

use Statamic\Entries\Entry;

/**
 * How a patient reaches a provider, as the person's `appointment_mode` field stores it
 * (UAMS-Web/aether-clinical#352). A person with no mode is read from the older yes/no fields.
 */
enum AppointmentMode: string
{
    case DirectBooking = 'direct_booking';
    case ReferralRequired = 'referral_required';
    case WorkflowReferred = 'workflow_referred';
    case NotBookable = 'not_bookable';

    /**
     * The mode stored on a person, or null when none is.
     */
    public static function of(Entry $person): ?self
    {
        $stored = $person->get('appointment_mode');

        return is_string($stored) ? self::tryFrom($stored) : null;
    }

    /**
     * Whether a person has a mode with no booking link, where a note says who arranges the visit.
     */
    public static function hasNoBooking(Entry $person): bool
    {
        return self::of($person)?->offersNoBooking() === true;
    }

    /**
     * Whether this mode has no booking link.
     */
    public function offersNoBooking(): bool
    {
        return $this === self::WorkflowReferred || $this === self::NotBookable;
    }

    /**
     * Whether new patients need a referral. A mode answers in place of the person's
     * `referral_required` field, and a mode with no booking link has no referral sentence.
     *
     * @param  Entry  $person  The person.
     * @param  bool  $stored  The field's answer, as the caller reads it.
     */
    public static function referral(Entry $person, bool $stored): bool
    {
        $mode = self::of($person);

        return $mode instanceof self ? $mode === self::ReferralRequired : $stored;
    }
}
