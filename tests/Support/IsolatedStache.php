<?php

declare(strict_types=1);

use Illuminate\Support\Collection as IlluminateCollection;
use Illuminate\Support\Facades\File;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Stache;
use Statamic\Fields\FieldsetRepository;
use Statamic\Stache\Stores\CollectionEntriesStore;
use Statamic\Stache\Stores\EntriesStore;
use UAMSWeb\Aether\Clinical\Support\ListIndexes;

if (! function_exists('isolateStacheIn')) {
    /**
     * Point every Stache store at a directory of the caller's own, so nothing the test saves reaches the
     * fixtures directory and no parallel worker shares a directory with another.
     *
     * Statamic's `PreventsSavingStacheItemsToDisk` does the same with one fixed directory, which two
     * parallel workers then write to at once.
     *
     * @param  string  $directory  A directory unique to this test.
     */
    function isolateStacheIn(string $directory): void
    {
        Stache::stores()->each(function ($store) use ($directory): void {
            $store->directory($directory.'/'.str_replace('::', '/', (string) $store->key()));
        });
    }
}

if (! function_exists('isolateStacheAndBlueprintsIn')) {
    /**
     * Isolate the Stache and the blueprint directory in a directory of this test's own, and return it.
     *
     * A fixture blueprint saved under a real handle (`collections.clinical_expertise`) would otherwise be written
     * over the add-on's shipped one, so blueprints are pointed at the throwaway directory too. The add-on's own
     * collection namespaces keep reading the shipped blueprints.
     *
     * @param  string  $name  A name for the test's directory under `storage/framework/testing`.
     * @return string The test's own directory.
     */
    function isolateStacheAndBlueprintsIn(string $name): string
    {
        $directory = storage_path('framework/testing/'.$name.'/'.uniqid('', true));
        File::ensureDirectoryExists($directory);

        // Keep every saved collection, entry and global out of the tracked fixtures directory
        isolateStacheIn($directory.'/stache');

        // Save fixture blueprints into the throwaway directory, never over the add-on's shipped ones
        File::ensureDirectoryExists($directory.'/blueprints');
        Blueprint::setDirectory($directory.'/blueprints');

        // Resolve the host's own fieldsets, which the clinical blueprints import, from their stand-ins
        app(FieldsetRepository::class)->setDirectory(__DIR__.'/../Fixtures/HostFieldsets');

        // Stand in for the host's collections: `people` belongs to aether-people, `points_of_interest` to
        // aether-campus, the rest are the clinical ones
        foreach (['people', 'clinical_conditions', 'clinical_expertise', 'clinical_locations', 'clinical_resources', 'clinical_services', 'clinical_specializations', 'patient_types', 'points_of_interest'] as $handle) {
            if (Collection::findByHandle($handle) === null) {
                Collection::make($handle)->save();
            }
        }

        return $directory;
    }
}

if (! function_exists('undeclaredListIndexes')) {
    /**
     * The indexes a query has used in the clinical and people collections that neither Statamic
     * builds by itself nor {@see ListIndexes} names, as `<collection>/<index>`.
     *
     * @return list<string>
     */
    function undeclaredListIndexes(): array
    {
        /** @var EntriesStore $entries */
        $entries = Stache::store('entries');
        $undeclared = [];

        foreach (ListIndexes::names() as $handle => $names) {
            /** @var CollectionEntriesStore $store */
            $store = $entries->store($handle);
            /** @var IlluminateCollection<int, string> $used */
            $used = $store->indexUsage();
            /** @var IlluminateCollection<string, class-string> $own */
            $own = $store->indexes(false);

            foreach (array_diff($used->all(), $names, $own->keys()->all(), ['path']) as $name) {
                $undeclared[] = $handle.'/'.$name;
            }
        }

        return $undeclared;
    }
}
