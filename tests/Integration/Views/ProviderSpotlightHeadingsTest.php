<?php

declare(strict_types=1);

// cspell:ignore itemtitle (the `data-itemtitle` attribute, named by Find-a-Doc)

use Illuminate\Http\UploadedFile;
use Statamic\Assets\Asset;
use Statamic\Assets\AssetContainer as AssetContainerInstance;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Site;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\People\Tags\PeopleLensUrl;

/**
 * The body of a provider spotlight, as Find-a-Doc prints it (UAMS-Web/aether-clinical#390,
 * UAMS-Web/aether-clinical#531).
 *
 * @command  vendor/bin/pest tests/Integration/Views/ProviderSpotlightHeadingsTest.php
 */
beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('spotlight-body');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
});

/**
 * The body, with the space between its tags closed up.
 *
 * @param  array<string, mixed>  $context
 */
function spotlightBody(array $context): string
{
    $html = (string) Antlers::parse('{{ partial:clinical_resources/provider_spotlight }}', $context + [
        'spotlight_auto_introduction' => 'Get to know Dr. Jane Smith.',
        'spotlight_provider_name' => 'Dr. Jane Smith',
        'spotlight_provider_name_possessive' => "Dr. Smith's",
        'spotlight_qa' => [['spotlight_qa_question' => 'Why <medicine>?', 'spotlight_qa_answer' => '<p>To help.</p>']],
        'featured_provider' => ['url' => '/provider/jane'],
    ], true);

    return trim((string) preg_replace(['/\s+/', '/> </'], [' ', '><'], $html));
}

/**
 * A saved upright portrait.
 */
function spotlightPortrait(int $width): Asset
{
    config()->set('filesystems.disks.spotlight', ['driver' => 'local', 'root' => sys_get_temp_dir().'/aether-clinical-spotlight-'.getmypid(), 'url' => '/images']);
    $container = mustBe(AssetContainerInstance::class, AssetContainer::make('portraits'), 'the asset container');
    $container->disk('spotlight');
    $container->save();

    $asset = mustBe(Asset::class, $container->makeAsset("portrait-{$width}.jpg"), 'an asset');
    $asset->upload(UploadedFile::fake()->image("portrait-{$width}.jpg", $width, (int) ($width * 4 / 3)));
    $asset->save();

    return $asset;
}

it('prints the introduction and the questions under headings for screen readers only', function (): void {
    expect(spotlightBody([]))
        ->toStartWith('<h2 class="sr-only">Description</h2><p>Get to know Dr. Jane Smith.</p><h2 class="sr-only">Questions and Answers</h2><div class="rule-top-lg d-flow-root"><h3>Why &lt;medicine&gt;?</h3><div class="answer"><p>To help.</p></div></div><section ')
        ->not->toContain('Provider Spotlight');
});

it('leaves out the question block, and the introduction, where there is none', function (): void {
    expect(spotlightBody(['spotlight_qa' => null, 'spotlight_auto_introduction' => null]))
        ->toStartWith('<section class="uams-module cta-bar');
});

it('floats the portrait beside the questions at the width of the theme', function (int $stored, int $shown): void {
    $html = spotlightBody(['featured_provider' => ['url' => '/provider/jane', 'portrait' => spotlightPortrait($stored)]]);

    expect($html)->toContain('<div class="rule-top-lg d-flow-root"><figure class="alignright"><img width="'.$shown.'" ')
        ->toMatch('/srcset="\S+[?&](?:amp;)?w=299\S* 1x, \S+[?&](?:amp;)?w=598\S* 2x"/')
        ->toContain('alt="Dr. Jane Smith" itemprop="https://schema.org/image"></figure><h3>');
})->with([
    'large' => [900, 299],
    'small' => [200, 200],
]);

it('words the appointment band for the provider', function (array $context, string $heading, string $text): void {
    /** @var array<string, mixed> $context */
    $html = spotlightBody($context);

    expect($html)->toContain('<section class="uams-module cta-bar cta-bar-1 bg-auto extra-padding cta-bar-lg" id="appointment-info" aria-labelledby="spotlight-cta-title">')
        ->toContain('<h2 id="spotlight-cta-title">'.$heading.'</h2><p>'.$text.'</p>');
})->with([
    'bookable, with a phone and by referral' => [
        ['spotlight_bookable' => true, 'spotlight_referral_required' => true, 'spotlight_phone' => '501-555-0100', 'spotlight_appointment_phone_href' => '+15015550100', 'spotlight_appointment_phone_display' => '501-555-0100'],
        'Make an Appointment',
        'Appointments for new patients are by referral only. Ready to schedule an appointment with <a href="/provider/jane" data-itemtitle="Learn more about Dr. Jane Smith">Dr. Jane Smith</a>? Call&nbsp;<a href="tel:+15015550100" class="no-break" data-itemtitle="Call to schedule with Dr. Jane Smith">501-555-0100</a> to request an appointment, or <a href="/provider/jane" data-itemtitle="Learn more about Dr. Jane Smith">visit Dr. Smith&#039;s provider profile</a> to learn more.',
    ],
    'bookable, without a phone' => [
        ['spotlight_bookable' => true],
        'Make an Appointment',
        'To schedule an appointment with <a href="/provider/jane" data-itemtitle="Learn more about Dr. Jane Smith">Dr. Jane Smith</a>, <a href="/provider/jane" data-itemtitle="Learn more about Dr. Jane Smith">visit Dr. Smith&#039;s provider profile</a>.',
    ],
    'not bookable' => [
        ['spotlight_bookable' => false, 'spotlight_phone' => '501-555-0100'],
        'Learn More',
        'Learn more about Dr. Jane Smith, including background, specialties and locations, on <a href="/provider/jane" data-itemtitle="Learn more about Dr. Jane Smith">Dr. Smith&#039;s provider profile</a>.',
    ],
]);

it("links to the provider's clinical profile, not to the page of the person", function (): void {
    Site::setSites([
        'default' => ['name' => 'Default', 'locale' => 'en_US', 'url' => '/'],
        'health' => ['name' => 'Health', 'locale' => 'en_US', 'url' => '/health/'],
    ]);
    Site::setCurrent('health');
    // A host registers the people add-on's tags by discovery
    PeopleLensUrl::register();

    $html = spotlightBody(['featured_provider' => ['slug' => 'jane', 'url' => '/people/jane']]);

    expect($html)->toMatch('/<a href="[^"]*\/health\/provider\/jane" data-itemtitle="Learn more about Dr. Jane Smith">/')
        ->not->toContain('/people/jane');
});

it('prints no appointment band without a featured provider', function (): void {
    expect(spotlightBody(['featured_provider' => null]))->not->toContain('appointment-info');
});
