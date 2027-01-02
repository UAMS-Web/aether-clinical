<?php

declare(strict_types=1);

use Illuminate\View\FileViewFinder;
use PHPUnit\Framework\Assert;
use Statamic\Events\EntryBlueprintFound;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\Field;
use Statamic\Fields\FieldsetRepository;
use Statamic\Fields\LabeledValue;
use UAMSWeb\Aether\Clinical\Listeners\AddProviderFieldsToPersonBlueprint;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\CspNonceStandIn;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeUrlStandIn;
use UAMSWeb\Aether\Clinical\Tests\Support\FilledFadSettings;

/**
 * Render coverage for the clinical provider lens body (`people/provider/profile`,
 * UAMS-Web/uams-statamic-archive#571 / UAMS-Web/uams-statamic-archive#1636) - the distinct clinical-lens template the substrate renders for a
 * resolved canonical `people` entry. Rendered as a partial with a synthetic person
 * scope (mirroring ProviderSpotlightTemplateTest) so it needs no layout, no Vite,
 * and no real asset (the portrait block is skipped without a resolvable
 * `portrait:permalink`), keeping it hermetic and CI-safe.
 *
 * @command  vendor/bin/pest tests/Integration/Views/ProviderLensProfileTest.php
 */
beforeEach(function (): void {
    // Render the partials against the host partials they include, stood in by the fixtures: the
    // rendering ones ahead of the marker-only ones, so a section's content reaches the output
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    mustBe(FileViewFinder::class, app('view')->getFinder(), 'the view finder')->prependLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendered');

    // The host's `sanitize_url` modifier and `csp_nonce` tag
    app('statamic.modifiers')->put('sanitize_url', SanitizeUrlStandIn::class);
    app('statamic.tags')->put('csp_nonce', CspNonceStandIn::class);

    // Read the host's fieldsets, which the person blueprint imports, from the stand-ins
    app(FieldsetRepository::class)->setDirectory(dirname(__DIR__, 2).'/Fixtures/HostFieldsets');

    // Make the collection whose blueprint the augmented field tests read
    CollectionFacade::make('people')->save();
});

/**
 * Render the lens body partial with the given Antlers scope.
 *
 * @param  array<string, mixed>  $scope
 */
function renderProviderLensBody(array $scope): string
{
    return (string) Antlers::parse('{{ partial:people/provider/profile }}', $scope, true);
}

it('renders the provider identity, bio, and the lens marker', function (): void {
    $html = renderProviderLensBody([
        'title' => 'Leonard McCoy',
        'display_name_full_with_credentials' => ['text' => 'Leonard McCoy, M.D.'],
        'display_name_short_with_prefix' => ['text' => 'Dr. McCoy'],
        'job_title' => 'Chief Medical Officer',
        'bio' => '<p>Chief medical officer aboard the Enterprise.</p>',
    ]);

    // The clinical lens rendered its distinct template (the substrate marker), the
    // person's identity, the clinical bio, and the short-name-derived bio heading
    // (the block header applies a widont filter, so match up to the last space).
    expect($html)->toContain('data-lens="provider"')
        ->toContain('Leonard McCoy, M.D.')
        ->toContain('Chief medical officer aboard the Enterprise.')
        ->toContain('About Dr.');
});

it('strip_tags-escapes the editor-controlled name (Antlers is raw by default)', function (): void {
    $html = renderProviderLensBody([
        'title' => 'Leonard McCoy',
        'display_name_full_with_credentials' => ['text' => 'Leonard <script>alert(1)</script>McCoy'],
        'display_name_short_with_prefix' => ['text' => 'Dr. McCoy'],
    ]);

    // The name sink is `| strip_tags`, so the injected `<script>` tag cannot reach
    // the output (its inert text content is harmless), and the real name still renders.
    expect($html)->not->toContain('<script>')
        ->toContain('Leonard')
        ->toContain('McCoy');
});

// --- The clinical name (UAMS-Web/uams-statamic#344) ---------------------------------------------------------
//
// The clinical lens shows `display_name_full_with_clinical_credentials`, which keeps
// only regulatory-designation credentials, in place of the full credentials name.

it('shows the regulatory-designation name rather than the full credentials name', function (array $extra): void {
    $html = renderProviderLensBody([
        'title' => 'Leonard McCoy',
        'display_name_full_with_credentials' => ['text' => 'Leonard McCoy, M.D., Ph.D. (Non-Clinical)'],
        'display_name_full_with_clinical_credentials' => ['text' => 'Leonard McCoy, M.D.'],
        'display_name_short_with_prefix' => ['text' => 'Dr. McCoy'],
    ] + $extra);

    expect($html)->toContain('<span class="name">Leonard McCoy, M.D.</span>')
        ->not->toContain('Non-Clinical');
})->with([
    'a provider' => [[]],
    'a resident' => [['trainee_type' => new LabeledValue('resident', 'Medical resident')]],
]);

it('strip_tags-escapes the clinical name', function (): void {
    $html = renderProviderLensBody([
        'title' => 'Leonard McCoy',
        'display_name_full_with_credentials' => ['text' => 'Leonard McCoy, M.D.'],
        'display_name_full_with_clinical_credentials' => ['text' => 'Leonard <script>alert(1)</script>McCoy'],
        'display_name_short_with_prefix' => ['text' => 'Dr. McCoy'],
    ]);

    expect($html)->not->toContain('<script>')
        ->toContain('<span class="name">Leonard alert(1)McCoy</span>');
});

