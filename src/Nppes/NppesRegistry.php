<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Nppes;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Reads the taxonomy codes on an NPI's record in the National Plan and Provider Enumeration
 * System (NPPES), the public registry of National Provider Identifiers.
 *
 * The registry needs no credential. Its host is fixed here rather than configured, so no setting
 * decides where a provider's NPI is sent.
 */
final class NppesRegistry
{
    private const string URL = 'https://npiregistry.cms.hhs.gov/api/';

    private const string VERSION = '2.1';

    /**
     * The taxonomy codes on an NPI's record, each once, in the record's order.
     *
     * A record repeats a code for each state license it lists, with the primary mark on one of
     * them, so a repeated code is primary when any of its rows is.
     *
     * @param  string  $npi  The ten-digit NPI
     * @return list<NpiTaxonomyCode>|null The codes, or null when the registry has no record of the NPI
     *
     * @throws NppesException When the NPI is not ten digits, or the registry cannot be read
     */
    public function taxonomyCodes(string $npi): ?array
    {
        if (preg_match('/\A\d{10}\z/', $npi) !== 1) {
            throw new NppesException('An NPI is ten digits, so the registry was not asked.');
        }

        try {
            $response = Http::timeout(10)
                ->acceptJson()
                ->get(self::URL, ['version' => self::VERSION, 'number' => $npi]);
        } catch (ConnectionException $connectionException) {
            throw new NppesException('The NPI registry could not be reached.', 0, $connectionException);
        }

        if ($response->status() !== 200) {
            throw new NppesException(sprintf('The NPI registry answered with HTTP %d.', $response->status()));
        }

        // The registry also answers 200 for a request it refuses, with `Errors` and no `results`
        $results = $response->json('results');

        if (! \is_array($results)) {
            throw new NppesException('The NPI registry answered without a list of results.');
        }

        if ($results === []) {
            return null;
        }

        $rows = $response->json('results.0.taxonomies');

        if (! \is_array($rows)) {
            throw new NppesException('The NPI registry answered with a record that lists no taxonomies.');
        }

        return $this->codes($rows);
    }

    /**
     * Merge a record's taxonomy rows into one code each.
     *
     * @param  array<array-key, mixed>  $rows
     * @return list<NpiTaxonomyCode>
     */
    private function codes(array $rows): array
    {
        $codes = [];

        foreach ($rows as $row) {
            $code = \is_array($row) ? $row['code'] ?? null : null;

            if (! \is_array($row) || ! \is_string($code) || $code === '') {
                throw new NppesException('The NPI registry answered with a taxonomy that has no code.');
            }

            $description = $row['desc'] ?? null;

            $codes[$code] = new NpiTaxonomyCode(
                $code,
                \is_string($description) ? $description : '',
                ($row['primary'] ?? null) === true || (isset($codes[$code]) && $codes[$code]->primary),
            );
        }

        return array_values($codes);
    }
}
