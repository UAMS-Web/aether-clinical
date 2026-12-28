<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Nppes;

/**
 * One taxonomy code on an NPI's registry record.
 */
final readonly class NpiTaxonomyCode
{
    /**
     * @param  string  $code  The ten-character code, such as `207R00000X`
     * @param  string  $description  The registry's own description of the code, or '' when it gives none
     * @param  bool  $primary  Whether the record marks the code as the primary one
     */
    public function __construct(
        public string $code,
        public string $description,
        public bool $primary,
    ) {}
}
