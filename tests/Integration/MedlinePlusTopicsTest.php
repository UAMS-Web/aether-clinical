<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Statamic\Facades\Antlers;
use UAMSWeb\Aether\Clinical\MedlinePlus\MedlinePlusTopics;
use UAMSWeb\Aether\Clinical\MedlinePlus\SummaryHtml;

/**
 * The MedlinePlus text of a condition or treatment (UAMS-Web/aether-clinical#648). The answer is one
 * the service gave for ICD-10-CM I65.2; no test makes a request.
 *
 * @command  vendor/bin/pest tests/Integration/MedlinePlusTopicsTest.php
 */
function medlineAnswer(): string
{
    return (string) file_get_contents(__DIR__.'/../Fixtures/MedlinePlus/icd-i65-2.json');
}

/** @return list<array{title: string, summary: string, url: string}> */
function medlineTopics(string $type = 'icd', string $code = 'I65.2'): array
{
    return app(MedlinePlusTopics::class)->for($type, $code);
}

beforeEach(function (): void {
    Http::preventStrayRequests();
});

it('makes no request for an entry with no code or no type', function (string $type, string $code): void {
    Http::fake();

    expect(medlineTopics($type, $code))->toBe([]);
    app()->terminate();

    Http::assertNothingSent();
})->with([['none', 'I65.2'], ['', 'I65.2'], ['icd', ''], ['icd', '  ']]);

it('prints nothing until the response is sent, and then the topic', function (): void {
    Http::fake(['connect.medlineplus.gov/*' => Http::response(medlineAnswer())]);

    expect(medlineTopics())->toBe([]);
    Http::assertNothingSent();
    app()->terminate();

    $topics = medlineTopics();
    expect($topics)->toHaveCount(1)
        ->and($topics[0]['title'])->toBe('Carotid Artery Disease')
        ->and($topics[0]['url'])->toStartWith('https://medlineplus.gov/carotidarterydisease.html')
        ->and($topics[0]['summary'])->toStartWith('<p>Your carotid arteries are two large blood vessels')
        ->toContain('<a href="https://medlineplus.gov/atherosclerosis.html?utm_source=mplusconnect">');
    Http::assertSentCount(1);
});

it('keeps the last good answer when the service cannot be reached', function (): void {
    Http::fakeSequence()->push(medlineAnswer())->whenEmpty(Http::response('', 503));
    medlineTopics();
    app()->terminate();

    $this->travel(2)->days();

    expect(medlineTopics())->toHaveCount(1);
    app()->terminate();
    expect(medlineTopics())->toHaveCount(1);
});

it('prints nothing, and does not ask again at once, when there is no good answer', function (): void {
    $asked = 0;
    // A request that never connects is not recorded, so count them here
    Http::fake(function () use (&$asked): never {
        $asked++;
        throw new ConnectionException('unreachable');
    });

    medlineTopics();
    app()->terminate();

    expect(medlineTopics())->toBe([]);
    expect($asked)->toBe(1);
});

it('prints the text and the credit on a page', function (): void {
    Http::fake(['connect.medlineplus.gov/*' => Http::response(medlineAnswer())]);
    medlineTopics();
    app()->terminate();

    $html = (string) Antlers::parse('{{ partial:find_a_doc/medlineplus }}', ['medline_code_type' => 'icd', 'medline_code_id' => 'I65.2'], true);

    expect($html)->toContain('<p>Your carotid arteries')
        ->toContain('Courtesy of <a href="https://medlineplus.gov/">MedlinePlus</a>')
        ->toContain('Syndicated Content Details:')
        ->not->toContain('<h2>');
});

it('rebuilds the returned HTML from what it allows', function (): void {
    $dirty = '<p onclick="x()" style="a">A &lt;b&gt; <a href="javascript:x()" target="_top">link</a></p>'
        .'<script>x()</script><div><img src=x onerror=x()><em>kept</em></div>';

    expect(app(SummaryHtml::class)->clean($dirty))->toBe('<p>A &lt;b&gt; <a>link</a></p><em>kept</em>');
});
