# Decision log

The canonical record of **why** this repository is the way it is: the reasoning and the **rejected alternatives** behind decisions that have closed. It is the guard against silently relitigating a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question, or picking an approach, check here first: the path under consideration may already be a decided-and-recorded one, or an explicitly rejected one. If it is, follow the record (or make the case to revisit it); do not quietly re-decide.

**When a seam closes, record the verdict in both places.** Capture the *what*, *why* and rejected alternatives **here** (the cross-ticket index) **and** in the GitHub issue's `## Decision` section (the per-ticket record), keeping the two in sync. This file does not replace the issue tracker, which stays the system of record for a single ticket's status.

See the [`design-decision-forks`](../.claude/rules/design-decision-forks.md) rule for how a fork is surfaced and driven to resolution before its verdict lands here.

## How to add an entry

Oldest first, one entry per closed decision, so **a new entry is appended to the end of the file**. Keep it terse; the issue carries the depth. Each entry is preceded by exactly one blank line, which `.claude/skills/decision-log/scripts/check-decision-log-order.mjs` enforces along with the date order. The file is marked `merge=union` in `.gitattributes`, so two branches that each append an entry merge without a conflict.

```markdown
## YYYY-MM-DD: <short decision title> (<#issue or area>)

**Decision.** <what was decided, in a sentence or two>

**Why.** <the reasoning that settled it>

**Rejected.** <the alternatives considered, and why each lost>

**Companion.** <link to the GitHub issue holding the full reasoning>
```

---

## 2026-11-28: The clinical code is its own add-on (UAMS-Web/uams-statamic#1606)

**Decision.** This add-on, `uams-web/aether-clinical` (namespace `UAMSWeb\Aether\Clinical`), holds the clinical collections, the clinical provider layer and the Find a Doc blocks. It started from `UAMS-Web/statamic-addon-template` at `2b72202`, carries no synced files until the first sync. It is MIT licensed (`LICENSE`, `"license": "MIT"`), as the other add-ons are, ahead of UAMS legal's general decision in `UAMS-Web/uams-statamic#261`.

**Why.** The clinical code is a coherent unit that ships on its own cadence, apart from the host site's release train. Isolating it makes its tests, mutation runs and releases independent of the host, and lets other UAMS sites install it.

**Rejected.** Leaving the code in the host site: every clinical change would ride the host's release and gate. Folding it into an existing add-on: the clinical collections and blocks share nothing with that add-on's concerns, so the two would couple unrelated changes.

**Companion.** `UAMS-Web/uams-statamic#1606` and `UAMS-Web/uams-statamic#1608`.

## 2026-11-28: The clinical blueprints are served from the add-on, and the host carries a patch (UAMS-Web/aether-clinical#5)

**Decision.** The seven clinical collections (`clinical_conditions`, `clinical_expertise`, `clinical_locations`, `clinical_resources`, `clinical_services`, `clinical_specializations` and `patient_types`) read their blueprints from `resources/collection-blueprints/<handle>/` through a `collections.<handle>` blueprint namespace, with their handles unchanged. The add-on's fieldsets are served as `aether-clinical::<handle>`. A host must carry the `statamic-blueprint-namespace-slash` patch from `uams-web/patches-statamic-cms`; this repository carries it as a dev patch so its own tests can list the blueprints.

**Why.** Statamic reads a collection's blueprints from the host's `resources/blueprints/collections/<handle>/`, which the add-on cannot ship. An added namespace moves them into the add-on, and `aether-people` does the same. Unpatched, Statamic fails with "Undefined array key 0" when a collection lists blueprints from an added namespace, so the patch is a host requirement and not an option.

**Rejected.** Copying the blueprints into the host: the add-on would not own them. Registering one namespace for all seven collections: a collection lists blueprints by its own `collections.<handle>` namespace, so each needs its own.