// --- The clinical field selection (UAMS-Web/uams-statamic-archive#571) ------------------------------------
//
// A `true_false` field augments to a `LabeledValue`, never a raw bool, so these
// fixtures inject that shape - a raw-scalar fixture would pass while the
// production template is inert (the UAMS-Web/uams-statamic-archive#1190 trap).

/**
 * The minimum identity scope every clinical-section fixture needs.
 *
 * @return array<string, mixed>
 */
function providerIdentityScope(): array
{
    return [
        'title' => 'Leonard McCoy',
        'display_name_full_with_credentials' => ['text' => 'Leonard McCoy, M.D.'],
        'display_name_short_with_prefix' => ['text' => 'Dr. McCoy'],
    ];
}

/**
 * Augment a real `people` blueprint field around the given value, and return the
 * augmented value the template receives.
 *
 * A missing blueprint or field FAILS the calling test rather than skipping it
 * (UAMS-Web/uams-statamic#624): the field going missing is the regression these tests
 * guard, and a skip would report it as green. The augment check also fails rather than
 * skips, because `Field::augment()` builds a new `Field` from the field alone, with no
 * input from the environment, so a non-`Field` result means Statamic's contract
 * changed and is not a fixture problem.
 */
function augmentedPeopleFieldValue(string $handle, mixed $value): mixed
{
    $blueprintHandle = 'collections/people/person';
    $blueprint = mustBe(StatamicBlueprint::class, Blueprint::in('collections/people')->get('person'), 'the person blueprint');

    // The people blueprint has no provider fields of its own: add them as the listener does when a host finds it
    (new AddProviderFieldsToPersonBlueprint)->handle(new EntryBlueprintFound($blueprint));

    $field = $blueprint->field($handle);

    if (! $field instanceof Field) {
        Assert::fail("The `{$blueprintHandle}` blueprint has no `{$handle}` field.");
    }

    $field->setValue($value);
    $augmented = $field->augment();

    if (! $augmented instanceof Field) {
        Assert::fail("`Field::augment()` on the `{$blueprintHandle}` blueprint's `{$handle}` field returned "
            .get_debug_type($augmented).' rather than a Field.');
    }

    return $augmented->value();
}

/**
 * The appointment context of a provider who takes appointments.
 *
 * @return array<string, mixed>
 */
function takesAppointments(bool $accepting = true, bool $referral = false): array
{
    return ['appointment_context' => ['eligible' => true, 'accepting_patients' => $accepting, 'referral_required' => $referral]];
}

// The overview answers as Find-a-Doc's does (UAMS-Web/aether-clinical#633)
it('answers whether the provider accepts new patients', function (bool $accepting, bool $referral, string $answer): void {
    $html = renderProviderLensBody(providerIdentityScope() + takesAppointments($accepting, $referral));

    expect($html)->toContain('<h2 class="h3">Overview</h2>', '<dt>Accepting New Patients</dt>')
        ->toContain('<dd class="provider-accepting-patients">'.$answer.'</dd>');
})->with([
    'yes' => [true, false, 'Yes'],
    'with a referral' => [true, true, 'Yes (Referral Required)'],
    'no' => [false, false, 'No'],
    'no, whatever the referral answer' => [false, true, 'No'],
]);

it('leaves out the new-patients row, and an overview holding nothing else, for a provider who takes no appointments', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'accepting_patients_query' => new LabeledValue(true, 'Yes'),
        'appointment_context' => ['no_booking' => true, 'eligible' => false, 'accepting_patients' => true, 'note' => ''],
    ]);

    expect($html)->not->toContain('Accepting New Patients')
        ->not->toContain('Overview');
});

it('prints the overview after the primary location and before the list of contents', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + takesAppointments() + [
        'clinical_locations' => [['title' => 'Sickbay', 'url' => '/location/sickbay']],
    ]);

    expect($html)->toMatch('~profile-primary-location.*profile-overview.*<!--jump-links-->~s');
});

it('links the areas of expertise in the overview', function (): void {
    $one = ['title' => 'Emergency <b>Medicine</b>', 'url' => '/expertise/emergency-medicine'];
    $two = ['title' => 'Surgery', 'url' => 'javascript:alert(1)'];

    $single = renderProviderLensBody(providerIdentityScope() + ['expertise' => [$one]]);
    $several = renderProviderLensBody(providerIdentityScope() + ['expertise' => [$one, $two]]);

    expect($single)->toContain('<dt>Area of Expertise</dt>')
        ->toContain('<dd class="provider-area"><a href="/expertise/emergency-medicine" target="_self" data-sectiontitle="Overview" data-categorytitle="View Area of Expertise">Emergency &lt;b&gt;Medicine&lt;/b&gt;</a></dd>')
        ->and($several)->toContain('<dt>Areas of Expertise</dt>')
        ->not->toContain('href="javascript:alert(1)" target="_self"');
});

it('prints no referral line', function (bool $stored): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'referral_required' => new LabeledValue($stored, $stored ? 'Yes' : 'No'),
        'appointment_context' => ['referral_field' => ['value' => false]],
    ]);

    expect($html)->not->toContain('does not require a referral');
})->with([[true], [false]]);

