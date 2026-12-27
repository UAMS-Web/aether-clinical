<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Nppes;

/**
 * What the primary taxonomy code on a provider's NPI record can tell us about their specialty.
 */
enum PrimaryTaxonomyStatus
{
    /**
     * A code an individual provider may hold.
     */
    case Individual;

    /**
     * The code for a student or trainee, which providers often leave in place after training.
     */
    case Student;

    /**
     * A code that only groups others, such as Pathology, and that nobody should hold itself.
     */
    case Grouping;

    /**
     * A code outside the individual code set, such as an organization's or a group practice's.
     */
    case NotIndividual;

    /**
     * No code is marked as the primary one.
     */
    case None;

    /**
     * Whether to ask the provider if the code is current. Every other status is treated as
     * "not current" without asking.
     */
    public function shouldAsk(): bool
    {
        return $this === self::Individual;
    }
}
