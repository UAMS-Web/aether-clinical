<?php

declare(strict_types=1);

use Illuminate\Cache\Events\CacheHit;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Statamic\Assets\AssetContainer as AssetContainerInstance;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\Fields\FieldsetRepository;
use Statamic\Query\Builder;
use Statamic\Support\Arr;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Clinical\Scopes\ClinicalProvidersArchiveFilter;
use UAMSWeb\Aether\Clinical\Support\Providers\ProviderList;
use UAMSWeb\Aether\Clinical\Support\Providers\ProviderListFilter;
use UAMSWeb\Aether\Clinical\Tags\ClinicalProviderFacets;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns\SanitizeStandIn;
use UAMSWeb\Aether\People\Fieldtypes\PersonName;

/**
 * The provider list: its filters, their numbers, and the rows it prints
 * (UAMS-Web/aether-clinical#458).
 *
 * @command  vendor/bin/pest tests/Integration/Views/ClinicalProvidersListTest.php
 */
covers(ClinicalProviderFacets::class, ProviderList::class, ProviderListFilter::class, ClinicalProvidersArchiveFilter::class);

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('clinical-providers-list');
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app(FieldsetRepository::class)->setDirectory(dirname(__DIR__, 2).'/Fixtures/HostFieldsets');
    app('statamic.modifiers')->put('sanitize', SanitizeStandIn::class);
    app('statamic.tags')->put('provider_language_facet_options', ProviderLanguagesStandIn::class);
    PersonName::register();
    // The containers the person blueprint's image fields name
    foreach (['images', 'portraits'] as $handle) {
        config()->set('filesystems.disks.provider-list-'.$handle, ['driver' => 'local', 'root' => sys_get_temp_dir().'/aether-clinical-provider-list-'.getmypid().'/'.$handle, 'url' => '/'.$handle]);
        $container = mustBe(AssetContainerInstance::class, AssetContainer::make($handle), 'the asset container');
        $container->disk('provider-list-'.$handle);
        $container->save();
    }

    foreach (['clinical_locations', 'clinical_expertise', 'clinical_conditions', 'clinical_services', 'patient_types', 'people'] as $handle) {
        $collection = CollectionFacade::make($handle);
        $collection->title($handle);
        $collection->routes('/'.$handle.'/{slug}');
        $collection->save();
    }

    foreach (['regions', 'location_types'] as $handle) {
        /** @var Statamic\Taxonomies\Taxonomy $taxonomy */
        $taxonomy = Taxonomy::make($handle);
        $taxonomy->save();
    }

    /** @var Statamic\Taxonomies\Term $term */
    $term = Term::make('north');
    $term->taxonomy('regions');
    $term->set('title', 'North');
    $term->save();

    providerListEntry('clinical_locations', 'downtown', ['title' => 'Downtown', 'regions' => 'north']);
    providerListEntry('clinical_locations', 'ozark', ['title' => 'Ozark <Clinic>']);
    providerListEntry('clinical_expertise', 'cardiology', ['title' => 'Cardiology']);
    providerListEntry('clinical_expertise', 'unused', ['title' => 'Unused']);
    providerListEntry('clinical_conditions', 'asthma', ['title' => 'Asthma']);
    providerListEntry('clinical_services', 'knee', ['title' => 'Knee Replacement']);
    providerListEntry('patient_types', 'adults', ['title' => 'Adults']);

    providerListPerson('ann', 'Ann', 'Zimmer', [
        'gender' => 'Female',
        'language' => ['en', 'es'],
        'expertise' => ['cardiology'],
        'patient_types' => ['adults'],
        'clinical_locations' => ['downtown'],
        'primary_care_query' => true,
        'accepting_patients_query' => true,
        'bio_clinical_short' => '<p>Ann listens &amp; explains.</p>',
    ]);
    providerListPerson('bob', 'Bob', 'Young', [
        'gender' => 'Male',
        'language' => ['en'],
        'conditions' => ['asthma'],
        'treatments' => ['knee'],
        'clinical_locations' => ['ozark'],
        'bio_clinical' => str_repeat('word ', 40),
    ]);
});

/**
 * Stands in for the site's tag of the languages providers have.
 */
final class ProviderLanguagesStandIn extends Tags
{
    /**
     * @return list<array{value: string, label: string}>
     */
    public function index(): array
    {
        return [['value' => 'en', 'label' => 'English'], ['value' => 'es', 'label' => 'Spanish']];
    }
}