// The clinical profile shows no contact email at all, whatever the person answered about showing it
// on their other profiles (UAMS-Web/uams-statamic#272). Patients reach a provider through a location.
it('shows no contact email, whatever the person answered about it', function (array $answer): void {
    /** @var array<string, mixed> $answer */
    $html = renderProviderLensBody($answer + providerIdentityScope() + [
        'email' => 'mccoy@example.test',
        'uams_email' => 'mccoy@uams.example.test',
        'appointment_context' => ['eligible' => true, 'accepting_patients' => true],
        'bio' => '<p>Chief medical officer aboard the Enterprise.</p>',
    ]);

    expect($html)->toContain('Leonard McCoy, M.D.', 'Accepting New Patients', 'Chief medical officer')
        ->not->toContain('@example.test')
        ->not->toContain('@uams.example.test')
        ->not->toContain('mailto:');
})->with([
    'answered yes' => [['email_public_query' => new LabeledValue(true, 'Yes')]],
    'answered no' => [['email_public_query' => new LabeledValue(false, 'No')]],
    'not answered' => [[]],
]);

it('omits the overview for a person with no facts', function (): void {
    expect(renderProviderLensBody(providerIdentityScope()))->not->toContain('profile-overview')
        ->not->toContain('Accepting New Patients');
});

it('says that a provider gives second opinions, and nothing when not', function (): void {
    $yes = renderProviderLensBody(providerIdentityScope() + ['second_opinions_query' => new LabeledValue(true, 'Yes')]);

    // An eligible provider keeps the overview open, so a row for "No" would show
    $no = renderProviderLensBody(providerIdentityScope() + takesAppointments() + ['second_opinions_query' => new LabeledValue(false, 'No')]);

    expect($yes)->toContain('<dt>Provides Second Opinion</dt>', '<dd class="provider-second-opinions">Yes</dd>')
        ->and($no)->toContain('Accepting New Patients')
        ->not->toContain('Second Opinion');
});

it('prints no specialties or primary care row, as WordPress does not', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + takesAppointments() + [
        'primary_care_query' => new LabeledValue(true, 'Yes'),
        'clinical_specializations' => [['title' => 'Orthopaedic Surgery']],
    ]);

    expect($html)->toContain('Accepting New Patients')
        ->not->toContain('Primary care')
        ->not->toContain('Orthopaedic Surgery');
});

it('lists the patient types, escaping the entry title', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'patient_types' => [
            ['title' => 'Adults'],
            ['title' => '<img src=x onerror=alert(1)>Children'],
        ],
    ]);

    expect($html)->toContain('<dt>Patient Types</dt>')
        ->and($html)->toContain('Adults')
        ->and($html)->toContain('Children')
        ->and($html)->not->toContain('<img');
});

it('prefers the clinical bio over the general bio', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'bio' => '<p>General biography.</p>',
        'bio_clinical' => '<p>Clinical biography.</p>',
    ]);

    expect($html)->toContain('Clinical biography.')
        ->and($html)->not->toContain('General biography.');
});

it('falls back to the general bio when no clinical bio is written', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'bio' => '<p>General biography.</p>',
    ]);

    expect($html)->toContain('General biography.');
});

it('prints the clinical focus inside the About section', function (): void {
    $focus = ['clinical_focus' => '<p>Trauma surgery and xenobiology.</p>'];
    $bio = ['bio_clinical' => '<p>Clinical biography.</p>'];

    $both = renderProviderLensBody(providerIdentityScope() + $focus + $bio);
    $alone = renderProviderLensBody(providerIdentityScope() + $focus);
    $without = renderProviderLensBody(providerIdentityScope() + $bio);

    // Beside a biography, in two columns
    expect($both)->toMatch('#id="provider-bio".*<h3 class="sr-only">Clinical Biography</h3>.*Clinical biography\..*<h3 class="h4">Clinical Focus</h3>.*xenobiology#s')
        ->toContain('content-split-lg')
        // With no section or place in the list of contents of its own
        ->not->toContain('provider-clinical-focus')
        ->not->toContain('data-jump-link="Clinical Focus"')
        ->and(substr_count($both, '<div'))->toBe(substr_count($both, '</div>'));

    // Alone, at full width
    expect($alone)->toContain('provider-bio', 'data-jump-link="About"', '<h3 class="h4">Clinical Focus</h3>')
        ->not->toContain('content-split-lg')
        ->not->toContain('Clinical Biography')
        ->and(substr_count($alone, '<div'))->toBe(substr_count($alone, '</div>'));

    expect($without)->toContain('Clinical Biography')
        ->not->toContain('content-split-lg')
        ->not->toContain('Clinical Focus');
});

