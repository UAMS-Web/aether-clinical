<?php

declare(strict_types=1);

use Carbon\CarbonInterval;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use UAMSWeb\Aether\Clinical\PressGaney\PressGaneyDirectory;
use UAMSWeb\Aether\Clinical\PressGaney\PressGaneyException;

covers(PressGaneyDirectory::class, PressGaneyException::class);

/**
 * The read-only Press Ganey directory client (UAMS-Web/aether-clinical#134), with HTTP faked.
 *
 * @command  vendor/bin/pest tests/Integration/PressGaney/PressGaneyDirectoryTest.php
 */
beforeEach(function (): void {
    config([
        'press_ganey.app_id' => 'app-id-value',
        'press_ganey.app_secret' => 'app-secret-value',
    ]);
    Http::preventStrayRequests();
    Sleep::fake();
});

afterEach(function (): void {
    Sleep::fake(false);
});

it('reports whether both parts of the credential are set', function (): void {
    expect(new PressGaneyDirectory(0)->hasCredentials())->toBeTrue();

    config(['press_ganey.app_secret' => '']);
    expect(new PressGaneyDirectory(0)->hasCredentials())->toBeFalse();

    config(['press_ganey.app_secret' => 'x', 'press_ganey.app_id' => null]);
    expect(new PressGaneyDirectory(0)->hasCredentials())->toBeFalse();
});

it('exchanges the credential for a token with a POST that carries a Content-Length', function (): void {
    Http::fake(['*' => Http::response(['accessToken' => 'tok-123'], 200)]);

    expect(new PressGaneyDirectory(0)->token())->toBe('tok-123');

    Http::assertSent(function (Request $request): bool {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $request->method() === 'POST'
            && str_starts_with($request->url(), 'https://api1.consumerism.pressganey.com/api/service/v1/token/create?')
            && $query === ['appId' => 'app-id-value', 'appSecret' => 'app-secret-value']
            && $request->header('Content-Length') === ['0'];
    });
});

it('refuses to call Press Ganey without a credential', function (): void {
    config(['press_ganey.app_id' => '']);
    Http::fake();

    expect(fn (): string => new PressGaneyDirectory(0)->token())->toThrow(PressGaneyException::class, 'not set in this environment');

    Http::assertNothingSent();
});

it('names the status of a refused token call and never the secret', function (): void {
    Http::fake(['*' => Http::response('no', 401)]);

    try {
        new PressGaneyDirectory(0)->token();
        $this->fail('The refused token call did not throw.');
    } catch (PressGaneyException $pressGaneyException) {
        expect($pressGaneyException->getMessage())->toContain('HTTP 401')
            ->and($pressGaneyException->getMessage())->not->toContain('app-secret-value')
            ->and($pressGaneyException->getMessage())->not->toContain('app-id-value');
    }
});

it('hides the secret when the token call cannot connect', function (): void {
    Http::fake(fn (): never => throw new ConnectionException('cURL error for https://x/?appSecret=app-secret-value'));

    try {
        new PressGaneyDirectory(0)->token();
        $this->fail('The failed token call did not throw.');
    } catch (PressGaneyException $pressGaneyException) {
        expect($pressGaneyException->getMessage())->toContain('token call failed')
            ->and($pressGaneyException->getMessage())->not->toContain('app-secret-value');
    }
});

it('refuses a token response with no token', function (): void {
    Http::fake(['*' => Http::response(['accessToken' => ''], 200)]);

    expect(fn (): string => new PressGaneyDirectory(0)->token())->toThrow(PressGaneyException::class, 'no access token');
});

it('reads every page of a directory with the token in the accessToken header', function (): void {
    Http::fake([
        '*page=1*' => Http::response(['data' => [['id' => 'a'], ['id' => 'b']], 'totalCount' => 3, 'totalPages' => 2, 'currentPage' => 1, 'pageSize' => 100], 200),
        '*page=2*' => Http::response(['data' => [['id' => 'c']], 'totalCount' => 3, 'totalPages' => 2, 'currentPage' => 2, 'pageSize' => 100], 200),
    ]);

    $result = new PressGaneyDirectory(0)->providers('tok-123');

    expect($result['totalCount'])->toBe(3)
        ->and(array_column($result['records'], 'id'))->toBe(['a', 'b', 'c']);

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && str_starts_with($request->url(), 'https://api1.consumerism.pressganey.com/api/v2/entity/providers?')
        && $request->header('accessToken') === ['tok-123']
        && str_contains($request->url(), 'size=100'));
});

it('reads locations from the locations endpoint', function (): void {
    Http::fake(['*' => Http::response(['data' => [['id' => 'l1', 'code' => 'x']], 'totalCount' => 1, 'totalPages' => 1, 'currentPage' => 1, 'pageSize' => 100], 200)]);

    $result = new PressGaneyDirectory(0)->locations('tok');

    expect($result['records'])->toBe([['id' => 'l1', 'code' => 'x']]);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/api/v2/entity/locations?'));
});

it('reports a count that differs from the total so the caller can see a short read', function (): void {
    Http::fake(['*' => Http::response(['data' => [['id' => 'a']], 'totalCount' => 5, 'totalPages' => 1, 'currentPage' => 1, 'pageSize' => 100], 200)]);

    $result = new PressGaneyDirectory(0)->providers('tok');

    expect(count($result['records']))->toBe(1)
        ->and($result['totalCount'])->toBe(5);
});

