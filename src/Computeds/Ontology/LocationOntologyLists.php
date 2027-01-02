<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Computeds\Ontology;

use Statamic\Entries\Entry;
use Statamic\Entries\EntryCollection;
use Statamic\Facades\Blink;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\Computeds\ProviderPeople\MedicalOntologySuppressionResolver;
use UAMSWeb\Aether\Clinical\Modifiers\WithoutEditorsOnly;

/**
 * The conditions and treatments a location lists: the ones stored on the location itself, as on
 * the WordPress location page (UAMS-Web/aether-clinical#643, decided in UAMS-Web/uams-statamic#2989).
 *
 * The published entries that are not "Editors Only", in title order, and none where a "Remove
 * Medical Ontology" rule of the Find-a-Doc settings matches the location. The location page, the
 * campus finder and a site's structured data all read these lists, so that they name the same
 * entries. {@see ImpliedOntologyComputedValues} works out what shares an area of expertise with
 * the location, which is not what the location offers.
 */
class LocationOntologyLists
{
    /**
     * @param  MedicalOntologySuppressionResolver  $suppression  Whether a removal rule hides a location's lists.
     */
    public function __construct(
        private readonly MedicalOntologySuppressionResolver $suppression
    ) {}

    /**
     * The conditions the location lists.
     *
     * @return EntryCollection<int, Entry>
     */
    public function conditions(Entry $location): EntryCollection
    {
        return $this->listed($location, 'conditions', 'clinical_conditions');
    }

    /**
     * The treatments and procedures the location lists.
     *
     * @return EntryCollection<int, Entry>
     */
    public function treatments(Entry $location): EntryCollection
    {
        return $this->listed($location, 'treatments', 'clinical_services');
    }

    /**
     * One list, worked out once per request for a saved location.
     *
     * @param  string  $field  The location's field that stores the ids.
     * @param  string  $collection  The collection the field picks from.
     * @return EntryCollection<int, Entry>
     */
    private function listed(Entry $location, string $field, string $collection): EntryCollection
    {
        $id = $location->id();

        // An entry that is not saved yet has no id to keep the answer under
        if (! is_string($id)) {
            return $this->resolve($location, $field, $collection);
        }

        /** @var EntryCollection<int, Entry> $listed */
        $listed = Blink::once(
            sprintf('computed_location_listed_%s_%s', $field, $id),
            fn (): EntryCollection => $this->resolve($location, $field, $collection)
        );

        return $listed;
    }

    /**
     * Read one list from the location's stored ids.
     *
     * @param  string  $field  The location's field that stores the ids.
     * @param  string  $collection  The collection the field picks from.
     * @return EntryCollection<int, Entry>
     */
    private function resolve(Entry $location, string $field, string $collection): EntryCollection
    {
        $ids = array_filter((array) $location->get($field), is_string(...));

        // Skip the query and the rules for a location that stores none
        if ($ids === [] || $this->suppression->resolveForLocation($location)) {
            return EntryCollection::make();
        }

        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', $collection);
        $query->whereIn('id', $ids);
        $query->whereStatus('published');

        // Leave out the "Editors Only" entries and put the rest in title order, as the page does
        /** @var EntryCollection<int, Entry> $listed */
        $listed = EntryCollection::make((new WithoutEditorsOnly)->index($query->get(), ['title'], []));

        return $listed;
    }
}
