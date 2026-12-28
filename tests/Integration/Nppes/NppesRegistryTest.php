<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use UAMSWeb\Aether\Clinical\Nppes\NpiTaxonomyCode;
use UAMSWeb\Aether\Clinical\Nppes\NppesException;
use UAMSWeb\Aether\Clinical\Nppes\NppesRegistry;

covers(NppesRegistry::class, NpiTaxonomyCode::class, NppesException::class);

/**
 * Reading the taxonomy codes on an NPI record (UAMS-Web/uams-statamic#276), with HTTP faked.
 *
 * The answers have the registry's shape and made-up content. `1234567893` is the example number
 * in the federal check-digit instructions, not a provider's.
 *
 * @command vendor/bin/pest tests/Integration/Nppes/NppesRegistryTest.php
 */
beforeEach(function (): void {
    Http::preventStrayRequests();
});

/**
 * Fake the registry's answer for one record with these taxonomy rows.
 *
 * @param  list<mixed>  $taxonomies
 */
function nppesAnswers(array $taxonomies): void
{
    Http::fake(['https://npiregistry.cms.hhs.gov/api/*' => Http::response([
        'result_count' => 1,
        'results' => [['number' => '1234567893', 'enumeration_type' => 'NPI-1', 'taxonomies' => $taxonomies]],
    ])]);
}

/**
 * The codes the registry reader returns, as plain arrays.
 *
 * @return list<array{string, string, bool}>|null
 */
function nppesCodes(): ?array
{
    $codes = new NppesRegistry()->taxonomyCodes('1234567893');

    return $codes === null ? null : array_map(
        fn (NpiTaxonomyCode $code): array => [$code->code, $code->description, $code->primary],
        $codes,
    );
}

it('returns every code on the record and marks the primary', function (): void {
    nppesAnswers([
        ['code' => '390200000X', 'desc' => 'Student', 'primary' => false, 'state' => '', 'license' => ''],
        ['code' => '207R00000X', 'desc' => 'Internal Medicine', 'primary' => true, 'state' => 'AR', 'license' => 'E-0001'],
    ]);

    expect(nppesCodes())->toBe([
        ['390200000X', 'Student', false],
        ['207R00000X', 'Internal Medicine', true],
    ]);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && $request->url() === 'https://npiregistry.cms.hhs.gov/api/?version=2.1&number=1234567893'
        && $request->hasHeader('Accept', 'application/json'));
});

it('returns a code listed for several states once, and keeps its primary mark', function (bool $first): void {
    nppesAnswers([
        ['code' => '207R00000X', 'desc' => 'Internal Medicine', 'primary' => $first, 'state' => 'AR'],
        ['code' => '207RC0000X', 'desc' => 'Cardiovascular Disease', 'primary' => false, 'state' => 'AR'],
        ['code' => '207R00000X', 'desc' => 'Internal Medicine', 'primary' => ! $first, 'state' => 'TN'],
    ]);

    expect(nppesCodes())->toBe([
        ['207R00000X', 'Internal Medicine', true],
        ['207RC0000X', 'Cardiovascular Disease', false],
    ]);
})->with(['marked on the first row' => true, 'marked on the last row' => false]);

it('does not mark a repeated code primary when none of its rows is', function (): void {
    nppesAnswers([
        ['code' => '207R00000X', 'desc' => null, 'primary' => false],
        ['code' => '207R00000X', 'primary' => 'true'],
    ]);

    expect(nppesCodes())->toBe([['207R00000X', '', false]]);
});

it('returns an empty list for a record with no codes', function (): void {
    nppesAnswers([]);

    expect(nppesCodes())->toBe([]);
});

it('returns null when the registry has no record', function (): void {
    Http::fake(['*' => Http::response(['result_count' => 0, 'results' => []])]);

    expect(nppesCodes())->toBeNull();
});

it('fails, rather than returning no codes, when the registry cannot be read', function (Closure $answer, string $message): void {
    Http::fake(['*' => $answer]);

    expect(nppesCodes(...))->toThrow(NppesException::class, $message);
})->with([
    'a timeout' => [fn (): never => throw new ConnectionException('cURL error 28: Operation timed out'), 'could not be reached'],
    'a server error' => [fn () => Http::response('', 503), 'HTTP 503'],
    'a refused request' => [fn () => Http::response(['Errors' => [['description' => 'Refused']]]), 'without a list of results'],
    'a page that is not JSON' => [fn () => Http::response('<html></html>'), 'without a list of results'],
    'a record with no taxonomies' => [fn () => Http::response(['results' => [['number' => '1234567893']]]), 'lists no taxonomies'],
    'a taxonomy with no code' => [fn () => Http::response(['results' => [['taxonomies' => [['primary' => true]]]]]), 'has no code'],
    'a taxonomy with an empty code' => [fn () => Http::response(['results' => [['taxonomies' => [['code' => '']]]]]), 'has no code'],
    'a taxonomy that is not a row' => [fn () => Http::response(['results' => [['taxonomies' => ['207R00000X']]]]), 'has no code'],
]);

it('keeps the cause of a failed connection', function (): void {
    Http::fake(['*' => fn (): never => throw new ConnectionException('timed out')]);

    try {
        nppesCodes();
        $this->fail('The failed connection did not throw.');
    } catch (NppesException $nppesException) {
        expect($nppesException->getPrevious())->toBeInstanceOf(ConnectionException::class);
    }
});

it('does not ask the registry about a value that is not ten digits', function (string $npi): void {
    Http::fake();

    expect(function () use ($npi): void {
        new NppesRegistry()->taxonomyCodes($npi);
    })->toThrow(NppesException::class, 'ten digits');

    Http::assertNothingSent();
})->with(['', '123456789', '12345678931', '123456789X', "1234567893\n"]);
