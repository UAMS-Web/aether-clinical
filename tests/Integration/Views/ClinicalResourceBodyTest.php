<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\JumpLinksStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;

/**
 * The body of a clinical resource page is in Find-a-Doc's markup: transcripts are open under a
 * heading and files are listed as attachments (UAMS-Web/aether-clinical#542).
 *
 * @command  vendor/bin/pest tests/Integration/Views/ClinicalResourceBodyTest.php
 */
beforeEach(function (): void {
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsCaptions');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('statamic.tags')->put('jump_links', JumpLinksStandIn::class);
});

/**
 * A rendered clinical resource page, with its line breaks and indents removed.
 *
 * @param  array<string, mixed>  $values  The resource's values.
 */
function resourceBody(array $values): string
{
    $html = (string) Antlers::parse('{{ partial:clinical_resources/show }}', ['title' => 'Knee Care', ...$values], true);

    return (string) preg_replace('/\s*\n\s*/', '', $html);
}

it('prints an infographic, its description before it and its transcript open after it', function (): void {
    $html = resourceBody([
        'blueprint' => 'infographic',
        'infographic_description' => '<p>About the picture.</p>',
        'infographic' => ['url' => '/images/knee.svg', 'extension' => 'svg', 'alt' => 'A knee'],
        'infographic_transcript' => '<p>Words in the picture.</p>',
    ]);

    expect($html)->toMatch('~<h2 class="sr-only">Description</h2><p>About the picture\.</p><h2 class="sr-only">Infographic</h2><div class="alignwide"><img src="/images/knee\.svg"[^>]*></div><h2>Transcript</h2><p>Words in the picture\.</p>~')
        ->and($html)->toContain('<article class="single-clinical-resource">')
        ->and($html)->not->toContain('<details');
});

it('prints no headings for the parts an infographic does not have', function (): void {
    $html = resourceBody(['blueprint' => 'infographic', 'infographic' => ['url' => '/images/knee.svg', 'extension' => 'svg', 'alt' => 'A knee']]);

    expect($html)->toContain('<img src="/images/knee.svg"')
        ->and($html)->not->toContain('Description')
        ->and($html)->not->toContain('Transcript');
});

it('lists the files of a document resource as attachments, after its description', function (): void {
    $html = resourceBody([
        'blueprint' => 'document',
        'documents_description' => '<p>About the files.</p>',
        'documents' => [
            ['title' => 'Exercise "plan"', 'file' => ['url' => '/files/plan.pdf', 'extension' => 'pdf', 'basename' => 'plan.pdf']],
            ['title' => null, 'file' => ['url' => '/files/notes.docx', 'extension' => 'docx', 'basename' => 'notes.docx']],
        ],
    ]);

    expect($html)->toContain('<p>About the files.</p><hr /><h2>Attachments</h2><ul class="attachments"><li><a class="attachment-link" href="/files/plan.pdf" title="Exercise &quot;plan&quot;" target="_blank" rel="noopener"><span class="far fa-file-pdf fa-fw" aria-hidden="true"></span> <span class="attachment-label">Exercise &quot;plan&quot;</span><span class="sr-only"> (PDF)</span></a></li>')
        ->and($html)->toContain('<span class="far fa-file-word fa-fw" aria-hidden="true"></span> <span class="attachment-label">notes.docx</span>');
});

it('prints neither the rule nor the heading for a document resource without files', function (): void {
    $html = resourceBody(['blueprint' => 'document', 'documents_description' => '<p>About the files.</p>', 'documents' => []]);

    expect($html)->toContain('<p>About the files.</p>')
        ->and($html)->not->toContain('<hr')
        ->and($html)->not->toContain('Attachments');
});

it('prints the transcript of a single segment open under the WordPress heading', function (array $segment, string $blueprint): void {
    $html = resourceBody(['blueprint' => $blueprint, 'segments' => [$segment]]);

    expect($html)->toContain('<h2>Transcript</h2><p>Spoken words.</p>')
        ->and($html)->toContain('<h2 class="entry-segment-container-title">Segments</h2>')
        ->and($html)->not->toContain('<details');
})->with([
    'video' => [['type' => 'video', 'url' => 'https://youtu.be/a', 'title' => 'Stretches', 'transcript' => '<p>Spoken words.</p>'], 'video'],
    'audio' => [['type' => 'local_file', 'title' => null, 'file' => ['title' => 'Episode', 'transcript' => '<p>Spoken words.</p>']], 'audio'],
]);

it('names the segment in each transcript heading when there are several', function (): void {
    $html = resourceBody(['blueprint' => 'video', 'segments' => [
        ['type' => 'video', 'url' => 'https://youtu.be/a', 'title' => 'Stretches', 'transcript' => '<p>First words.</p>'],
        ['type' => 'video', 'url' => 'https://youtu.be/b', 'title' => 'Braces', 'transcript' => null],
        ['type' => 'video', 'url' => 'https://youtu.be/c', 'title' => null, 'transcript' => '<p>Third words.</p>'],
    ]]);

    expect($html)->toContain('<h4>Transcript<span class="sr-only"> of Stretches</span></h4><p>First words.</p>')
        ->and($html)->toContain('<h4>Transcript<span class="sr-only"> of Knee Care</span></h4><p>Third words.</p>')
        ->and(substr_count($html, 'Transcript'))->toBe(2);
});

it('prints neither the excerpt under the title nor the source of a syndicated resource', function (): void {
    $values = ['excerpt' => 'About knees.', 'excerpt_display_query' => true];
    $header = (string) Antlers::parse('{{ partial:layout/article }}{{ /partial:layout/article }}', $values, true);
    $html = resourceBody([
        'blueprint' => 'article',
        'article' => '<p>The body.</p>',
        'syndication_query' => true,
        'syndication_source' => 'nci',
        'syndication_url' => 'https://source.example.org/knees',
        'nci_embed' => '<div id="embed">The embed.</div>',
        ...$values,
    ]);

    // The site's header would print it
    expect($header)->toContain('<p class="entry-summary">About knees.</p>')
        ->and($html)->toContain('<div id="embed">The embed.</div>')
        ->not->toContain('About knees.')
        ->not->toContain('Source:')
        ->not->toContain('source.example.org');
});