it('renders each clinical ontology section as linked, escaped entry titles', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'expertise' => [['title' => 'Emergency Medicine', 'url' => '/health/expertise/emergency-medicine']],
        'conditions' => [['title' => 'Vulcan Neuropressure', 'url' => '/health/conditions/vulcan-neuropressure']],
        'treatments' => [['title' => 'Cordrazine Therapy', 'url' => '/health/treatments/cordrazine-therapy']],
        'clinical_locations' => [['title' => 'Sickbay', 'url' => '/health/locations/sickbay']],
    ]);

    expect($html)
        ->toContain('provider-expertise')
        ->toContain('/health/expertise/emergency-medicine')
        ->toContain('Emergency Medicine')
        ->toContain('id="conditions"')
        ->toContain('Vulcan Neuropressure')
        ->toContain('id="treatments"')
        ->toContain('Cordrazine Therapy')
        // Locations are no longer an ontology list: they render as real location
        // cards (UAMS-Web/uams-statamic-archive#1676), so the section is keyed off its own block class and the
        // `#locations` anchor the appointment CTA targets. The card markup is
        // asserted too - without it, reverting the whole locations change back to
        // a plain list of names keeps this test green.
        ->toContain('profile-locations')
        ->toContain('id="locations"')
        ->toContain('Sickbay')
        // The host's location card is a stand-in here, so its own markup stays in the site's test
        ->toContain('class="location-card"');
});

it('prints a condition or treatment as WordPress does, a link only where its entry has an address', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'url' => '/provider/leonard-mccoy',
        'conditions' => [['title' => 'Vulcan Neuropressure'], ['title' => 'Asthma', 'url' => '/condition/asthma/']],
        'treatments' => [['title' => 'Cordrazine Therapy', 'url' => '/treatment/cordrazine-therapy/'], ['title' => 'Dialysis']],
    ]);

    expect((string) preg_replace(['/\s+/', '/> </'], [' ', '><'], $html))
        ->toContain('<h2 class="module-title" data-jump-link="Conditions"><span class="title">Conditions Diagnosed or Treated by Dr. McCoy</span></h2>')
        ->toContain('<ul class="list"><li><a href="/condition/asthma/" aria-label="Go to Condition page for Asthma" class="btn btn-outline-primary">Asthma</a></li><li>Vulcan Neuropressure</li></ul>')
        ->toContain('<h2 class="module-title" data-jump-link="Treatments &amp; Procedures"><span class="title">Medical Treatments and Procedures Performed or Prescribed by Dr. McCoy</span></h2>')
        ->toContain('<ul class="list"><li><a href="/treatment/cordrazine-therapy/" aria-label="Go to Treatment page for Cordrazine Therapy" class="btn btn-outline-primary">Cordrazine Therapy</a></li><li>Dialysis</li></ul>');
});

it('escapes an editor-controlled ontology title and href', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'conditions' => [[
            'title' => '<img src=x onerror=alert(1)>Neuropressure',
            'url' => 'javascript:alert(1)',
        ]],
    ]);

    expect($html)->not->toContain('<img')
        ->and($html)->not->toContain('href="javascript:alert(1)"')
        ->and($html)->toContain('Neuropressure');
});

it('omits an ontology section the provider has nothing in', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'expertise' => [['title' => 'Emergency Medicine', 'url' => '/health/expertise/emergency-medicine']],
    ]);

    expect($html)->toContain('provider-expertise')
        ->and($html)->not->toContain('id="conditions"')
        ->and($html)->not->toContain('id="treatments"')
        ->and($html)->not->toContain('profile-locations');
});

// --- Remove Medical Ontology (UAMS-Web/uams-statamic-archive#1687) -----------------------------------------

it('hides Areas of Expertise for a provider a removal rule matches', function (): void {
    // The acceptance criterion, at the render: a matching provider loses the section
    // itself, not merely its links. `hide_medical_ontology` is the computed the
    // `MedicalOntologySuppressionResolver` registers; the resolver's own matching is
    // covered in `MedicalOntologySuppressionResolverTest`.
    $html = renderProviderLensBody(providerIdentityScope() + [
        'hide_medical_ontology' => true,
        'expertise' => [['title' => 'Emergency Medicine', 'url' => '/health/expertise/emergency-medicine']],
    ]);

    expect($html)->not->toContain('provider-expertise')
        ->and($html)->not->toContain('provider-area')
        ->and($html)->not->toContain('Emergency Medicine')
        ->and($html)->not->toContain('/health/expertise/emergency-medicine');
});

it('hides or shows all three medical-ontology sections by the removal rules, as WordPress does (UAMS-Web/aether-clinical#653)', function (bool $hidden): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'hide_medical_ontology' => $hidden,
        'bio' => '<p>Biography.</p>',
        'expertise' => [['title' => 'Emergency Medicine', 'url' => '/health/expertise/emergency-medicine']],
        'conditions' => [['title' => 'Vulcan Neuropressure']],
        'treatments' => [['title' => 'Cordrazine Therapy']],
    ]);

    preg_match_all('/<h2\b[^>]* data-jump-link="([^"]*)"/', $html, $sections);

    expect($sections[1])->toBe($hidden ? ['About'] : ['About', 'Conditions', 'Treatments &amp; Procedures', 'Areas of Expertise'])
        ->and(str_contains($html, 'Vulcan Neuropressure'))->toBe(! $hidden)
        ->and(str_contains($html, 'Cordrazine Therapy'))->toBe(! $hidden);
})->with(['a rule matches' => true, 'no rule matches' => false]);

it('renders Areas of Expertise for a provider no removal rule matches', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'hide_medical_ontology' => false,
        'expertise' => [['title' => 'Emergency Medicine', 'url' => '/health/expertise/emergency-medicine']],
    ]);

    expect($html)->toContain('provider-expertise')
        ->and($html)->toContain('Emergency Medicine');
});