**Companion.** `UAMS-Web/uams-statamic#1606`, `UAMS-Web/uams-statamic#1607` and `UAMS-Web/uams-statamic#1608`.

## 2026-11-28: The add-on ships `uamsweb_common_fad` and puts the provider fields on the person blueprint (UAMS-Web/aether-clinical#6)

**Decision.** The 16 clinical blueprints and nine fieldsets move here with their handles and field handles unchanged: `uamsweb_common_fad`, the three Find a Doc block fieldsets (`uamsweb_block_fad_clinical_resources`, `uamsweb_block_fad_expertise`, `uamsweb_block_fad_locations`) and five fieldsets only the clinical blueprints reach (`uamsweb_audio_segment_remote_url`, `uamsweb_clinical_resource_related`, `uamsweb_clinical_resource_subject_matter`, `uamsweb_entry_search`, `uamsweb_publish_dependency`). They import one another as `aether-clinical::<handle>` and the host's fieldsets by bare handle. A listener on `EntryBlueprintFound` adds the ten provider fields to `collections/people` `person`, each in its recorded tab and section, after the sibling it followed (`resources/person-blueprint-fields.yaml`).

**Why.** `aether-people` no longer imports `uamsweb_common_fad`, so it stops depending on a host fieldset that only the clinical side needs. Without this add-on the person blueprint has none of the ten fields.

**Rejected.** Keeping `uamsweb_common_fad` in the host with both add-ons importing it: the person blueprint would keep ten relation fields pointing at collections that do not exist in a host without this add-on.

**Companion.** `UAMS-Web/uams-statamic#1606`, `UAMS-Web/uams-statamic#1607` and `UAMS-Web/uams-statamic#1608`.

## 2026-11-28: The clinical templates are served after the host's views, and the section route registers here (UAMS-Web/aether-clinical#8)

**Decision.** The 35 templates of `clinical_expertise`, `clinical_locations` and `clinical_resources` live in `resources/views/` under their original names, added with `View::addLocation()` after the host's own views, so a host copy of a template still wins and the collections' `template` settings and the host layout's names do not change. The four search cards live in `resources/search-views/cards/` and are added to the `aether-search` namespace after a host's `vendor/aether-search` overrides. The `{entry}/{section}` route, its controller and its resolver move here and register through `Statamic::pushWebRoutes()`, with the same `statamic.web` middleware and the same constraints as the host route. `patient_types` and its blueprint arrived with #6.

**Why.** Keeping the template names makes the move invisible to the host until it deletes its copies, and the fallback order means a host that overrides a template keeps its override. The route needs its controller and resolver, so they move with it; the resolver has no other dependency on the host.

**Rejected.** Serving the templates from an `aether-clinical::` view namespace: every `template` setting and the host layout's template paths would change. Leaving the route in the host: the add-on's section pages would depend on host code.

**Companion.** `UAMS-Web/uams-statamic#1606`, `UAMS-Web/uams-statamic#1607` and `UAMS-Web/uams-statamic#1608`. The host's copy of the route must be deleted when it deletes its controller and resolver, or two routes serve the same URL.

## 2026-12-11: The region geocoder moves here and reads the host's `maps.census` settings (UAMS-Web/aether-clinical#15)

**Decision.** `CensusCountyGeocoder`, `CountyRegionMap`, `LocationRegionResolver` and `LocationRegionBackfiller` live in `src/Locations/`, the `BackfillLocationRegion` job in `src/Jobs/`, the `DispatchLocationRegionBackfill` listener in `src/Listeners/` and the `content:backfill-location-regions` command in `src/Console/Commands/`, with their names, the command signature and the listener's behavior unchanged. The geocoder keeps reading `maps.census.*` and carries a default for every key, so the add-on ships no `maps` config and a host that sets those keys (the `MAP_CENSUS_*` variables) keeps its settings. Statamic registers the listener and the command from their directories, and `ServiceProvider` binds `CountyRegionMap` as a singleton, as the host did. The geocoder's outbound fetch goes through `UAMSWeb\Aether\Shared\Http\OutboundUrlGuard`, served by `aether-shared` from `v0.10.0`, so the add-on now requires `uams-web/aether-shared` at `>=0.10 <1.0`.