/**
 * Save one published entry whose id is its slug.
 *
 * @param  array<string, mixed>  $data
 */
function providerListEntry(string $collection, string $slug, array $data): void
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection($collection);
    $entry->id($slug);
    $entry->slug($slug);
    $entry->data($data);
    $entry->saveQuietly();
}

/**
 * Save one provider eligible for a profile and searchable.
 *
 * @param  array<string, mixed>  $data
 */
function providerListPerson(string $slug, string $first, string $last, array $data = []): void
{
    providerListEntry('people', $slug, [
        'title' => $first.' '.$last,
        'person_name' => ['first_name' => ['text' => $first], 'last_name' => ['text' => $last]],
        'uams_worker_query' => true,
        'uams_worker_subtype' => 'employee',
        'uams_employee_subtype' => 'regular',
        'trainee_type' => 'none',
        'clinical_role_query' => true,
        'direct_patient_care_query' => true,
        'clinical_locations' => ['downtown'],
        'credentials' => ['md'],
        // aether-people computes this on a site; the test host registers no such computed field
        'searchable' => true,
        ...$data,
    ]);
}

/**
 * The filter column's values for a query string.
 *
 * @param  array<string, mixed>  $get
 * @return array{counts: array<string, array<string, int>>, unused: array<string, array<string, bool>>, checked: array<string, array<string, bool>>, letters: list<array{letter: string, chosen: bool}>, sort_key: string, selections: list<array{kind: string, value: string, remove_url: string}>, filtering: bool}
 */
function providerListFacets(array $get): array
{
    $tag = new ClinicalProviderFacets;
    $tag->setProperties(['parser' => null, 'content' => '', 'context' => ['get' => $get], 'params' => ['url' => '/providers'], 'tag' => 'clinical_provider_facets', 'tag_method' => 'index']);

    /** @var array{counts: array<string, array<string, int>>, unused: array<string, array<string, bool>>, checked: array<string, array<string, bool>>, letters: list<array{letter: string, chosen: bool}>, sort_key: string, selections: list<array{kind: string, value: string, remove_url: string}>, filtering: bool} $facets */
    $facets = $tag->index();

    return $facets;
}

/**
 * The list page for a query string.
 *
 * @param  array<string, mixed>  $get
 */
function providerListHtml(array $get): string
{
    return (string) Antlers::parse('{{ partial:people/provider/listing }}', ['get' => $get, 'url' => '/providers'], true);
}

/**
 * The names of the listed providers, in the order shown.
 *
 * @return list<string>
 */
function providerListNames(string $html): array
{
    preg_match_all('/<span class="name">([^<]*)<\/span>/', $html, $names);

    return array_map(static fn (string $name): string => trim((string) strtok($name, ',')), $names[1]);
}

it('lists providers by last name, or in reverse', function (): void {
    expect(providerListNames(providerListHtml([])))->toBe(['Bob Young', 'Ann Zimmer'])
        ->and(providerListNames(providerListHtml(['sort' => 'name-desc'])))->toBe(['Ann Zimmer', 'Bob Young'])
        ->and(providerListFacets(['sort' => 'name-desc'])['sort_key'])->toBe('name-desc')
        ->and(providerListFacets(['sort' => 'other'])['sort_key'])->toBe('name-asc');
});

it('narrows the list by each filter', function (array $get, array $names): void {
    /** @var array<string, mixed> $get */
    expect(providerListNames(providerListHtml($get)))->toBe($names);
})->with([
    'name' => [['q' => ' zIMM '], ['Ann Zimmer']],
    'last name letter' => [['alpha' => 'y'], ['Bob Young']],
    'primary care' => [['primary_care' => 'yes'], ['Ann Zimmer']],
    'new patients' => [['accepting_patients' => 'yes'], ['Ann Zimmer']],
    'area of expertise' => [['expertise' => 'cardiology'], ['Ann Zimmer']],
    'condition' => [['conditions' => 'asthma'], ['Bob Young']],
    'treatment' => [['treatments' => 'knee'], ['Bob Young']],
    'patient type' => [['patient_types' => ['adults']], ['Ann Zimmer']],
    'gender' => [['gender' => ['male']], ['Bob Young']],
    'two genders' => [['gender' => ['male', 'female']], ['Bob Young', 'Ann Zimmer']],
    'language' => [['language' => 'es'], ['Ann Zimmer']],
    'location' => [['location' => 'ozark'], ['Bob Young']],
    'region' => [['region' => ['north']], ['Ann Zimmer']],
    'two filters at once' => [['language' => 'en', 'gender' => 'male'], ['Bob Young']],
]);