it('renders Areas of Expertise when the suppression flag is absent entirely', function (): void {
    // The gate must fail OPEN. The flag is a computed on `people`, and this partial is
    // reachable from scopes that carry no such
    // key - a preview, a test scope, a future lens. An absent key hiding real clinical
    // content would be a silent content outage rather than a visible error.
    $html = renderProviderLensBody(providerIdentityScope() + [
        'expertise' => [['title' => 'Emergency Medicine', 'url' => '/health/expertise/emergency-medicine']],
    ]);

    expect($html)->toContain('provider-expertise')
        ->and($html)->toContain('Emergency Medicine');
});

// THE shape that matters for the ontology sections. A plain-array fixture omits the key
// entirely when a provider has no conditions - but a real augmented entry NEVER omits it:
// `AugmentedEntry::keys()` merges every blueprint handle, so an empty relation arrives as
// a `Value` wrapping an empty query builder, which is a truthy OBJECT. Gating on the bare
// field therefore rendered a section whose loop fell through to the parent scope and
// linked the provider to themselves. This asserts the production shape.
it('omits an ontology section whose augmented relation resolves to nothing', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'conditions' => augmentedPeopleFieldValue('conditions', []),
    ]);

    expect($html)->not->toContain('id="conditions"')
        ->and($html)->not->toContain('<ul class="list">')
        // The self-link is the exact symptom: the loop emitting once against the parent.
        ->and($html)->not->toContain('Leonard McCoy, M.D.</a>');
});

// The credentials section renders through the host's `certifications_by_kind` modifier, so its test stays in the site.

// The block header emits `{{ heading | widont }}` with no escaping, so the name has to be
// escaped at the call site or an editor/importer payload renders live on a public page.
// `widont` only swallows the last space, so a space-free payload would survive whole.
it('escapes the provider name in the bio block heading', function (): void {
    $html = renderProviderLensBody([
        'title' => 'Leonard McCoy',
        'display_name_full_with_credentials' => ['text' => 'Leonard McCoy, M.D.'],
        'display_name_short_with_prefix' => ['text' => 'Dr. McCoy<svg/onload=alert(1)></svg>'],
        'bio' => '<p>Chief medical officer aboard the Enterprise.</p>',
    ]);

    expect($html)->not->toContain('<svg/onload')
        ->and($html)->not->toContain('</svg>')
        ->and($html)->toContain('McCoy');
});

// The clinical lens is the canonical clinical profile, so it must not link the patient
// back to the legacy WordPress provider page it replaces.
it('does not surface the legacy clinical profile link on the canonical clinical lens', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'clinical_profile_url' => 'https://uamshealth.com/provider/leonard-mccoy',
    ]);

    expect($html)->not->toContain('UAMS Health Provider Profile')
        ->and($html)->not->toContain('https://uamshealth.com/provider/leonard-mccoy');
});

// --- Related clinical resources (UAMS-Web/uams-statamic-archive#1684) -------------------------------------

it('heads the locations section with the provider name, as WordPress does', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'clinical_locations' => [['title' => 'Sickbay', 'url' => '/health/locations/sickbay']],
    ]);

    // `block_header` pipes the heading through `widont`, so the last space becomes a
    // non-breaking one and the full string never appears verbatim.
    expect($html)->toContain('Locations Where Dr. McCoy')
        ->and($html)->toContain('Practices');
});

it('renders the provider related clinical resources as cards, in the entered order', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'clinical_resources' => [
            ['title' => 'Knee Replacement Recovery', 'url' => '/health/resources/knee', 'blueprint' => 'article'],
            ['title' => 'Shoulder Arthroscopy', 'url' => '/health/resources/shoulder', 'blueprint' => 'video'],
        ],
    ]);

    expect($html)->toContain('provider-resources')
        // The provider's name in the heading, not just the fixed copy - asserting
        // "Resources Related to" alone stays green with the interpolation deleted.
        ->and($html)->toContain('Resources Related to Dr.')
        ->and($html)->toContain('Knee Replacement Recovery')
        ->and($html)->toContain('Shoulder Arthroscopy')
        // The shared card (a stand-in for the host's, whose markup stays in the site's test)
        ->and($html)->toContain('class="resource-card"')
        ->and((int) strpos($html, 'Knee Replacement Recovery'))->toBeLessThan((int) strpos($html, 'Shoulder Arthroscopy'));
});

it('renders no resources section for a provider with none', function (): void {
    expect(renderProviderLensBody(providerIdentityScope()))->not->toContain('provider-resources');
});

// The augmented shape, as with the ontology sections: an `entries` relation is a
// truthy query-builder object whose blueprint key is NEVER absent, so a bare gate
// would render an empty section whose loop falls through to the parent scope.
it('omits the resources section whose augmented relation resolves to nothing', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'clinical_resources' => augmentedPeopleFieldValue('clinical_resources', []),
    ]);

    expect($html)->not->toContain('provider-resources')
        ->and($html)->not->toContain('schema.org/CreativeWork');
});