**Why.** The classes called the host's outbound-request guard, which `aether-shared` now serves, so nothing they reach is host code any more. Keeping the `maps.census` keys leaves the operator's settings and the documented `MAP_CENSUS_GEOCODER_ENABLED=false` bulk-import posture as they were.

**Rejected.** An add-on `config/maps.php`: it would merge into the host's `maps` key, which `aether-fieldtypes` and the host also write. A new `aether-clinical.census` key: every deployed `MAP_CENSUS_*` variable would stop reaching the geocoder.

**Companion.** Until the host deletes its own copies, a location save queues two `BackfillLocationRegion` jobs, one per listener, and the second finds the region already filled and does nothing. The host's copy of the command and listener must be deleted with its classes.

## 2026-12-11: The identifier rules and schema mergers wait for `aether-shared`, and the expertise listener stays in the host (UAMS-Web/aether-clinical#15)

**Decision.** `CmsSpecialtyCode` and `HealthCareProviderTaxonomyCode` move once `aether-shared` serves a rule-registration helper (UAMS-Web/aether-shared#104), so the add-on registers the rule names and ships their messages through it. `CmsSpecialtyCodeMerger` and `HealthCareProviderTaxonomyCodeMerger` move once `aether-shared` serves `SchemaIdentifierMergerInterface` (UAMS-Web/aether-shared#105). `SchemaThingFromRelationshipResolver` waits for the same release and a decision on how it reaches the host's schema-template engine. `ValidateClinicalExpertiseEntry` stays in the host.

**Why.** The add-on's own blueprints already name both rules, and a rule name registers through a helper and a message key that no add-on owns yet; a helper in `aether-shared` serves every add-on and not only this one. The mergers implement an interface that lives in the host, so they cannot move until it has a home they can share. The listener asks the host's `SyncEntryPublishedStatus::willBePublished()` whether a save leaves the entry published, which reads the host's `status_and_visibility` field and its publishing workflow (`ProtectEntry`, `ApplyScheduledPublishing`); moving the listener would copy or invent that workflow, so its home is decided with the workflow (UAMS-Web/uams-statamic#1995).

**Rejected.** Registering the rules from this add-on alone, with its own bridge: the next add-on with a named rule would copy it. A contract in this add-on for the published-status question, defaulting to `published()`: the default is wrong in exactly the case the host method exists for (UAMS-Web/uams-statamic-archive#3240), so a host binding would be required and the contract would only move the dependency. Moving the host's publishing workflow with the listener: it governs every collection and is a ticket of its own.

**Companion.** UAMS-Web/aether-shared#104, UAMS-Web/aether-shared#105 and UAMS-Web/uams-statamic#1995. #15 stays open until the remaining classes move, or are left in the host with a reason recorded.

## 2026-12-11: `clinical_resources` stays unscoped (UAMS-Web/aether-clinical#147)

**Decision.** `clinical_resources` is not registered with the editing scope registry in `uams-web/aether-people`, and none of its blueprints gains an organization-link field. Every editor keeps the access to resources that Statamic's own permissions give. `clinical_locations` stays the only organization-owned collection this add-on registers.

**Why.** The scope limits an editor to entries that link to an organization the editor's groups cover, and an entry that links to none is out of scope for every scoped editor. Resources do not have organization owners, so registering the collection would lock every resource against every scoped editor, and giving it an owner field would record an ownership that does not exist.

**Rejected.** Storing an owner on each resource with the shared `service_line_multiple` field and registering the collection: it needs an owner for every existing resource, a backfill and a choice of owner for content that no organization owns. Deriving ownership from a resource's related providers and locations: it needs a new hook in `aether-people`, leaves general patient education with no owner, and changes whenever a relation is edited. Scoping by a per-type permission: it does not fit the registry and adds a second scoping system.

**Companion.** Revisit if a collection of resources is shown to have organization owners; the shared field and the registry call that locations use then apply unchanged. UAMS-Web/aether-clinical#126 registers `clinical_locations` only.

## 2026-12-12: The schema-template engine and the resolver move to `aether-schema`, not into this add-on (UAMS-Web/aether-clinical#156)

**Decision.** `SchemaThingFromRelationshipResolver` does not move into this add-on. The schema-template engine, both relationship resolvers and the tags that call them move to a new shared add-on, `UAMS-Web/aether-schema`, and this add-on requires it. The resolver moves with `UAMS-Web/aether-schema#19`, and the two schema identifier mergers already here register through the registry that `UAMS-Web/aether-schema#16` builds. What the engine reads from the host, and what each item's destination is, is the list in `UAMS-Web/aether-schema#3`; the site removes its copies through `UAMS-Web/uams-statamic#2018`.

**Why.** The resolver calls nine classes of the site's engine (the output service, cascade service, at-id deduplication, fragment cache, emit context and its runtime stack, the at-id and field-handle helpers, and the profiler), `App\Models\Asset` and `App\Scopes\CredentialTypeCertification`, and `SchemaOutputService` alone takes six collaborators. Moving the resolver without the engine means either copying the engine or leaving `App\` names in the add-on; an interface in this add-on would put the contract here while the engine stayed in the site, and the next add-on that renders schema would copy it.

**Rejected.** One narrow contract in this add-on with a delegating adapter in the site: the add-on would carry the interface and the engine would stay in the site. Several small contracts: the same adapter work with more surface. Moving only the interface to `UAMS-Web/aether-shared`: the engine would still be the site's. Keeping the resolver in the site: the add-on's schema output would stay a host dependency.

**Companion.** UAMS-Web/aether-clinical#15 stays open until the resolver arrives through the new add-on and the expertise listener is settled (UAMS-Web/uams-statamic#1995). The resolver's three Feature tests are host-bound, so each build ticket needs a host run before it is ready.

## 2026-12-13: An area of expertise carries the featured image credit toggle (UAMS-Web/aether-clinical#180)

**Decision.** The `clinical_expertise` blueprint takes `featured_image_credit_query` from the host's `uamsweb_post_cover_image` fieldset, beside the three featured image fields.

**Why.** A credited featured image can then show its credit where another block renders it, as other content types do, and the importer can set the toggle on an imported area.

**Rejected.** Leaving the blueprint without the field.

## 2026-12-14: A `provider_spotlight` of an "Editors Only" provider is hidden as a whole (UAMS-Web/aether-clinical#176)

**Decision.** The public is redirected from the spotlight, it is left out of listings, and its edit screen says why. UAMS-Web/aether-clinical#181 builds it.

**Why.** Editors Only is how a person is taken out of public view, and the whole spotlight is about one person. An article disappears when its provider is switched to Editors Only, which is what the edit-screen notice is for.

**Rejected.** Dropping only the profile link and appointment block, which leaves the name, portrait and answers public. Leaving it as is, where the public page links a profile most readers cannot open.

## 2026-12-14: A fellow qualifies for a clinical provider profile only with a complete Faculty Role (UAMS-Web/aether-clinical#184)

**Decision.** A fellow is eligible only when a `faculty_role_title` row in `job_title` has both a title and a department, and every other rule passes. It is a general "unless" clause on the fellow rule, not a special case in code. UAMS-Web/aether-clinical#199 builds it.

**Why.** A fellow with a faculty appointment can have a profile, and the title with its department is what shows the appointment.

**Rejected.** Any Faculty Role row, including an empty one. A row with a title alone.

## 2026-12-14: One location field and one person field waive individual appointments (UAMS-Web/aether-clinical#185, UAMS-Web/aether-clinical#186)

**Decision.** A `clinical_locations` entry records how providers practicing there qualify: by the usual rules only, every provider, or treatment team members. The `person` blueprint asks whether the provider is part of a treatment team. A third eligibility path is satisfied by a linked published location set to every provider, or set to treatment team members for a person on a treatment team; every base rule still applies. Only Super Admins can set the location field. Built by UAMS-Web/aether-clinical#197, UAMS-Web/aether-clinical#198 and UAMS-Web/aether-people#342.

**Why.** Neither field is specific to a clinic or program, so one pair covers the Student and Employee Health clinic (every provider) and Kids First locations (treatment team). Accepted limit: the person field is not tied to one location.

**Rejected.** Two yes/no fields that must both be true. A Kids First specific person field.

## 2026-12-14: `clinical_profile_disable_query` is the record of a provider's request for no profile (UAMS-Web/aether-clinical#187)

**Decision.** The existing switch records the request and is relabelled to say so (UAMS-Web/aether-people#341). `profile_page_query` is left alone. The eligibility rules already make a person with the switch on ineligible.

**Why.** The switch already does what the request needs on every eligibility path.

**Rejected.** A separate request field with a date and reason.

## 2026-12-14: The `statamic/cms` floor is `^6.43.2` (UAMS-Web/aether-clinical#195)

**Decision.** `composer.json` requires `statamic/cms` `^6.43.2`, as every repository now does.

**Why.** `uams-web/patches-statamic-cms` pins an exact 6.43 release and the version in use is on that line or later, so the older releases the constraint allowed were not tested.

## 2026-12-17: A mobile unit is an ordinary location with a `mobile-unit` term and one stored service-area list (UAMS-Web/aether-clinical#230)

**Decision.** A mobile unit stays a location: its address and map pin stay stored but are not shown anywhere the add-on shows them, and the `mobile-unit` term of `location_types` marks it. Its service areas, up to 20, live once in a new `service_areas` list on the location, read by the profile, the `areaServed` structured data and the Business Profile sync. Get Directions is not offered for it. Phone, email and the other contact information stay shown. Whether the address is stored for a mobile unit at all is priced on `UAMS-Web/aether-clinical#231` and not decided. The sync gets service-area support, with the address hidden, once, in `uams-web/aether-listings-management`, and none in the WordPress plugin. Both current units stay excluded from Business Profile until then.

**Why.** Each fact is stored once and has several readers. The stored list is the only fact with no home today, and the sync's long-term home is the add-on (`UAMS-Web/uams-statamic#418`). Both live profiles carry one real street address, have variable hours on, and keep their schedule in an external calendar.

**Rejected.** A mobile location type that swaps the address block for a stops schedule: a second blueprint shape every address reader must branch on, and it discards an address both profiles hold. A home base plus a dated stops list: a second copy of a schedule that already lives in a calendar, to be revisited when the add-on becomes the source of truth for where a unit is or a third unit appears. Copy only with no stored list: the service areas would live in sync configuration and in profile prose.

**Companion.** `UAMS-Web/aether-clinical#230`, with the follow-ups `UAMS-Web/aether-clinical#231`, `UAMS-Web/aether-clinical#232`, `UAMS-Web/aether-listings-management#329` and `UAMS-Web/uams-statamic#2119`.

## 2026-12-18: A location stores the Press Ganey record `id`, and the ratings call takes its `code` (UAMS-Web/aether-clinical#262)

**Decision.** `press_ganey_id` keeps holding the locations-directory record `id`. The ratings job looks up that record's `code` in the directory and passes it as `locationId`. A record with no `code` gets no rating.

**Why.** Of the 110 records with a `code`, the ratings call accepted 7 by `code`, 1 of them also by `id`, and none by `id` alone. Keeping the `id` leaves every value already entered valid. The `id` is unique across all 243 records and the `code` across the 110 that hold one.

**Rejected.** Storing the `code`: it saves a directory read, but every entered value would have to be re-entered, and a record with no `code` could not be given one.

**Companion.** `UAMS-Web/aether-clinical#262`, with the build in `UAMS-Web/aether-clinical#135`.

## 2026-12-26: A standalone location names the building that is the same place (UAMS-Web/aether-clinical#339)

**Decision.** The link is stored on the clinical location, in an optional `coterminous_facility` field limited to one `building` entry, with `resolved_coterminous_facility_id` as its computed. Each entry supplies its own facts: the location supplies the public name, address, hours, phone and web page, and the building supplies entrances, map points and floor plans. A linked location's entrance point is the building's main entrance, then the building's map point, then the location's own pin.

**Why.** Wayfinding needs building entries for their entrances and clinical locations for finding clinics. Without the link each of these places is listed twice, with a name, address and map point kept in two entries that can disagree.

**Rejected.** A field on the building: it adds a second direction to keep in step, and a building could claim a location that sits in another one. Keeping both sets of facts in both entries: they can disagree. Reusing `facility` for the link: `aether-campus` reads `facility` to list the locations contained in a building, so naming the building there would record the hospital as a tenant of itself.

**Companion.** `UAMS-Web/aether-clinical#339`, with the build in `UAMS-Web/aether-clinical#341`.

## 2026-12-30: A location that is not open and not accepting appointments hides its booking details everywhere (UAMS-Web/aether-clinical#430)

**Decision.** While a location's opening date is ahead and it is not accepting appointments, the appointment number and the text on setting up an appointment are hidden on the profile, on location cards and in location tables. The general number stays and takes over the Call links. Everything comes back on the opening date.

**Why.** One rule applies everywhere, and an editor fills the fields in once.

**Rejected.** Hiding them on the location's own page only, because cards and tables would still show the number. Leaving the page as it is, because it can contradict its own notice.

**Companion.** [UAMS-Web/aether-clinical#430](https://github.com/UAMS-Web/aether-clinical/issues/430); built in UAMS-Web/aether-clinical#431.

## 2026-12-30: A provider with no location taking bookings yet is offered no appointment (UAMS-Web/aether-clinical#433)

**Decision.** While every location listed on a provider's profile is not open and not accepting appointments, the profile shows no appointment action and no appointment section. Both come back on the opening date. A provider with a location that is open or accepting is not affected.

**Why.** It matches the rule for the location's own booking details (UAMS-Web/aether-clinical#430), so the two pages do not contradict each other.

**Rejected.** Leaving the profile as it is, because it contradicts the location's page. Keeping the section with the opening date in it, because it is more work and needs new copy.

**Companion.** [UAMS-Web/aether-clinical#433](https://github.com/UAMS-Web/aether-clinical/issues/433); built in UAMS-Web/aether-clinical#435.

## 2027-01-02: A removal rule hides a provider's conditions and treatments too (UAMS-Web/aether-clinical#653)

**Decision.** A "Remove Medical Ontology" rule that matches a provider hides the conditions, the treatments and the areas of expertise on the provider's page. This replaces the first point of the site's decision on UAMS-Web/uams-statamic-archive#1687, which hid the areas of expertise alone. Its other points stand: only the page reads the rules, and a rule's region matches any of the provider's regions.

**Why.** It is what the WordPress page does. The earlier reason was that conditions and treatments had no addresses, so there was no link to remove. They keep public pages through launch (UAMS-Web/uams-statamic#2995), so that reason is gone. A location page already hides all three (UAMS-Web/aether-clinical#643).

**Rejected.** Keeping the two lists on the page, because it prints content the WordPress page does not. Hiding them only while their collections have a route, because the same rule would then act differently from site to site.

**Companion.** [UAMS-Web/aether-clinical#653](https://github.com/UAMS-Web/aether-clinical/issues/653).