it('leaves a provider nobody can book out of the new patients filter', function (string $mode): void {
    providerListPerson('cal', 'Cal', 'Xu', ['accepting_patients_query' => true, 'appointment_mode' => $mode]);

    expect(providerListNames(providerListHtml(['accepting_patients' => 'yes'])))->toBe(['Ann Zimmer'])
        ->and(providerListFacets([])['counts']['accepting_patients'])->toBe(['yes' => 1])
        ->and(providerListNames(providerListHtml([])))->toContain('Cal Xu');
})->with(['workflow_referred', 'not_bookable']);

it('keeps a bookable provider in the new patients filter', function (?string $mode): void {
    providerListPerson('cal', 'Cal', 'Xu', ['accepting_patients_query' => true, 'appointment_mode' => $mode]);

    expect(providerListNames(providerListHtml(['accepting_patients' => 'yes'])))->toBe(['Cal Xu', 'Ann Zimmer'])
        ->and(providerListFacets([])['counts']['accepting_patients'])->toBe(['yes' => 2]);
})->with([null, 'direct_booking', 'referral_required']);

it('shows the filtered empty state for a choice nobody matches', function (array $get): void {
    /** @var array<string, mixed> $get */
    $html = providerListHtml($get);

    expect($html)->toContain('No providers match these filters.')
        ->and($html)->toContain('0 Providers')
        ->and(providerListNames($html))->toBe([]);
})->with([
    'a slug naming no entry' => [['expertise' => 'no-such-area']],
    'filters no one provider has both of' => [['expertise' => 'cardiology', 'conditions' => 'asthma']],
]);

it('lists only eligible, searchable, public providers', function (): void {
    providerListPerson('resident', 'Rae', 'Resident', ['trainee_type' => 'resident']);
    providerListPerson('hidden', 'Hal', 'Hidden', ['editors_only' => true]);
    providerListPerson('unsearchable', 'Una', 'Seen', ['searchable' => false]);

    expect(providerListNames(providerListHtml([])))->toBe(['Bob Young', 'Ann Zimmer'])
        ->and(array_column(providerListFacets([])['letters'], 'letter'))->toBe(['Y', 'Z']);
});

it("counts each checkbox without its own group's choices", function (): void {
    $counts = providerListFacets(['gender' => ['male']])['counts'];

    expect($counts['gender'])->toBe(['female' => 1, 'male' => 1])
        ->and($counts['language'])->toBe(['en' => 1])
        ->and($counts['primary_care'])->toBe([])
        ->and($counts['patient_types'])->toBe([]);

    $counts = providerListFacets([])['counts'];

    expect($counts['primary_care'])->toBe(['yes' => 1])
        ->and($counts['accepting_patients'])->toBe(['yes' => 1])
        ->and($counts['patient_types'])->toBe(['adults' => 1])
        ->and($counts['language'])->toBe(['en' => 2, 'es' => 1])
        ->and($counts['region'])->toBe(['north' => 1]);
});

it('leaves out the options no provider has, unless chosen', function (): void {
    expect(providerListFacets([])['unused']['expertise'])->toBe(['unused' => true])
        ->and(providerListFacets(['expertise' => 'unused'])['unused']['expertise'])->toBe([]);

    $html = providerListHtml([]);

    expect($html)->toContain('<option value="cardiology">Cardiology</option>')
        ->and($html)->not->toContain('<option value="unused"');
});

it('keeps each chosen value in the form', function (): void {
    $html = providerListHtml(['q' => 'a', 'alpha' => 'Z', 'expertise' => 'cardiology', 'gender' => ['female'], 'language' => ['es'], 'patient_types' => ['adults'], 'primary_care' => 'yes', 'sort' => 'name-desc']);

    expect($html)->toContain('value="a"')
        ->and($html)->toContain('<option value="Z" selected>')
        ->and($html)->toContain('<option value="cardiology" selected>')
        ->and($html)->toContain('name="gender[]" value="female" checked')
        ->and($html)->toContain('name="language[]" value="es" checked')
        ->and($html)->toContain('name="patient_types[]" value="adults" checked')
        ->and($html)->toContain('name="primary_care" value="yes" checked')
        ->and($html)->toContain('<option value="name-desc" selected>');
});