// The heading interpolates the short-name computed, which `block_header` renders
// through `widont` - so escape at the call site, as the About heading does.
it('escapes the provider name in the resources heading', function (): void {
    $html = renderProviderLensBody([
        'title' => 'Leonard McCoy',
        'display_name_full_with_credentials' => ['text' => 'Leonard McCoy, M.D.'],
        'display_name_short_with_prefix' => ['text' => 'Dr. McCoy<svg/onload=alert(1)></svg>'],
        'clinical_resources' => [
            ['title' => 'Knee Replacement Recovery', 'url' => '/health/resources/knee', 'blueprint' => 'article'],
        ],
    ]);

    expect($html)->toContain('provider-resources')
        ->and($html)->not->toContain('<svg/onload')
        ->and($html)->not->toContain('</svg>');
});

it('prints the headings, notes and jump links of the WordPress page, whatever the settings hold', function (): void {
    $entry = [['title' => 'One', 'url' => '/one', 'blueprint' => 'article']];
    $html = renderProviderLensBody(providerIdentityScope() + [
        'uams_fad_settings' => FilledFadSettings::all(),
        'provider_resources_url' => '/resources?provider=mccoy',
        'clinical_resources' => $entry,
        'conditions' => $entry,
        'treatments' => $entry,
        'expertise' => $entry,
        'clinical_locations' => $entry,
    ]);
    // `widont` puts a non-breaking space before the last word
    $text = html_entity_decode(str_replace('&nbsp;', ' ', $html), ENT_QUOTES);

    expect($text)->toContain('>Resources Related to Dr. McCoy<')
        ->toContain('>Conditions Diagnosed or Treated by Dr. McCoy<')
        ->toContain('>Medical Treatments and Procedures Performed or Prescribed by Dr. McCoy<')
        ->toContain(">Dr. McCoy's Areas of Expertise<")
        ->toContain('>Locations Where Dr. McCoy Practices<')
        ->toContain('<p class="note">UAMS Health providers care for a broad range of conditions, some of which may not be listed below.</p>')
        ->toContain('<p class="note">UAMS Health providers perform and prescribe a broad range of treatments and procedures, some of which may not be listed below.</p>')
        ->not->toContain('Setting');
});

it('shows four resources, and the link to the full list only when there are more', function (int $count, int $shown, bool $link): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'provider_resources_url' => '/resources?provider=mccoy',
        'clinical_resources' => array_map(
            static fn (int $i): array => ['title' => "Resource {$i}", 'url' => "/r/{$i}", 'blueprint' => 'article'],
            range(1, $count)
        ),
    ]);

    expect(substr_count($html, 'class="resource-card"'))->toBe($shown)
        ->and(str_contains($html, 'href="/resources?provider=mccoy" aria-label="View the full list of clinical resources related to Dr. McCoy">View the Full List</a>'))->toBe($link)
        ->and(str_contains($html, '<p class="lead">Want to find more resources related to Dr. McCoy?</p>'))->toBe($link);
})->with(['four' => [4, 4, false], 'five' => [5, 4, true]]);

// WordPress ends the section with a "more" CTA carrying the provider as an archive
// filter parameter. Our archive accepts only `?type=`, so the CTA is deliberately
// absent until UAMS-Web/uams-statamic-archive#1692 builds the filter - this pins it against a CTA that would land
// the reader on an unfiltered archive of every resource on the site.
it('links no unfiltered resources archive from the section', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'clinical_resources' => [
            ['title' => 'Knee Replacement Recovery', 'url' => '/health/resources/knee', 'blueprint' => 'article'],
        ],
    ]);

    expect($html)->toContain('provider-resources')
        ->and($html)->not->toContain('href="/health/resources"')
        ->and($html)->not->toContain('View all resources');
});

// --- The clinical video (UAMS-Web/uams-statamic-archive#1682) ---------------------------------------------

it('renders the clinical video inside the About block', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'bio_clinical' => '<p>Clinical biography.</p>',
        'clinical_video_url' => 'https://www.youtube.com/watch?v=enterprise',
    ]);

    expect($html)->toContain('provider-bio')
        ->and($html)->toContain('lite-video')
        ->and($html)->toContain('data-video-url="https://www.youtube.com/watch?v=enterprise"');
});

// Intended behavior, confirmed by the team, NOT an oversight: a video without a bio
// opens no About section and so shows no video. The WordPress source reads the other
// way (`$physician_clinical_bio || !empty($video)` gates the section, and the two
// renders are independent sibling `if` blocks), which is exactly why this is pinned -
// so the gate is not "corrected" to match a reading of the source.
it('renders no About block, and no video, for a provider with a video but no bio', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'clinical_video_url' => 'https://www.youtube.com/watch?v=enterprise',
    ]);

    expect($html)->not->toContain('provider-bio')
        ->and($html)->not->toContain('lite-video')
        ->and($html)->not->toContain('enterprise');
});

it('renders the About block without a video when a provider has only a bio', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'bio_clinical' => '<p>Clinical biography.</p>',
    ]);

    expect($html)->toContain('provider-bio')
        ->and($html)->not->toContain('lite-video');
});

it('renders no About block for a provider with neither a bio nor a video', function (): void {
    expect(renderProviderLensBody(providerIdentityScope()))->not->toContain('provider-bio');
});

