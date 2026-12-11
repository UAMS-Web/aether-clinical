<?php

declare(strict_types=1);

use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Auth;
use Statamic\Auth\File\User;
use Statamic\Auth\File\UserGroup;
use Statamic\Entries\Collection;
use Statamic\Entries\Entry;
use Statamic\Events\EntrySaving;
use UAMSWeb\Aether\Clinical\ServiceProvider;
use UAMSWeb\Aether\People\EditingScope\EnforcePeopleEditingScope;
use UAMSWeb\Aether\People\Policies\ScopedEntryPolicy;

covers(ServiceProvider::class);

/*
|--------------------------------------------------------------------------
| A scoped editor changes only their own organizations' locations
|--------------------------------------------------------------------------
|
| `aether-people` serves the editing scope: its entry policy, which the host binds over Statamic's,
| and its save listener. Neither is booted in this add-on's test application, so each test builds
| the same classes by hand and asks them about `clinical_locations` entries on the real `location`
| blueprint (UAMS-Web/aether-clinical#126). The listing and its search read the same scope through a
| hook that `aether-people` registers and tests; they are not exercised here.
|
| @command vendor/bin/pest tests/Integration/EditingScopeEnforcementTest.php
*/

/**
 * A signed-in editor with neither super nor configure-collections permission, whose one group covers the organizations given.
 *
 * @param  list<string>  $organizationIds  The organizations the editor's group names.
 */
function scopedEditor(array $organizationIds): User
{
    $editor = new class extends User
    {
        /** @var list<string> */
        public array $organizationIds = [];

        /**
         * @param  mixed  $groups  Unused: the editor's one group is fixed.
         * @return SupportCollection<string, UserGroup>
         */
        #[Override]
        public function groups($groups = null)
        {
            $group = new UserGroup;
            $group->handle('clinic-editors');
            $group->data(['organizations' => $this->organizationIds]);

            return collect(['clinic-editors' => $group]);
        }

        /**
         * @param  mixed  $permission  The permission asked about.
         * @return bool
         */
        #[Override]
        public function hasPermission($permission)
        {
            return ! in_array($permission, ['super', 'configure collections'], true);
        }
    };
    $editor->id('scoped-editor');
    $editor->email('scoped-editor@example.test');
    $editor->organizationIds = $organizationIds;

    return $editor;
}

/**
 * An unsaved entry on a served clinical blueprint.
 *
 * @param  string  $collection  The collection handle.
 * @param  string  $blueprint  The blueprint handle.
 * @param  array<string, mixed>  $data  The entry data.
 */
function enforcementEntry(string $collection, string $blueprint, array $data = []): Entry
{
    $entry = new Entry;
    $entry->id('entry-'.$collection.'-'.$blueprint);
    $entry->collection((new Collection)->handle($collection));
    $entry->blueprint($blueprint);
    $entry->data($data);

    return $entry;
}

it('lets a scoped editor view, edit, delete and publish a location in their organizations', function (string $ability): void {
    $entry = enforcementEntry('clinical_locations', 'location', ['service_line' => ['org-a']]);

    expect((new ScopedEntryPolicy)->{$ability}(scopedEditor(['org-a']), $entry))->toBeTrue();
})->with(['view', 'edit', 'delete', 'publish']);

it('refuses a scoped editor a location outside their organizations', function (string $ability): void {
    $entry = enforcementEntry('clinical_locations', 'location', ['service_line' => ['org-b']]);

    expect((new ScopedEntryPolicy)->{$ability}(scopedEditor(['org-a']), $entry))->toBeFalse();
})->with(['view', 'edit', 'delete', 'publish']);

it('refuses a scoped editor a location that links to no organization', function (): void {
    $entry = enforcementEntry('clinical_locations', 'location');

    expect((new ScopedEntryPolicy)->edit(scopedEditor(['org-a']), $entry))->toBeFalse();
});

it('leaves a reference collection to Statamic for a scoped editor', function (string $ability): void {
    $entry = enforcementEntry('clinical_conditions', 'clinical_condition');

    expect((new ScopedEntryPolicy)->{$ability}(scopedEditor(['org-a']), $entry))->toBeTrue();
})->with(['view', 'edit', 'delete', 'publish']);

it("refuses a save that leaves a location outside the editor's organizations", function (): void {
    Auth::setUser(scopedEditor(['org-a']));
    $entry = enforcementEntry('clinical_locations', 'location', ['service_line' => ['org-b']]);

    expect(fn () => app(EnforcePeopleEditingScope::class)->handle(new EntrySaving($entry)))
        ->toThrow(Exception::class, 'This entry must stay linked to an organization you edit for.');
});

it("allows a save that keeps a location in the editor's organizations", function (): void {
    Auth::setUser(scopedEditor(['org-a']));
    $entry = enforcementEntry('clinical_locations', 'location', ['service_line' => ['org-a', 'org-b']]);

    app(EnforcePeopleEditingScope::class)->handle(new EntrySaving($entry));

    expect($entry->get('service_line'))->toBe(['org-a', 'org-b']);
});

it('allows a scoped editor to save a reference entry that links to no organization', function (): void {
    Auth::setUser(scopedEditor(['org-a']));
    $entry = enforcementEntry('clinical_conditions', 'clinical_condition');

    app(EnforcePeopleEditingScope::class)->handle(new EntrySaving($entry));

    expect($entry->collectionHandle())->toBe('clinical_conditions');
});
