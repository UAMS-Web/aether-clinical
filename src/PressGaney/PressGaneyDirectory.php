<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\PressGaney;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Reads Press Ganey's provider and location directories, read-only.
 *
 * The host is fixed here rather than configured, so no editor or environment
 * value decides where the Application Secret is sent. Both directories are one
 * paginated list each with no server-side filter (`GET /api/v2/entity/providers`
 * and `/locations`, `size` at most 100), so a caller reads every page and
 * compares what it read with the `totalCount` the last page reports.
 */
final class PressGaneyDirectory
{
    private const string BASE_URL = 'https://api1.consumerism.pressganey.com';

    private const int PAGE_SIZE = 100;

    /**
     * Upper bound on pages read from one directory, so a response that never
     * reports its last page ends the read instead of looping.
     */
    private const int MAX_PAGES = 500;

    /**
     * @param  int  $pauseMicroseconds  Pause between pages; Press Ganey allows 5 requests per second
     */
    public function __construct(private readonly int $pauseMicroseconds = 250_000) {}

    /**
     * Whether both parts of the Application credential are set in this environment.
     */
    public function hasCredentials(): bool
    {
        return $this->credential('app_id') !== null && $this->credential('app_secret') !== null;
    }

    /**
     * Exchange the Application credential for an access token.
     *
     * @throws PressGaneyException When the credential is missing, the call is refused or fails, or no token returns
     */
    public function token(): string
    {
        $appId = $this->credential('app_id');
        $appSecret = $this->credential('app_secret');

        if ($appId === null || $appSecret === null) {
            throw new PressGaneyException('The Press Ganey Application ID or Secret is not set in this environment.');
        }

        $query = http_build_query(['appId' => $appId, 'appSecret' => $appSecret]);

        try {
            // The token call takes no body, but Press Ganey answers HTTP 411 without a Content-Length.
            $response = Http::timeout(15)
                ->withHeaders(['Content-Type' => 'application/json', 'Content-Length' => '0'])
                ->withBody('', 'application/json')
                ->send('POST', self::BASE_URL.'/api/service/v1/token/create?'.$query);
        } catch (Throwable $throwable) {
            throw new PressGaneyException('The Press Ganey token call failed ('.$throwable::class.').', $throwable->getCode(), $throwable);
        }

        $this->assertOk($response, 'token call');

        $token = $response->json('accessToken');

        if (! \is_string($token) || $token === '') {
            throw new PressGaneyException('The Press Ganey token call returned no access token.');
        }

        return $token;
    }

    /**
     * Every provider record, paged.
     *
     * @return array{records: list<array<string, mixed>>, totalCount: int}
     *
     * @throws PressGaneyException When a page is refused, fails or has an unexpected shape
     */
    public function providers(string $token): array
    {
        return $this->readAll('/api/v2/entity/providers', $token);
    }

    /**
     * Every location record, paged.
     *
     * @return array{records: list<array<string, mixed>>, totalCount: int}
     *
     * @throws PressGaneyException When a page is refused, fails or has an unexpected shape
     */
    public function locations(string $token): array
    {
        return $this->readAll('/api/v2/entity/locations', $token);
    }

    /**
     * Read one directory page by page.
     *
     * @return array{records: list<array<string, mixed>>, totalCount: int}
     */
    private function readAll(string $path, string $token): array
    {
        $records = [];

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            try {
                $response = Http::timeout(30)
                    ->withHeaders(['accessToken' => $token, 'Accept' => 'application/json'])
                    ->get(self::BASE_URL.$path, ['page' => $page, 'size' => self::PAGE_SIZE]);
            } catch (ConnectionException $connectionException) {
                throw new PressGaneyException(sprintf('The Press Ganey %s read failed on page %d (%s).', $path, $page, $connectionException::class), $connectionException->getCode(), $connectionException);
            }

            $this->assertOk($response, sprintf('%s read, page %d', $path, $page));

            $data = $response->json('data');
            $totalPages = $response->json('totalPages');
            $total = $response->json('totalCount');

            if (! \is_array($data) || ! \is_int($totalPages) || ! \is_int($total)) {
                throw new PressGaneyException(sprintf('The Press Ganey %s read, page %d, did not have the expected data, totalPages and totalCount.', $path, $page));
            }

            foreach ($data as $record) {
                if (\is_array($record)) {
                    /** @var array<string, mixed> $record */
                    $records[] = $record;
                }
            }

            if ($page >= $totalPages) {
                return ['records' => $records, 'totalCount' => $total];
            }

            if ($this->pauseMicroseconds > 0) {
                usleep($this->pauseMicroseconds);
            }
        }

        throw new PressGaneyException(sprintf('The Press Ganey %s read did not reach its last page within %d pages.', $path, self::MAX_PAGES));
    }

    /**
     * Refuse any status other than 200, naming the step and the status only.
     */
    private function assertOk(Response $response, string $step): void
    {
        if ($response->status() !== 200) {
            throw new PressGaneyException(sprintf('The Press Ganey %s was refused with HTTP %d.', $step, $response->status()));
        }
    }

    /**
     * A credential part, or null when it is unset or empty.
     */
    private function credential(string $key): ?string
    {
        $value = config('press_ganey.'.$key);

        return \is_string($value) && $value !== '' ? $value : null;
    }
}