// `sets/video` accepts `video_link_text` and renders NOTHING from it today - the
// two renders below are byte-identical, and this test says so rather than implying
// coverage it does not have. The lens passes the parameter anyway, byte-identically
// to `people/show`, so the two call sites cannot drift if the partial ever starts
// consuming it; that parity is what the assertion pins.
it('passes the clinical video link text through without changing the embed today', function (): void {
    $base = providerIdentityScope() + [
        'bio_clinical' => '<p>Clinical biography.</p>',
        'clinical_video_url' => 'https://www.youtube.com/watch?v=enterprise',
    ];

    $withLinkText = renderProviderLensBody($base + ['clinical_video_link_text' => 'Watch Dr. McCoy']);
    $withoutLinkText = renderProviderLensBody($base);

    expect($withLinkText)->toContain('lite-video')
        ->and($withoutLinkText)->toContain('lite-video')
        // Identical output is the CURRENT contract of `sets/video`. If this ever
        // fails, the partial has started rendering the link text and both this
        // lens and `people/show` need a real assertion on what it renders.
        ->and($withLinkText)->toBe($withoutLinkText);

    // And the lens really does hand it over - the parity with `people/show` that
    // makes the two profiles impossible to drift apart.
    expect(file_get_contents(dirname(__DIR__, 3).'/resources/views/people/provider/_profile.antlers.html'))
        ->toContain(':video_link_text="clinical_video_link_text"');
});

// --- Languages (UAMS-Web/uams-statamic-archive#1681) ------------------------------------------------------
//
// `language` is a multiple `select`, so it augments to `{value,label}` rows - a bare
// `{{ language }}` emits `Array`. These fixtures carry that shape, not bare codes.

it('lists a multilingual provider languages, pluralized', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'language' => [
            ['value' => 'en', 'label' => 'English'],
            ['value' => 'es', 'label' => 'Spanish'],
        ],
    ]);

    expect($html)->toContain('<dt>Languages</dt>')
        ->and($html)->toContain('<dd class="provider-language">English</dd>')
        ->and($html)->toContain('<dd class="provider-language">Spanish</dd>')
        ->and($html)->not->toContain('Array')
        ->and($html)->not->toContain('sr-only provider-language');
});

// The augmented BCP-47 language rows need the host's language select, so that test stays in the site.

it('shows a single non-English language as a visible row', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'language' => [['value' => 'es', 'label' => 'Spanish']],
    ]);

    expect($html)->toContain('<dt>Language</dt>')
        ->and($html)->toContain('Spanish')
        ->and($html)->not->toContain('sr-only provider-language');
});

it('hides an English-only language row visually but keeps it in the accessibility tree', function (): void {
    // An eligible provider keeps the overview open: `language` alone must not (below)
    $html = renderProviderLensBody(providerIdentityScope() + takesAppointments() + [
        'language' => [['value' => 'en', 'label' => 'English']],
    ]);

    expect($html)->toContain('<dt class="sr-only">Language</dt>')
        ->and($html)->toContain('sr-only provider-language')
        ->and($html)->toContain('English');
});

it('prints no overview for an English-only provider with no other fact', function (): void {
    // `language` defaults to `['en']` on the blueprint, so the bare count would print a
    // heading over a visually empty list
    $html = renderProviderLensBody(providerIdentityScope() + [
        'language' => [['value' => 'en', 'label' => 'English']],
    ]);

    expect($html)->not->toContain('profile-overview');
});

it('prints the overview for a provider whose only fact is a non-English language', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'language' => [['value' => 'es', 'label' => 'Spanish']],
    ]);

    expect($html)->toContain('profile-overview')
        ->and($html)->toContain('Spanish');
});

it('leaves no language row for a provider with none set', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + takesAppointments());

    expect($html)->toContain('profile-overview')
        ->and($html)->not->toContain('provider-language')
        ->and($html)->not->toContain('>Language<');
});

// --- The clinical subtitle (UAMS-Web/uams-statamic-archive#1680) ------------------------------------------
//
// The `<h1>` subtitle is the patient-facing clinical title, not the person's Workday
// `job_title`. The Find-a-Doc provider card already renders `clinical_title`, so a
// card and the profile it links to would otherwise describe the same provider two
// different ways.

// Both title sinks end in `| widont`, which swallows the LAST space into a
// non-breaking one - so a two-word title never appears verbatim in the output and
// these assertions deliberately match up to that space. The fixtures also keep the
// job title and the clinical title lexically disjoint, so neither `toContain` can
// pass on a substring of the other and quietly assert nothing.

it('renders the clinical title, not the job title, as the lens subtitle', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'job_title' => 'Chief Medical Officer',
        'clinical_title' => 'Orthopaedic Surgery',
    ]);

    expect($html)->toContain('Orthopaedic')
        ->and($html)->not->toContain('Chief Medical');
});

it('renders no subtitle, not the job title, when a provider has no resolvable specialization', function (): void {
    // WordPress parity (UAMS-Web/uams-statamic-archive#2600, superseding UAMS-Web/uams-statamic-archive#1680's fallback): `single-physicians.php`
    // printed an empty subtitle here, never the employment title.
    // `ClinicalTitleResolver` returns '' rather than null for an unresolvable
    // specialization, so this fixture pins the shape the computed actually produces.
    $html = renderProviderLensBody(providerIdentityScope() + [
        'job_title' => 'Chief Medical Officer',
        'clinical_title' => '',
    ]);

    expect($html)->toContain('data-lens="provider"')
        ->and($html)->not->toContain('Chief Medical')
        ->and($html)->not->toContain('class="subtitle');
});