it('stops on a refused page naming the path, the page and the status', function (): void {
    Http::fake([
        '*page=1*' => Http::response(['data' => [], 'totalCount' => 2, 'totalPages' => 2, 'currentPage' => 1, 'pageSize' => 100], 200),
        '*page=2*' => Http::response('slow down', 429),
    ]);

    expect(fn (): array => new PressGaneyDirectory(0)->providers('tok'))
        ->toThrow(PressGaneyException::class, 'page 2 was refused with HTTP 429');
});

it('stops on a page without the expected fields', function (): void {
    Http::fake(['*' => Http::response(['data' => 'oops'], 200)]);

    expect(fn (): array => new PressGaneyDirectory(0)->providers('tok'))
        ->toThrow(PressGaneyException::class, 'did not have the expected data');
});

it('stops on a page that cannot connect, without a URL in the message', function (): void {
    Http::fake(fn (): never => throw new ConnectionException('cURL error for https://x/?accessToken=tok-123'));

    try {
        new PressGaneyDirectory(0)->providers('tok-123');
        $this->fail('The failed read did not throw.');
    } catch (PressGaneyException $pressGaneyException) {
        expect($pressGaneyException->getMessage())->toContain('read failed on page 1')
            ->and($pressGaneyException->getMessage())->not->toContain('tok-123');
    }
});

it('gives up on a directory that never reports its last page', function (): void {
    Http::fake(['*' => Http::response(['data' => [], 'totalCount' => 0, 'totalPages' => 9999, 'currentPage' => 1, 'pageSize' => 100], 200)]);

    expect(fn (): array => new PressGaneyDirectory(0)->providers('tok'))
        ->toThrow(PressGaneyException::class, 'did not reach its last page within 500 pages');

    Http::assertSentCount(500);
});

/**
 * A two-page fake for the pause tests.
 */
function fakeTwoPages(): void
{
    Http::fake([
        '*page=1*' => Http::response(['data' => [], 'totalCount' => 0, 'totalPages' => 2, 'currentPage' => 1, 'pageSize' => 100], 200),
        '*page=2*' => Http::response(['data' => [], 'totalCount' => 0, 'totalPages' => 2, 'currentPage' => 2, 'pageSize' => 100], 200),
    ]);
}

it('pauses a quarter second between pages by default and not after the last page', function (): void {
    // Sleep records a duration to the millisecond, so the exact default is read from the signature.
    expect(new ReflectionMethod(PressGaneyDirectory::class, '__construct')->getParameters()[0]->getDefaultValue())->toBe(250_000);

    fakeTwoPages();

    new PressGaneyDirectory()->providers('tok');

    Sleep::assertSleptTimes(1);
    Sleep::assertSlept(fn (CarbonInterval $duration): bool => (int) $duration->totalMicroseconds === 250_000, 1);
});

it('pauses for the configured time, down to one microsecond', function (): void {
    fakeTwoPages();

    new PressGaneyDirectory(1)->providers('tok');

    Sleep::assertSleptTimes(1);
    Sleep::assertSlept(fn (CarbonInterval $duration): bool => (int) $duration->totalMicroseconds === 1, 1);
});

it('does not pause when the pause is zero', function (): void {
    fakeTwoPages();

    new PressGaneyDirectory(0)->providers('tok');

    Sleep::assertNeverSlept();
});

it('times out the token call after 15 seconds and a page read after 30', function (): void {
    $timeouts = [];

    Http::fake(function (Request $request, array $options) use (&$timeouts) {
        $timeouts[str_contains($request->url(), 'token/create') ? 'token' : 'page'] = $options['timeout'] ?? null;

        return str_contains($request->url(), 'token/create')
            ? Http::response(['accessToken' => 'tok'], 200)
            : Http::response(['data' => [], 'totalCount' => 0, 'totalPages' => 1, 'currentPage' => 1, 'pageSize' => 100], 200);
    });

    $directory = new PressGaneyDirectory(0);
    $directory->token();
    $directory->providers('tok');

    expect($timeouts)->toBe(['token' => 15, 'page' => 30]);
});

it('sends the token call as JSON with an empty body and a zero Content-Length', function (): void {
    Http::fake(['*' => Http::response(['accessToken' => 'tok'], 200)]);

    new PressGaneyDirectory(0)->token();

    Http::assertSent(fn (Request $request): bool => $request->body() === ''
        && $request->header('Content-Type') === ['application/json']
        && $request->header('Content-Length') === ['0']);
});

it('asks for JSON on every page read', function (): void {
    Http::fake(['*' => Http::response(['data' => [], 'totalCount' => 0, 'totalPages' => 1, 'currentPage' => 1, 'pageSize' => 100], 200)]);

    new PressGaneyDirectory(0)->locations('tok');

    Http::assertSent(fn (Request $request): bool => $request->header('Accept') === ['application/json']);
});

it('names the exception class and nothing else of a failed token call', function (): void {
    Http::fake(fn (): never => throw new ConnectionException('cURL error for https://x/?appSecret=app-secret-value'));

    expect(fn (): string => new PressGaneyDirectory(0)->token())
        ->toThrow(PressGaneyException::class, 'The Press Ganey token call failed ('.ConnectionException::class.').');
});

it('stops on a page that lacks any one of data, totalPages or totalCount', function (array $page): void {
    Http::fake(['*' => Http::response($page, 200)]);

    expect(fn (): array => new PressGaneyDirectory(0)->providers('tok'))
        ->toThrow(PressGaneyException::class, 'did not have the expected data, totalPages and totalCount');
})->with([
    'data' => [['data' => 'oops', 'totalPages' => 1, 'totalCount' => 0]],
    'totalPages' => [['data' => [], 'totalPages' => '1', 'totalCount' => 0]],
    'totalCount' => [['data' => [], 'totalPages' => 1, 'totalCount' => '0']],
]);