it('names each chosen filter in a chip that removes it alone', function (): void {
    $get = ['q' => ' Ann ', 'alpha' => 'z', 'gender' => ['female', 'male'], 'page' => '2'];
    $selections = providerListFacets($get)['selections'];

    expect(array_column($selections, 'kind'))->toBe(['search', 'alpha', 'gender', 'gender'])
        ->and(array_column($selections, 'value'))->toBe(['Ann', 'Z', 'female', 'male'])
        ->and($selections[2]['remove_url'])->toBe('/providers?q=+Ann+&alpha=z&gender%5B0%5D=male')
        ->and(providerListFacets(['alpha' => 'z'])['selections'][0]['remove_url'])->toBe('/providers')
        ->and(providerListFacets([])['filtering'])->toBeFalse()
        ->and(providerListFacets(['q' => ' '])['filtering'])->toBeFalse()
        ->and(providerListFacets(['q' => 'a'])['filtering'])->toBeTrue();
});

it('labels the chips', function (): void {
    $html = providerListHtml(['primary_care' => 'yes', 'accepting_patients' => 'yes', 'expertise' => 'cardiology', 'patient_types' => 'adults', 'gender' => 'female', 'language' => 'es', 'location' => 'downtown', 'region' => 'north']);
    preg_match_all('/<li class="list-inline-item providers-selection">\s*<span class="facetwp-selection-label">([^<]*):<\/span>\s*([^<]*?)\s*<a/', $html, $chips);

    expect(array_combine($chips[1], $chips[2]))->toBe([
        'Primary care' => 'Yes',
        'New patients' => 'Accepting',
        'Area of Expertise' => 'Cardiology',
        'Patient type' => 'Adults',
        'Gender' => 'Female',
        'Language' => 'Spanish',
        'Location' => 'Downtown',
        'Region' => 'North',
    ]);
});

it('prints a row with the name, biography, button and locations', function (): void {
    $html = providerListHtml([]);

    expect($html)->toContain('Ann listens &amp; explains.')
        ->and($html)->toContain(str_repeat('word ', 29).'word …')
        ->and($html)->not->toContain(str_repeat('word ', 31))
        ->and($html)->toContain('>Full Profile</a>')
        ->and($html)->toContain('<a href="/clinical_locations/downtown">Downtown</a>')
        ->and($html)->toContain('Ozark &lt;Clinic&gt;')
        ->and($html)->toContain('2 Providers');
});

it('prints the list and its rows with the classes the Find-a-Doc list styles select', function (): void {
    $html = providerListHtml([]);
    preg_match_all('/class="((?:row list|col-12 item-container|item|col image|col text|col-12 primary|col-12 secondary)[^"]*)"/', $html, $found);

    expect(array_values(array_unique($found[1])))->toBe(['row list', 'col-12 item-container', 'item', 'col image', 'col text', 'col-12 primary', 'col-12 secondary']);
});

it('ends both columns of a row with a "Full Profile" button, the second after the locations', function (): void {
    $html = providerListHtml([]);
    $button = '<a class="btn btn-primary" href="[^"]*" aria-label="Full profile for [^"]*">Full Profile</a>';

    expect(preg_match_all('~'.$button.'~', $html))->toBe(4)
        ->and(preg_match_all('~</ul>\s*'.$button.'\s*</div>~', $html))->toBe(2);
});

it('shows the occupational title after the name', function (): void {
    $html = (string) Antlers::parse('{{ partial:people/provider/row }}', ['title' => 'Ann', 'clinical_title' => 'Cardiologist'], true);

    expect($html)->toMatch('~<span class="name">Ann</span></a>\s*<span class="subtitle">Cardiologist</span>~');
});

it('pages ten providers at a time with the range in the count', function (): void {
    foreach (range(1, 9) as $number) {
        providerListPerson('extra-'.$number, 'Extra', 'Aaa'.$number);
    }

    $html = providerListHtml([]);

    expect(providerListNames($html))->toHaveCount(10)
        ->and($html)->toContain('1-10 of 11 Providers')
        ->and($html)->toContain('Page 1 of 2');
});