it('renders no subtitle at all when a provider has neither title', function (): void {
    // The scope has no `clinical_title`. Before the runtime state was reset between tests, that key resolved to "Title 3", the
    // last row of an earlier table test's render (UAMS-Web/aether-clinical#256, #258).
    $html = renderProviderLensBody(providerIdentityScope());

    // The leaked element is compared as a value because Pest prints a failing `not->toContain` as the whole body and drops a
    // message: a failure shows the text of any subtitle that renders
    $at = strpos($html, 'class="subtitle');
    $leaked = $at === false ? '' : substr($html, $at, 240);

    expect($leaked)->toBe('');
});

it('substitutes the resident title for the specialization, as WordPress does', function (): void {
    // Parity with `class.fad-custom-post.php`, which short-circuits to the literal
    // "Resident Physician" when `physician_resident` is set and never consults the
    // specialization. `trainee_type` is a `select`, so it augments to a
    // LabeledValue - a raw-string fixture would pass against an inert template.
    $html = renderProviderLensBody(providerIdentityScope() + [
        'trainee_type' => new LabeledValue('resident', 'Medical resident'),
        'job_title' => 'Chief Medical Officer',
        'clinical_title' => 'Orthopaedic Surgery',
    ]);

    expect($html)->toContain('Resident')
        ->and($html)->not->toContain('Orthopaedic')
        ->and($html)->not->toContain('Chief Medical');
});

it('leaves the clinical title in place for a non-resident answering the question', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'trainee_type' => new LabeledValue('none', 'Not a trainee'),
        'clinical_title' => 'Orthopaedic Surgery',
    ]);

    expect($html)->toContain('Orthopaedic')
        ->and($html)->not->toContain('Resident Physician');
});

it('strip_tags-escapes the clinical subtitle', function (): void {
    $html = renderProviderLensBody(providerIdentityScope() + [
        'clinical_title' => 'Orthopaedic <script>alert(1)</script>Surgery',
    ]);

    expect($html)->not->toContain('<script>')
        ->and($html)->toContain('Orthopaedic');
});

it('leaves a sibling lens rendering its job title, unchanged', function (): void {
    // The subtitle override is passed IN by the clinical lens; the shared header's
    // default must stay `job_title`, which is the correct register for the academic,
    // institutional, researcher, and general lenses (UAMS-Web/uams-statamic-archive#1667). A `clinical_title` in
    // scope must not leak into them.
    $html = (string) Antlers::parse('{{ partial:people/academic/profile }}', providerIdentityScope() + [
        'job_title' => 'Chief Medical Officer',
        'clinical_title' => 'Orthopaedic Surgery',
    ], true);

    expect($html)->toContain('data-lens="academic"')
        ->and($html)->toContain('Chief Medical')
        ->and($html)->not->toContain('Orthopaedic');
});

it('keeps the job title fallback on the academic lens when the clinical title is empty', function (): void {
    // Turning the fallback off is the provider lens's choice alone (UAMS-Web/uams-statamic-archive#2600); a sibling
    // lens with an empty `clinical_title` in scope still renders its `job_title`.
    $html = (string) Antlers::parse('{{ partial:people/academic/profile }}', providerIdentityScope() + [
        'job_title' => 'Chief Medical Officer',
        'clinical_title' => '',
    ], true);

    expect($html)->toContain('data-lens="academic"')
        ->and($html)->toContain('Chief Medical');
});

it('omits the scholarly sections that belong to the academic lens', function (): void {
    // The point of a lens is a DIFFERENT presentation per audience: education,
    // training, and faculty appointments are the academic lens's field selection,
    // and must not leak into the patient-facing clinical one (UAMS-Web/uams-statamic-archive#1667).
    $html = renderProviderLensBody(providerIdentityScope() + [
        'education' => [['title' => 'Starfleet Medical Academy']],
        'training' => [['title' => 'Residency, Starfleet Medical']],
        'research_interests' => [['title' => 'Xenobiology']],
    ]);

    expect($html)->not->toContain('Starfleet Medical Academy')
        ->and($html)->not->toContain('Residency, Starfleet Medical')
        ->and($html)->not->toContain('Research Interests');
});

it('names "View All Locations" by the words it shows', function (): void {
    // The button row of the primary location block, rendered alone
    $source = (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/people/provider/_primary_location.antlers.html');
    $start = (int) strpos($source, '<div class="btn-container">');
    $fragment = substr($source, $start, (int) strpos($source, '</div>', $start) - $start);

    $html = (string) Antlers::parse($fragment, ['appointment_context' => ['location_count' => 2]], true);

    expect($html)->toContain('href="#locations"')
        ->toContain('>View All Locations</a>')
        ->not->toContain('aria-label');
});

it('names "contacting the clinic directly" by the words it shows', function (bool $isAnchor, string $url): void {
    $html = (string) Antlers::parse('{{ partial:people/provider/appointment_fragments variant="direct" }}', [
        'appointment_context' => ['direct_url' => $url, 'direct_is_anchor' => $isAnchor],
    ], true);

    expect($html)->toContain('href="'.$url.'"')
        ->toContain('>contacting the clinic&nbsp;directly</a>')
        ->not->toContain('aria-label');
})->with([
    'the list on the page' => [true, '#locations'],
    'a clinic page' => [false, '/location/example-clinic'],
]);