it('builds only the people on the page', function (array $get, array $listed): void {
    foreach (range(1, 9) as $number) {
        providerListPerson('extra-'.$number, 'Extra', 'Aaa'.$number, ['gender' => 'Male']);
    }

    /** @var array<string, mixed> $get */
    // Build the indexes, which reads every person once
    providerListHtml($get);

    // A person is built when the Stache reads their entry from its cache
    $built = [];
    Event::listen(CacheHit::class, static function (CacheHit $event) use (&$built): void {
        if (preg_match('/^stache::items::entries::people::(.+)$/', $event->key, $matches) === 1) {
            $built[$matches[1]] = true;
        }
    });
    Blink::flush();

    $html = providerListHtml($get);

    ksort($built);
    expect(providerListNames($html))->toHaveCount(count($listed))
        ->and(array_map(strval(...), array_keys($built)))->toBe($listed);
})->with([
    'the first of two pages' => [[], ['bob', 'extra-1', 'extra-2', 'extra-3', 'extra-4', 'extra-5', 'extra-6', 'extra-7', 'extra-8', 'extra-9']],
    'the other order' => [['sort' => 'name-desc'], ['ann', 'bob', 'extra-2', 'extra-3', 'extra-4', 'extra-5', 'extra-6', 'extra-7', 'extra-8', 'extra-9']],
    'a filter' => [['gender' => 'female'], ['ann']],
    'a search' => [['q' => 'zimmer'], ['ann']],
]);

it('reads no index that a warm would leave to the first visitor', function (): void {
    providerListHtml(['q' => 'a', 'alpha' => 'z', 'primary_care' => 'yes', 'accepting_patients' => 'yes', 'expertise' => 'cardiology', 'conditions' => 'asthma', 'treatments' => 'knee', 'patient_types' => 'adults', 'gender' => 'female', 'language' => 'es', 'location' => 'downtown', 'region' => 'north', 'sort' => 'name-desc']);
    providerListHtml([]);

    expect(undeclaredListIndexes())->toBe([]);
});

it('finds a name whose characters the query variable encodes', function (): void {
    providerListPerson('apostrophe', 'Dee', "O'Day");
    /** @var array<string, mixed> $get */
    $get = Arr::sanitize(['q' => "O'Day", 'gender' => ['female']]);
    /** @var array<string, mixed> $partial */
    $partial = Arr::sanitize(['q' => "o'd"]);

    expect(providerListNames(providerListHtml($partial)))->toBe(['Dee O&#039;Day'])
        ->and(providerListHtml($get))->toContain('value="O&#039;Day"')
        ->and(providerListFacets($get)['selections'][0]['value'])->toBe("O'Day")
        ->and(providerListFacets($get)['selections'][1]['remove_url'])->toBe('/providers?q=O%27Day');
});

it('ignores a search sent as a list', function (): void {
    expect(providerListNames(providerListHtml(['q' => ['x']])))->toBe(['Bob Young', 'Ann Zimmer']);
});

it('links back to the first page from a page past the end', function (): void {
    request()->merge(['page' => '9']);
    Paginator::currentPageResolver(fn (): int => 9);
    $html = providerListHtml(['page' => '9', 'sort' => 'name-desc']);

    expect($html)->toContain('This page is past the end of the list.')
        ->and($html)->toContain('href="/providers?sort=name-desc"')
        ->and($html)->toContain('>2 Providers<')
        ->and($html)->not->toContain('No clinical providers are available.');
});

it('keeps the paragraphs of a biography apart', function (): void {
    providerListPerson('cam', 'Cam', 'Abel', ['bio_clinical' => '<p>Treats asthma.</p><p>Joined in 2010.</p>']);

    expect(providerListHtml([]))->toContain('Treats asthma. Joined in 2010.');
});

it('leaves the query narrowed to an id no entry has when nothing matches', function (): void {
    $query = Mockery::mock(Builder::class);
    $query->shouldReceive('whereIn')->once()->with('id', ['__no_matching_clinical_provider__']);

    app(ClinicalProvidersArchiveFilter::class)->apply($query, ['chosen' => ['q' => 'nobody at all']]);
});

it('heads the filter column as WordPress does', function (): void {
    preg_match_all('#<(h[1-6]) class="([^"]*)">([^<]*)</h[1-6]>#', providerListHtml([]), $headings, PREG_SET_ORDER);

    expect(array_map(static fn (array $heading): array => array_slice($heading, 1), array_slice($headings, 0, 3)))->toBe([
        ['h2', 'h3', 'Filters'],
        ['h3', 'h6', 'Search Providers'],
        ['h2', 'sr-only', 'List of Providers'],
    ]);
});
