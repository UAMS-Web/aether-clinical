Everything the add-on exposes to a host: configuration files, Antlers tags and modifiers, routes, page builder blocks, validation messages and commands.

## Configuration

Besides its own settings, below, the add-on merges three configuration files into the host's config under their own keys, `find_a_doc_api`, `clinical_provider_profile` and `press_ganey`. A host overrides a value through the environment variable named below, or by setting the key in its own config file of the same name. The merge is by top-level key only: a host that sets `paths`, for example, replaces every shipped path, so it has to restate the ones it keeps.

### `aether-clinical`

The add-on's own settings. Publish the file with `php artisan vendor:publish --tag=aether-clinical-config` to change one.

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `expertise_section_pages` | boolean | `false` | Gives each section of an area of expertise a page of its own (see Routes). Off, an area is one page: the section addresses answer 404, no menu or link points at them, search holds no section results, and the area page's **View the Full List** link under its four resource cards leads to the clinical resources list filtered to the area (`?expertise=<slug>`) instead of to a section page; it is left out where that list has no published page. The `*_fpage_*` fields that only serve section pages still show in the Control Panel and keep their values. After changing the setting, update the search indexes (`php please search:update`). |
| `provider_card_cache_days` | integer | `30` | How long the stored HTML of a provider card is kept. `0` stores none. See Stored provider cards. |

### `find_a_doc_api`

The read-only JSON API behind the UAMS Health app. Only providers eligible for a clinical profile and currently searchable are exposed, through an explicit allow-list of fields. A person marked "Editors Only" is left out.

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `version` | string | `v1` | The payload contract version. It changes only for a breaking shape change. |
| `index_cache_ttl` | seconds, `0` to disable | `300` (`FIND_A_DOC_API_INDEX_CACHE_TTL`) | How long the eligible-provider index is cached. Entry edits appear after at most this long. |
| `rate_limit_per_minute` | integer | `60` (`FIND_A_DOC_API_RATE_LIMIT`) | The per-minute request cap on every endpoint. |

### `clinical_provider_profile`

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `base` | list of rules | see the file | Every rule must pass. |
| `paths` | named lists of rules | `appointments_and_locations`, `location_qualification`, `clinical_credentials` | At least one path must pass; within a path every rule must pass. |
| `location_date_refresh.enabled` | boolean | `true` (`PROVIDER_LOCATION_DATE_REFRESH_ENABLED`) | Runs the scheduled job that re-indexes people linked to a location whose date has passed. |
| `location_date_refresh.cron` | cron expression | `*/15 * * * *` (`PROVIDER_LOCATION_DATE_REFRESH_CRON`) | When the job runs, read in `statamic.system.display_timezone`. |

### `press_ganey`

The credential the read-only `press-ganey:map-identifiers` command exchanges for a Press Ganey access token. Set both values in the environment that runs the command; with either empty, the command reports that and calls nothing.

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `app_id` | string | none (`PRESS_GANEY_APP_ID`) | The Application ID. |
| `app_secret` | string | none (`PRESS_GANEY_APP_SECRET`) | The Application Secret. It is never printed, logged or placed in a message. |

A rule names a `field` of the `person` blueprint and an `operator`: `equals`, `not_equals`, `not_empty`, `contains_any`, `has_published_entry`, `has_replicator_row` or `has_qualifying_location`. `has_replicator_row` passes when the field holds at least one enabled row of the set named by `set` with a value in every sub-field listed in `filled`. A rule may carry an `unless` rule, and when that one passes the rule it is on passes too. The shipped `trainee_type` rule uses both, so a fellow with a faculty appointment (a `faculty_role_title` row with a title and a department) can have a profile. `has_qualifying_location` passes when a linked published location is set to every provider, or is set to treatment team members and the person's `team_field` switch (`treatment_team_query`) is on. For both location operators, `has_published_entry` and `has_qualifying_location`, a draft or future-dated entry does not count, and neither does one marked "Editors Only". Turning "Editors Only" on or off on a location updates the people linked to it when the location is saved.

```php
// config/clinical_provider_profile.php
'location_date_refresh' => [
    'enabled' => true,
    'cron' => '*/15 * * * *',
],
```

## Areas of Expertise search

The archive at `clinical_expertise/index` lists the top-level areas, by title, 15 to a page. A card shows a description over 160 characters as its first 23 words. The page keeps its own header, such as the Graphic one, and `expertise_archive_headline` replaces the page's title in it when set; on a page with no header the list prints that heading itself. An area inside another area is not listed until a search finds it, and then its card names the area it is part of. The `top_level_expertise_unless_searched` query scope applies this.

The search box on the Areas of Expertise archive lists an area when the words typed are part of any of these, in any letter case:

- The area's own title or one of its alternate names.
- The title or an alternate name of a condition or treatment linked to the area.

An area, condition or treatment that is switched off for search is not matched by its own name. An area switched off for search still appears for a condition or treatment linked to it.

A request loads the areas on its page and, for a search, the areas its results are part of. Which areas are inside another one comes from the collection's tree ([#514](https://github.com/UAMS-Web/aether-clinical/issues/514)), and the matching from the Stache's indexes; see [What one request loads](#what-one-request-loads).

## Condition and treatment pages

A condition has a page at `/condition/{slug}/` and a treatment at `/treatment/{slug}/`, as on uamshealth.com, while the collection has a route. The switch is the route: with it an entry has an address, and without it the entry has none. The site's collection settings for `clinical_conditions` and `clinical_services` need both the `route` and the `template`, `clinical_conditions/show` or `clinical_services/show`. An unpublished entry answers 404.

Each page prints, in this order and only where the entry has something for it: the alternate names, the page's content, the four newest clinical resources (with a link to the filtered resources list when there are more), the related treatments (on a condition) or conditions (on a treatment), the providers and locations with their filters, the areas of expertise, and the appointment section.

The video, call to action bars, clinical trials and podcast of the WordPress page are not printed yet.

## MedlinePlus text on a condition or treatment page

The partial `find_a_doc/medlineplus` prints the text MedlinePlus Connect gives for an entry's `medline_code_type` and `medline_code_id`, with the credit WordPress prints (from the release after v0.28.0). An entry with the type `none` or no code makes no request.

The server asks the service, never the visitor's browser, and only after the page has been sent, so the first view of a code prints no text. The answer is kept in the application cache and asked for again once it is a day old. When the service fails, the last good answer stays, and the next request waits ten minutes. The partial is outside the static cache. Clearing the application cache drops the kept answers.

## MedlinePlus code of a condition or treatment

A clinical condition and a clinical service hold `medline_code_type` (`none`, the default, `icd`, `ndc` or `lonic`, which is LOINC) and `medline_code_id`, the two values WordPress holds under the same names (from the release after v0.28.0).

## Old condition and treatment addresses

WordPress had a page for each condition and treatment, at `/condition/{slug}` and `/treatment/{slug}`. The add-on answers those addresses with a `301`, on the sites the `clinical_conditions` and `clinical_services` collections are on. The slug is the one in the entry's `original_wordpress_url`, or the entry's own slug when it has none.

| Address | Leads to |
| --- | --- |
| A published entry with a published area of expertise | The first published area it lists |
| An entry with none, or an unpublished entry | The Areas of Expertise list page |
| `/condition`, `/treatment` | The list page |
| A slug no entry has | Nothing: a 404 |

It acts only on a request that would otherwise be a 404, so a live page at the address wins, and so does a redirect rule an editor adds for it in the Control Panel. The target carries `utm_source`, `utm_medium`, `utm_campaign`, `utm_content` and, for one entry, `utm_specs`. Without a published list page the address stays a 404. Letter case is ignored. Where two entries hold the same old address, a published one answers, and then the first by slug. A page cache keeps no 404 for an address the add-on redirects, so a redirect rule written later takes effect on the next request.

## Old list addresses

WordPress's Find-a-Doc lists named their filters differently. A list address with one of those names is answered with a `301` to the same path under the names the list reads, so a saved or shared address keeps its selection. It acts on an address whose last segment is `provider`, `location` or `clinical-resource`.

| List | WordPress name to the name here |
| --- | --- |
| Providers | `_alpha` to `alpha`, `_primary_care` to `primary_care`, `_physician_areas_of_expertise` to `expertise`, `_conditions` to `conditions`, `_treatments_procedures` to `treatments`, `_patient_types` to `patient_types`, `_physician_gender` to `gender`, `_physician_language` to `language`, `_locations` to `location`, `_provider_region` to `region` |
| Locations | `_location_type` to `type`, `_location_region` to `region`, `_location_aoe` to `expertise` |
| Resources | `_resource_provider` to `provider`, `_resource_locations` to `location`, `_resource_type` to `type`, `_resource_aoe` to `expertise`, `_resource_conditions` to `condition`, `_resource_treatments` to `treatment` |

`_paged` becomes `page` on all three, and `_sort` and `_per_page` are dropped. Several values joined by commas become several values. A WordPress post id is looked up in the `wordpress_source` an imported entry holds and becomes the entry's slug, and a resource list's provider value (`last-first-middle`) becomes the slug of the person with that title. A value that names nothing here is dropped, so the list shows more and never an error. Every other parameter is kept.

## Antlers tags and modifiers

| Handle | Kind | What it does |
| --- | --- | --- |
| `location_regular_hours` | tag | Renders a location's regular hours, one line to a day, Sunday first. Where two rules name the same day, the later rule wins. It prints nothing when no day resolves. Takes `regular_hours`; `mode="telemedicine"` for the telemedicine hours in place of the in-person ones; and `typical` for the heading "Typical Hours" in place of "Hours". |
| `location_regular_hours:always_open` | tag | Whether every day of the week is open around the clock. Takes `regular_hours`. |
| `location_modified_hours_notice` | tag | Renders the notice for active modified hours, including closures from the Find a Doc Settings global. Takes `special_hours`. |
| `location_modified_hours_notice:card` | tag | The sentence a location card shows for a temporary change of the location's own hours that has started or starts within 30 days, or nothing. Takes `special_hours`. |
| `clinical_location_facets` | tag | For the locations list's filter column: counts per location type and region, the chosen values, the areas of expertise that have a listed location, and the chosen filters with the address that removes each. Takes `url`. |
| `clinical_resource_filter:provider_name` | tag | Names the provider the clinical resources archive is filtered to, for the notice above the results. Empty when no provider is requested, the slug names nobody, or that person is unpublished. |
| `clinical_resource_facets` | tag | For the resources list's filter column: each resource type with its count, the providers, locations, areas of expertise, conditions and treatments that a listed resource has, and the chosen filters with the address that removes each. Takes `url`. |
| `clinical_provider_facets` | tag | For the provider list's filter form: the number beside each checkbox, the options no listed provider has, the letters last names start with, and the chosen filters with the address that removes each. |
| `clinical_location_providers` | tag | For the provider cards on a location's profile: the listed providers in order of last name as `providers`, and how many as `total`. Takes the stored `physician_locations` ids as `providers`. It leaves out a person who is not on the provider list or has no display name. |
| `clinical_resource_facets:locations`, `clinical_resource_facets:expertise` | tag | The `slug` and `title` of the published locations or areas of expertise, in title order, for the archive's facets. |
| `clinical_entry_options` | tag | The `slug`, `title` and `alternate_name` of one collection's entries, for a filter list, without loading them. Takes `from`, `site` and `hide_editors_only`. |
| `location_opening:ahead`, `location_opening:booking_closed` | tag | Whether the location in scope is announced for a later date, and whether its booking details are hidden until then. |
| `location_parking_points` | tag | The clinic and its parking area, as the numbered points of the map on a location profile, each with its directions link. Takes `name`. Empty without a parking map. |
| `drug_nodes` | tag | The chosen `drugs` terms as schema.org `Drug` nodes; see Drug fields. |
| `fad_chosen:<field>` | tag | The ids an editor chose in a field of a Find-a-Doc block, comma separated, including entries that cannot be shown. Empty only when nothing was chosen. |
| `fad_name:<kind>` | tag | The configured name of a kind of item, or the `fallback` text; see Item names. |
| `fad_section_pages` | tag | Whether `expertise_section_pages` is on. |
| `ap_style_time` | modifier | Formats a time in AP style. |
| `deferred_entries` | modifier | Passes a list of entries on so that a loop with `scope` works out only the fields the template reads: `{{ $locations = clinical_locations \| deferred_entries }}`. |
| `clinical_provider_eligible` | modifier | Filters a list of `people` entries to those eligible for a clinical profile, currently searchable, and not marked "Editors Only". |
| `without_editors_only` | modifier | Filters a list of related entries to those not marked "Editors Only". `without_editors_only:title` also puts them in title order, and `without_editors_only:name` puts people in order of last name and then first name. |
| `provider_regions` | modifier | The region slugs of the listed providers who have a card, with spaces between them, for the "Any Region" filter. |
| `without_hidden_spotlights` | modifier | Filters a list of clinical resources to those that are not the Provider Spotlight of a provider without a public profile page. `without_hidden_spotlights:newest` also puts the list newest first. |
| `hide_editors_only_spotlights` | query scope | Names in a collection tag's `query_scope` to leave those spotlights out of a resource listing. The add-on also appends it to `aether-search.always_scope`, so search results and suggestions leave them out. |
| `clinical_titles_carried` | modifier | The distinct `clinical_specializations` entry ids a list of providers carries, in first-seen order. |

A Provider Spotlight is public only while its featured provider has a public profile page: eligible for a clinical profile, published, at full visibility, and neither "Editors Only" nor password-protected. Otherwise a visitor is redirected, and the spotlight is left out of listings, search and the sitemap. It stays editable in the Control Panel, where a notice says why.

## Routes

| Route | What it serves |
| --- | --- |
| `provider/{slug}` on `health` | The clinical provider profile, registered as the `provider` lens of `aether-people` with the `label` "Clinical provider profile", which the **Public pages** field of a person's entry shows. A host's `people_lenses.lenses.provider` entry wins over it. |
| `/{entry}/{section}` | Only with `expertise_section_pages` on. One relationship-derived section of an area of expertise: `providers`, `locations`, `specialties`, `related` or `resources`. |
| `GET /api/v1/find-a-doc/providers` | The eligible providers. |
| `GET /api/v1/find-a-doc/providers/{provider}` | One provider. `{provider}` is the `people` entry's ID, not its slug. |

## Text of an area of expertise

An area of expertise page prints the entry's `content` field, with no block section or block heading. Its `page_builder` field is kept for a later main page and is not printed. A `landing_page` or `basic_page` entry in the collection still prints its `page_builder` blocks.

## Areas within an area of expertise

An area of expertise with child areas lists every published one as a card under an "Areas Within" heading on its page, and on its Sub-specialties section page where section pages are on.

Its related providers and locations are cards: the locations in title order, and the providers in order of last name and then first name. Every provider is on the page; with the site's script, a list longer than one row shows its first row and a **Load All** button, as on a clinical resource page. A provider with no display name has no card on either page. Related conditions and treatments are a centered row of names in title order, on both pages, each a button when the entry has a page of its own. An area of expertise page has a note under each heading, and a clinical resource page has one only when Find-a-Doc Settings gives it.

## Updating the lists in place

On the provider, locations and resources lists, choosing **Apply**, **Sort**, **Search**, **Reset**, a chosen filter's remove link or a page link updates the list without a page load. The script asks for the address the form or link leads to and copies the filter form and the results from the answer, so the server and the addresses are the same with or without it, and no inline code is added.

- The address changes with the list, and the browser's Back and Forward buttons show the earlier and later lists.
- Focus stays on the control used. After a page link, or when the control used is gone, it moves to the results. The result count is announced.
- While a list loads, the results are dimmed and read "Loading results". Of several choices made quickly, only the last is shown.
- A request that fails, or takes more than 60 seconds, opens the address as an ordinary page load. With JavaScript off, every choice is a page load.
- The list dispatches an `aether-clinical:list-updated` event, whose `detail.url` is the address shown, for the site's own scripts.
- The script is published to `public/vendor/aether-clinical/frontend/list-updates.js` with the add-on's other public files (`php artisan vendor:publish --tag=aether-clinical`).

## Stored provider cards

The HTML of each provider card is stored in the site's default cache, one for each provider and form of the card, and read by every page that shows it. Which providers a page lists is decided on each request, never from the store.

A card is rendered again, with nothing to clear, when the stored values of the person, of an assigned location, or of a linked specialization or area of expertise change, and so does a change to the site or the add-on version. With no stored card the page prints the same HTML, only slower.

Some of what a card prints is worked out from somewhere else: a degree or credential term, a parent location or facility, a global setting. Saving or deleting one of those in the site leaves every stored card unused. A change that reaches the files with no save (a deploy, or an import that saves quietly), or a template the site overrides, leaves the old text in a card until the command below runs or `provider_card_cache_days` runs out. A person or location that is unpublished, dated ahead or "Editors Only" is never shown from the store.

In a provider list, a stored card is printed without building the person, through the `provider_card_list` tag.

Fill the store in the deploy steps and after an import, so the first visitor of a page does not render its cards:

```bash
php artisan clinical:warm-provider-cards
```

The command first leaves every stored card unused, then stores the cards again, once for each site that has a page listing providers. To resume an interrupted run, add `--keep`, so a card already stored is not rendered again. `--offset` and `--limit` do the providers in parts; a run that skips providers keeps what is stored. `php artisan cache:clear` empties the store; run the command after it.

## Provider list

The provider list (`/providers`) shows its filters beside the results, ten providers to a page, one row each: the portrait, the name, the clinical title, the short biography (or the first 30 words of the full one), a **Full Profile** button and the provider's locations. It filters on the server, and its address holds the choices, so a filtered list can be saved or shared.

| Parameter | Filter | Values |
| --- | --- | --- |
| `q` | Search by name | Part of a name |
| `alpha` | Last name starts with | A letter |
| `primary_care` | Primary care | `yes` |
| `accepting_patients` | New patients | `yes`. A provider whose appointment mode is `workflow_referred` or `not_bookable` is not matched or counted |
| `expertise`, `conditions`, `treatments`, `location` | The related entry | An entry slug |
| `patient_types`, `gender`, `language`, `region` | Checkboxes, any of which may match | Slugs, `female`, `male` or `other`, and language codes |
| `sort` | Sort by | `name-asc` (the default) or `name-desc`, by last name |

Each checkbox shows how many providers it would list with the other filters as they are. An option that no listed provider has is left out of the lists. **Accepting new patients** lists only the providers whose **Is the person accepting new patients?** answer is Yes. Patient ratings are not shown.

The list sends none of the site's provider directory analytics events, which come from a script that filtered the old list in the browser.

### What one request loads

A request to the provider list loads the people on its page and nobody else. The filters, their numbers and the order come from the Stache's indexes ([#498](https://github.com/UAMS-Web/aether-clinical/issues/498)).

Statamic builds an index from every person the first time a query needs it, which takes minutes with thousands of people. When `statamic:stache:warm` or `statamic:stache:refresh` starts, the add-on names the indexes that the provider, location, area of expertise and clinical resource lists read, so the command builds them. **Run one of the two after each deployment and on a new server, before the first visitor.** After `statamic:stache:clear` alone, the first visitor to a list waits for the build.

The names are in [`src/Support/ListIndexes.php`](https://github.com/UAMS-Web/aether-clinical/blob/main/src/Support/ListIndexes.php). A list that starts to read another index needs it added there, and a test fails until it is.

## Page builder blocks

Registered in the `uams_health` group: `uamsweb_block_fad_expertise` (Areas of Expertise), `uamsweb_block_fad_clinical_resources` (Clinical Resources), `uamsweb_block_fad_locations` (Locations) and `uamsweb_block_fad_providers` (Providers).

Each field under **Filtering** on the four Find-a-Doc blocks narrows the list. The Providers block lists its people in order of last name and then first name. Entries picked by name (the block's own collection field) are always listed, a filter holds any of its values, and an entry must pass every filter that is set. A block with no choice lists everything. A block whose choices select nothing, or name only entries that are unpublished, deleted or not allowed to show, prints nothing at all, not even its heading, as the WordPress blocks do. A filter entry that is unpublished still counts, by the entries linked to it. The Areas of Expertise block filters by **Locations** and **Regions**, both read from each area's related locations. A location's region is the one that applies to it, which it can take from its parent or its building, on this block and on the Providers block too. The Clinical Resources block filters by **Areas of Expertise**, **Locations** and **Providers**, read from each resource's related items. The Locations and Providers blocks also filter by the two **Special Interest** fields. With a filter set, those two blocks list areas alphabetically and resources newest first, leaving out any that is Editors Only; with only picked entries they keep their earlier order.

The Locations and Providers blocks list what their editor chose, the way the WordPress Find-a-Doc blocks do, in both layouts. The entries picked by name (**Locations** on the Locations block, **Providers** on the Providers block) are always listed. The other choices are filters: the Locations block filters by location types, regions, areas of expertise and special interests, and the Providers block by locations, regions, areas of expertise, special interests and people groups. A filter holds any of its values, and a listed entry passes every filter that is set, so a block with two regions and one location type lists the locations of that type in either region. The filtered entries are added to the picked ones. A block with no choice lists every published entry that is not Editors Only, as before, and a block whose filters match nothing lists only its picked entries, or prints nothing when it has none that can be shown. A listed entry still has to be published and not Editors Only, and a provider still has to be eligible and searchable. On the Providers block the recognition list filter narrows the whole list, picked providers included. The `fad_block_choices` query scope applies the choices, which the `fad_chosen` tag reads from the block.

A provider card in the Providers block names no locations, as on Find-a-Doc's pages. The cards in the provider list page keep them.

The Providers block has a **Layout** field in its Display Settings with two options, `Cards` (the default) and `Table`. `Table` lists the same providers as a two-column table, Name and Title, one row per provider, with the name linking to the provider. In both layouts, on the `health` site a provider links to their clinical profile (`/health/provider/{slug}`), as in the provider directory; on a site without that lens the link goes to the person's own page. The table is named by the block heading, which is read aloud by screen readers and not repeated on screen. The field is shown only while **Enable reader filtering** is off, and a block with filtering on always renders cards. A block saved before the field existed has no value and renders cards.

With `Table` selected, **Paginate the table** (off by default) shows the table a page at a time, and **Rows per page** (a whole number of at least 1, default 12) sets the page size. Every row is in the page's HTML whatever the page size, so search engines and readers without scripting get the whole table, and the page controls (Previous, Next and a numbered button per page, in a labeled `nav`) appear only once the page's script runs. Changing page does not reload the page, the current page is marked with `aria-current="page"`, and a polite status message announces the visible range, for example "Showing 13 to 24 of 340". Two paginated blocks on one page change page independently. The script carries the page's CSP nonce, so a Content Security Policy that allows scripts with that nonce allows it.

The Locations block has the same **Layout** field (`Cards`, the default, or `Table`) and the same **Paginate the table** and **Rows per page** fields, with the same behavior as the Providers block's. `Table` lists every published location that is not Editors Only, in title order, with a **Name** column linking to the location and the columns picked in **Table columns**: **General Information Phone Number**, **Appointments Phone Number** and **Fax**, with the first two selected by default. A phone number is a dialable link, formatted as on the location's own page, and when a location shares one number for both purposes (the Arkansas Children's switch) that number fills both phone columns. The fax number is plain text followed by its purpose, Referrals Fax or Records Fax, as on the location's page. A location with no value for a column has an empty cell. A block saved before these fields existed has no value and renders cards. The Arkansas Children's primary and specialty care appointment numbers are not shown, because the location's own page does not show them.

A card in the Locations block is centered under an `h3` heading. What it prints is on [every location card](#cards-and-headings-that-follow-wordpress).

With **Enable reader filtering** on (off by default), the Locations block shows a **Location Type** and a **Region** menu above its cards, the two of the choices the locations archive offers. Choosing a value narrows the cards in the browser without reloading the page, only values a listed location carries are offered, and a message with a reset button shows when nothing matches. A child location that inherits its address is filtered by its parent's region. The block lists every location it selects, whether the switch is on or off, and a region chosen in the block selects a location by the region its card shows, including one it takes from its parent or its building. Where the building has no region, the location's own counts. With the switch on, the block always renders cards: the **Layout** field shows only while filtering is off. The host supplies the `fadFilter` Alpine component, as it does for the Providers block. Without JavaScript the full list shows.

The Area of Expertise list in the reader filtering of the Providers block, and in the provider list's filters, shows an area's first alternate name in parentheses after its title, for example "Digestive Health (Gastroenterology)". The name is the first filled-in row of the area's **Alternate Names for This Area of Expertise** field. An area with none shows its title alone. Only these lists change: the area's own page title and heading stay as entered.

## Location fields read by other add-ons

A `clinical_locations` entry carries a `service_areas` grid: the places a mobile unit serves, such as a city, a county or a ZIP code, up to 20 rows, in the order they are entered. Each row has three columns: `name` (required text), `place_id` (text, may be empty: the Google place ID, which Business Profile requires beside each place) and `place_id_checked` (a date, may be empty: when the ID was last confirmed). The Business Profile sync reads `name` and `place_id`; the structured data reads `name`; the profile prints names only and never a place ID. A plain text entry saved before the grid existed still reads as a row with that name and no ID on the profile. The field shows in the Control Panel only when the location carries the `mobile-unit` term of the `location_types` taxonomy, and the stored list is kept if the term is removed later. A twenty-first entry fails validation. The location profile shows the list as a "Serves" section when it has an entry, and shows nothing otherwise. The handle is the one the structured data and the Business Profile sync read, so renaming it breaks both. The single-term `regions` field is separate and stays the region used for filtering.

A location whose hours vary or follow an irregular schedule (`hours_variable_query` is Yes) is asked a second question, `hours_calendar_query`: whether its in-person hours are represented on a calendar. With No, the `variable_hours_description` field shows, as before. With Yes, `hours_calendar_id` shows instead, a required LiveWhale calendar ID with the same meaning as the ID of the LiveWhale calendar block, and the description is hidden. The profile then shows the calendar widget in a Schedule section headed with the location's name, below the About section, and shows no Hours section; a Yes with no calendar ID shows neither the Schedule section nor the description. A location saved before the question existed has no answer, and keeps showing its description.

A standalone location (`facility_query` is not Yes) that takes up a whole building can name that building in `coterminous_facility`, labeled "Coterminous Building": one `building` entry of `points_of_interest`, meaning the location and the building are the same place. The field is shown under the same parent-override condition as `facility`, so a child location that does not override the facility group inherits its parent's link, and the add-on registers a `resolved_coterminous_facility_id` computed on `clinical_locations` that returns the linked building's ID, or nothing when there is no link. A location contained within a larger facility ignores any stored value, and a linked location is not listed among the building's contained locations, because that list reads `facility`. The profile map and `resolved_map` use the linked building's main entrance, then the building's own map point, then the location's own pin; the location still supplies its own name, address, hours, phone and web page.

Where `uams-web/aether-campus-wayfinding` is installed, this add-on registers the published `clinical_locations` of the current site with it as a source of places, named `clinical-locations`. Without that add-on nothing is registered and nothing changes. A location is listed by its name and its page address. With a wayfinding release that takes search words, a search also finds it by its `generic_name`, its `alternate_name` texts that are not turned off, and the names of the treatments its page lists; an older release lists it without them. An "Editors Only" location and an unpublished one are not listed. Each place carries the point a route leads to: a standalone location's own map pin, or its linked building's main entrance when `coterminous_facility` names one (then the building's own map point, then the location's pin); a location contained within a building has no pin of its own, so it carries that building's main entrance, then the building's map point. A mobile unit, and a location with no building and no pin, are listed with no point. The location that names a building through `coterminous_facility` passes that building's ID, so wayfinding lists the two once; a child location that only inherits the link passes none.

A location carrying the `mobile-unit` term of `location_types` is a mobile unit, and the add-on registers an `is_mobile_unit` computed on `clinical_locations` for it. A mobile unit shows no address and no Get Directions button on its profile, on the directory card, in a provider's primary-location block and in a provider card's location line; its name, phone, email, hours and other contact information still show. The address, map pin and region fields stay stored and required, so the region is still filled from the pin.

The Get Directions link on a location's profile and directory card goes to the location's stored map coordinates when it has them, through the `directions_url` tag of the `aether-map-embeds` add-on, which is a required add-on. The link is Google's universal directions URL, so it works without JavaScript; the add-on's script then opens the native maps app on Android and Apple Maps on iPhone and iPad. A location with no coordinates keeps the link built from its address, and a location with neither coordinates nor address, and a mobile unit, shows no link.

## Appointment mode

**How Patients Get an Appointment** (`appointment_mode`) and **Appointment Note** (`appointment_note`) are on a person's Clinical Role tab, under Clinical Provider Details. The mode is optional, and the note shows in the Control Panel only for the last two modes.

| Mode | Appointment section on the profile |
| --- | --- |
| Empty | As the appointment questions decide |
| `direct_booking` | The wording for a provider who needs no referral |
| `referral_required` | The wording for a provider who needs a referral |
| `workflow_referred` | The note only, with no booking link or phone line; no section when the note is empty |
| `not_bookable` | The note only, with no booking link or phone line; no section when the note is empty |

`direct_booking` and `referral_required` replace the answer to "Is a referral required?" and nothing else: whether the provider accepts new patients still comes from that question. With `workflow_referred` or `not_bookable`, the profile has no Make an Appointment button and no "Accepting New Patients" row, a provider spotlight shows Learn More, and the Find a Doc API reports `accepting_new_patients` and `referral_required` as false. The mode does not change who has a provider profile or who is listed.

## Profile action bar

A provider profile and a location profile each show one row of the main actions near the top, filled from the entry's own fields. An action with no data is left out, and a row with no actions is not rendered at all.

| Action | Location profile | Provider profile |
| --- | --- | --- |
| Make an Appointment | not shown | jumps to the first appointment section, when the provider is eligible for appointments and [a listed location takes bookings](#locations-that-have-not-opened-yet) |
| Call | the location's number: `shared_phone` when the shared number is on, then `phone_appointment_new` where patients can schedule and the location says it has a separate number, then `phone`; `phone_appointment_new` is skipped while the location [is not open and not accepting appointments](#locations-that-have-not-opened-yet) | the same number from the provider's first listed location that is not "Editors Only" |
| Get Directions | the location's stored coordinates, or its resolved address when it has none | the same location's |
| Parking Instructions | when the page has a Parking Information section | not shown |

A mobile unit has no Get Directions action. On a location profile the row replaces the Get Directions and Parking Instructions buttons that sat below the address. On a provider profile it sits above the primary location and the appointment section, neither of which it replaces. Each action's accessible name starts with its visible text and names the provider or the location.

## Provider profile sections

A provider profile shows its areas of expertise and its locations as cards: an area with its image and description, a location with its address and phone number. The first location listed is labeled "Primary Location", and a card names the parent of its area or location, both inside the card's heading as on WordPress. Once at least two sections have content, the page lists them under "On this page", as the area of expertise and location pages do. An area of expertise or a location marked Editors Only is not shown.

The Overview box stands after the primary location and before "On this page", with the rows WordPress prints ([#633](https://github.com/UAMS-Web/aether-clinical/issues/633)). A row with no answer is left out, and a box with no rows is not printed.

| Row | Prints |
| --- | --- |
| Area of Expertise, or Areas of Expertise | each area, linked; left out where a removal rule hides the provider's areas |
| Accepting New Patients | "Yes", "Yes (Referral Required)" or "No", for a provider who takes appointments |
| Provides Second Opinion | "Yes" |
| Patient Type, or Patient Types | each patient type |
| Language, or Languages | each language; a provider whose only language is English has the row for screen readers only |

The clinical focus prints inside the About section, beside the biography on a wide screen. The Credentials section has the headings "Professional Certifications" and "Associations". Specialties, primary care and whether a referral is needed are stored but have no line of their own on the page.

## UAMS Health Talk episodes on a provider profile

The add-on registers a `health_talk_episodes` computed on `people`: the UAMS Health Talk episodes the person is credited on, newest first. A provider profile lists them in its "UAMS Health Talk Podcast" section, each with its title, a link to its page and its date. Nothing in the section loads from another site.

An entry is listed when the site's `credited_content` computed returns it for that person and it is published, uses the `audio` blueprint, has the `uams-health-talk` term in `series`, and has a page to link to. The host application provides `credited_content`; without it, no episodes are listed. A provider with no episodes has no section, and turning off `health_talk_query` in the Find a Doc Settings global removes the section from every profile. `podcast_guest_name_uams_health_talk` does not affect the section.

## UAMS Health Talk episodes on an area of expertise page

The add-on registers a `health_talk_episodes` computed on `clinical_expertise`: the UAMS Health Talk episodes linked to the area, newest first. The area's page lists them in a "UAMS Health Talk Podcast" section, the first section after the page's content, each with its title, a link to its page and its date. The page's jump links list the section as "Podcast".

An episode is listed when its own `clinical_expertise` field links the area and it is published, is in `clinical_resources`, uses the `audio` blueprint, has the `uams-health-talk` term in `series`, and has a page to link to. The podcast sync does not fill in `clinical_expertise`, so an editor links each episode to its areas; a later sync leaves the links as they are. `podcast_topic_name_uams_health_talk` does not affect the section: it is a label of the RadioMD player, and episodes do not store their topics.

An area with no linked episodes has no section. Turning off `health_talk_query` in the Find a Doc Settings global removes the section from every area, as it does from every provider profile, and `health_talk_more_url` sets the "Listen to More Episodes" link of both.

## Locations list

The locations list shows its filters beside the results. On a phone the filters are closed and a **Filters** button opens them. Its heading is read by screen readers and not shown, so the page has no title banner.

| Query parameter | Narrows to |
| --- | --- |
| `q` | titles containing the text |
| `type`, `type[]` | locations of any of the location types |
| `region`, `region[]` | locations in any of the regions; a location inside a facility has the facility's, or its own where the facility has none |
| `expertise` | locations of the area of expertise, whether the location names the area or the area names the location |
| `sort` | `title_asc` (default) or `title_desc` |

All given filters must match. Each location type and region shows how many locations it has among those matching the other filters. The line above the results gives the range and the total, and each chosen filter has its own link that removes it.

A location with **Exclude this location from the primary location list?** (`hidden_query`) set to "Yes" is in neither the list nor its numbers, and is not among the clinics within its parent location. It keeps its page, and a Locations block, a provider's profile and the related locations of other pages still show it, as on WordPress.

Each card shows the image, the name (linked), the parent location, an alert for a closure or a temporary change of hours, the address, the phone number, and the **View Location** and **Get Directions** links. [Every location card](#cards-and-headings-that-follow-wordpress) prints the same.

A request loads the locations on its page and the parents those cards name. The filters, their numbers and the regions a location takes from its parent or its facility come from the Stache's indexes ([#513](https://github.com/UAMS-Web/aether-clinical/issues/513)), which a warm builds; see [What one request loads](#what-one-request-loads).

## Pictures in a resource article

The **Article Content** field of an article resource accepts pictures: the page builder's image set, with alignment, crop, caption, media credit and alternative text. It offers no other set. A picture whose file is missing is left out of the page. The picture is printed by the page builder's image template, which uses the site's `picture_with_alt` tag. Audio and video resources, and location descriptions, take no pictures.

## Body of a clinical resource page

The page prints its body as the WordPress page does:

- An infographic shows its description, the picture, then its transcript.
- A transcript is open, under a "Transcript" heading. With several video or audio segments, each transcript follows its own segment.
- A document resource lists its files under "Attachments", with an icon for each file's type. A file without a title shows its file name, and a file opens in a new tab.

## Resources list

The resources list shows its filters beside the results, as the locations list does, and lists 10 resources to a page. Its heading is read by screen readers and not shown, and the archive headline setting replaces the page's title there.

The page builder blocks of the page the list is on show between the introduction and the list. They show on the first page only, and not once any of the query parameters below other than `sort` is set.

| Query parameter | Narrows the list to resources |
| --- | --- |
| `q` | whose title contains the text |
| `type`, or `type[]` for several | of the type: `article`, `audio`, `document`, `infographic`, `provider_spotlight` or `video` |
| `provider` | that name the person, or that the person lists. A slug naming nobody with a public page is ignored |
| `location`, `expertise`, `condition`, `treatment` | related to the entry with that slug |

`sort` takes `newest` (the default), `oldest`, `title_asc` or `title_desc`. A row shows the image whether or not the resource's own page shows it as a cover, a description over 160 characters as its first 23 words, and up to three of each kind of related entry. The image is square beside the text and wide above it; a resource without a square image has its wide one cropped.

A request loads the resources on its page and the entries their rows name. The filters, their numbers and the spotlights hidden because their provider has no public profile come from the Stache's indexes ([#515](https://github.com/UAMS-Web/aether-clinical/issues/515)); see [What one request loads](#what-one-request-loads).

## Location profile layout

The page follows the WordPress location page: the same sections, elements and classes, edge to edge. It runs in this order:

1. The header: the name, the parent location, the closing and opening notices, restricted access, the address, the action buttons, the website link, the places a mobile unit serves, the contact information, the modified hours, the hours and the after-hours text. The photos are beside it. The hours are one line to a day, Sunday first, with closed days stated. The fax is labeled "Fax Number". The general number is labeled "General Information and Appointments" where patients can schedule and the location has no separate appointment number. A separate appointment number counts only where patients can schedule and the location says it has one (`phone_appointment_query`), and a returning-patient number only while `phone_appointment_return_query` is on. An Arkansas Children's location needs no `phone_appointment_query` answer; it lists its primary and specialty care numbers, where it has them, in place of the appointment number, and lists no fax or additional numbers.
2. The jump links and the location alert.
3. Closing Information, Opening Information, About, Prescription Information, Schedule, Parking Information, Appointment Information, what follows an appointment, Telemedicine Information (which carries the telemedicine hours) and interior wayfinding.
4. The patient portal.
5. Providers, conditions, treatments, areas of expertise, the clinics within the location, clinical resources, related locations and related news.

**The address**, here, on a location's card and for a provider's primary location, comes from the building a location is inside. Where that building has no street address, or the location names none, the location's own address is printed, whole. The building's name (its `name`, or its title where it has no name), the floor and the suite are printed whenever the location stores them, also when it is not marked as contained within a larger facility ([#596](https://github.com/UAMS-Web/aether-clinical/issues/596)).

A section with nothing to show is left out. The page shows no map of the location's own address and does not print its short description, as on WordPress. When the location's `prepend_the` is on, "the" goes before its name in a heading or a sentence, and before a parent's name in "Part of" when the parent's is on.

Parking Information comes from the parking area (`parking_facility` or `parking_division`) the location resolves to: the one it chose, or the one its building uses. The location can write its own instructions and directions in place of the area's. A child location shows its parent's parking information, text the parent wrote itself included, unless `parent_parking_override_query` is on. When the parking area has a `map` point, the section shows a map beside the text, with a numbered pin and directions link for the clinic and for the parking. A mobile unit's own point is left out.

The photos are the location's wayfinding photo (`wayfinding_image`) and then its gallery (`gallery_image`). Several photos show as a carousel. A child location shows its parent's, unless it overrides its parent's images and that one field.

Providers, areas of expertise and clinical resources show as cards. Conditions and treatments are a centered row of names in title order, each a button when the entry has a page of its own. They are the ones chosen in the location's `conditions` and `treatments` fields, without unpublished and "Editors Only" entries, and a location that a "Remove Medical Ontology" rule of the Find-a-Doc settings matches, by its region and any of its service lines, shows neither list, and no areas of expertise. The add-on registers the two lists as the computeds `listed_conditions` and `listed_treatments` on `clinical_locations`, for a site's structured data, and whether a rule matches as `hide_medical_ontology` ([#643](https://github.com/UAMS-Web/aether-clinical/issues/643)). Related locations and news are lists of linked names. The provider cards are in order of last name, and every one is on the page. A clinical title menu and a **Reset** button above them filter the cards in the browser, and with the site's script a list longer than one row shows its first row and a **Load All** button. Without script every card shows.

## Related locations

The `related_locations` field on a location, on the Related Items tab, holds other `clinical_locations` entries an editor chose, such as a nearby sister clinic. The profile lists them under "Related Locations" in title order, leaves out any marked "Editors Only", and shows no heading when none is left. The relation runs in one direction: choosing a location does not change that location's own entry. The picker leaves out the location being edited when the site registers an `exclude_self` query scope.

## XML sitemap

The add-on registers a sitemap inclusion rule with `uams-web/aether-seo` for `clinical_locations` and for `clinical_resources`. Both leave out an entry that is "Editors Only" or password-protected, or whose "Include in XML sitemap" switch is off. The `clinical_resources` rule also leaves out a Provider Spotlight whose featured provider has no public profile page.

The rules do not list either collection by themselves: a site adds the two handles to its own sitemap list.

## Canonical URL of a syndicated resource

A `clinical_resources` entry with the syndication toggle (`syndication_query`) on and a `syndication_url` set gives that URL as its canonical URL to `uams-web/aether-seo`, which the add-on requires. The rule applies when a site renders the canonical link through `{{ partial:aether-seo::canonical }}`. A stored `robots_canonical_meta` override still wins over it, and with the toggle off or the URL empty the resource falls through to the next source, ending at its own page address.

## Archive headlines and images

The clinical archive pages read these settings from the `uams_fad_settings` global:

| Archive | Headline | Intro text | Image |
| --- | --- | --- | --- |
| Providers | `provider_archive_headline` | none | `provider_archive_featured_image` |
| Locations | `location_archive_headline` | none | `location_archive_featured_image` |
| Areas of expertise | `expertise_archive_headline` | `expertise_archive_intro_text` | `expertise_archive_featured_image` |
| Clinical resources | `clinical_resource_archive_headline` | `clinical_resource_archive_intro_text` | `clinical_resource_archive_featured_image` |

On the providers and locations archives the headline replaces the page's own title, and shows wherever the site's page header shows that title; empty keeps the title. On the other two archives an empty headline prints "Areas of Expertise" or "Clinical Resources". An empty image prints nothing. An image's alt text is the asset's, and an asset with none is marked decorative. The conditions and treatments settings (`conditions_archive_*`, `treatments_archive_*`) have no archive page to appear on.

## Section titles, introductions and images

The `uams_fad_settings` global holds a title, an introduction, an image and, for resources, a "more resources" text, link text and link description for each section of a clinical page: `<kind>_fpage_title_<page>`, `<kind>_fpage_intro_<page>`, `<kind>_fpage_featured_image_<page>` and `clinical_resource_fpage_more_*_<page>`. **Until launch, the provider, location, clinical resource and area of expertise pages print none of them**, because WordPress prints none of them: [the words are fixed](#cards-and-headings-that-follow-wordpress), and filling in a setting changes nothing.

The section pages of an area of expertise, which are off until after launch (`expertise_section_pages`), still read the `expertise` settings. An area of expertise's own introduction and image win over them there. A title or introduction may use `[Provider Short Name]`, `[Provider Short Name's]`, `[Area of Expertise Title]`, `[the Location Title]` and `[Providers]` (the providers name). A value with a placeholder the page cannot fill is not shown.

On the location page, the related locations list is printed by the site's `related_list` partial, which is handed an empty `fad_intro` and `fad_image`.

These settings have no place yet: every `ref_main_*` and `ref_top_*` setting, the `*_general` settings, the `condition_treatment` settings, the `provider` images on sections that do not exist here, and the settings a page above does not list.

## Section order of an area of expertise page

The sections after an area's own content run the full width of the page, in the markup of uamshealth.com, and come in the order uamshealth.com has them: podcast, areas within, resources, conditions, treatments and procedures, providers, locations, related areas. Related news comes last, before the appointment section. A section with nothing to list is left out, and the jump links follow the same order.

An area's own call to action bars (its `cta` field) come right after its text, before the "On this page" links. The "Make an Appointment" band closes every area of expertise page, with or without bars. An area shows its own bars only: an area without bars does not take its parent's.

## Cards and headings that follow WordPress

Until launch, these parts match the pages of uamshealth.com word for word:

- **The section headings of an area of expertise page:** "Areas Within" and the area's title, "Related Resources", "Related Conditions", "Related Medical Treatments and Procedures", "Providers", "Locations" and "Related Areas of Expertise". Its jump links read "Resources", "Conditions", "Treatments & Procedures", "Providers", "Locations" and "Related Areas". The conditions and treatments sections open with a note that some may not be listed.
- **The section headings of a location page:** "Providers at", "Conditions Diagnosed or Treated at", "Medical Treatments and Procedures Performed or Prescribed at", "Areas of Expertise Represented at", "Additional Clinics Within" and "Resources Related to", each with the location's title. The same two notes show.
- **The section headings of a provider profile:** "Resources Related to", "Conditions Diagnosed or Treated by" and "Medical Treatments and Procedures Performed or Prescribed by" with the provider's short name, then "Dr. Kirk's Areas of Expertise" and "Locations Where Dr. Kirk Practices". The same two notes show. Resources show four cards, with "View the Full List" when there are more.
- **The section headings of a clinical resource page:** "Related" and "Resources", "Conditions", "Medical Treatments and Procedures", "Providers", "Locations" or "Areas of Expertise", with no note.
- **Every location card**, in a list, a block or a related section: the building, then the floor and suite, under the street. Where patients can schedule at the location (`appointments_schedule_query`), its number is labeled "Appointment Phone Number", with the patients it is for: the appointment number when the location has a separate one (`phone_appointment_query`), otherwise the general number. A number of its own for returning patients, or an Arkansas Children's location's primary and specialty care numbers, makes the label "Appointment Phone Numbers". At any other location the general number is labeled "General Information".
- **The button of a clinical resource card**, by type: "Read the Article", "Watch the Video", "View the Infographic", "Read the Document" or "Read the Q&A". Audio, which WordPress does not have, reads "View the Clinical Resource". The type follows the title, as on WordPress.
- **The `data-` attributes the site's analytics reads** (the kind of link and the name of the entry) on the links and images of location and area of expertise cards.

Conditions and treatments stay plain names where they have no page of their own.

## Section order of a clinical resource page

The related sections run the full width of the page, in the markup of uamshealth.com. More than four related resources are a list with each one's type and description; up to four are cards. The sections come in the order uamshealth.com has them: resources, conditions, treatments and procedures, providers, locations, areas of expertise. A section with nothing to list is left out, and the jump links follow the same order.

## Filters on an area of expertise page

The providers of an area of expertise page can be narrowed by clinical title and region, and its locations by region, in the browser and without reloading the page. The clinical titles are those of the listed providers, by their **occupation title**. Every region is offered, and one that no listed entry has cannot be chosen. Without JavaScript the full lists stay visible. The pages that list all providers or locations of an area have more filters.

## Page headings

The heading of an area of expertise page has the kind of page above the title and, for an area with a parent, "Part of" with a link to the parent below it. A landing page or basic page under an area has neither. A clinical resource page has the kind of page above the title; for a provider spotlight that is "Provider Spotlight". Otherwise it is "Area of Expertise" or "Clinical Resource", whatever `expertise_single_name` and `clinical_resource_single_name` hold, until launch.

The site's page header prints the heading. The page templates hand the site's `layout/article` partial `heading_supertitle`, `heading_parent_name` and `heading_parent_url` as plain text, for the header to escape. A header that does not read them shows the title alone.

## Item names

The name settings of the `uams_fad_settings` global rename a kind of item where the clinical templates name it: headings, jump links, filter labels and counts. One item takes `<kind>_single_name`, otherwise `<kind>_plural_name`. An empty setting keeps the built-in words. The provider, location, clinical resource and area of expertise pages [do not use them](#cards-and-headings-that-follow-wordpress) in their headings, jump links, filters and counts until launch.

| Kind | Where it appears |
| --- | --- |
| `provider` | Related provider headings on an area of expertise's section pages; the provider list's filter heading and count; the Providers block |
| `location` | Related location headings on an area of expertise's section pages; location, location type and region menus' labels; the Locations block |
| `expertise` | Area of expertise filter labels and the archive's default headline; the Areas of Expertise block |
| `expertise_descendant` | The child areas heading on an area of expertise's Sub-specialties section page |
| `clinical_resource` | Related resource headings on an area of expertise's section pages, the archive's default headline and the resources block |
| `clinical_resource_type` | The resource type menus' labels |
| `conditions`, `treatments` | Their filter labels |

The `condition_treatment` and `location_descendant` names have no place yet. Card buttons, empty-list messages and the appointment text keep their built-in words.

## Drug fields

Treatments, conditions and medical tests choose terms of the site's `drugs` taxonomy.

| Field | Where | Shown when |
| --- | --- | --- |
| `schema_drugs` | Treatment | The type includes `TherapeuticProcedure` and **Is this a medication procedure?** (`schema_drug_query`) is on |
| `schema_affected_by` | Treatment | The type includes `MedicalTest` |
| `schema_drugs`, `schema_possible_treatment_drugs`, `schema_secondary_prevention_drugs` | Condition | Always |

`{{ drug_nodes :terms="<field>" }}` gives a field's terms as a JSON array of schema.org `Drug` nodes, with `name`, `proprietaryName`, `nonProprietaryName`, `prescriptionStatus` and `rxcui` where the term holds them, and nothing when no term is chosen. A schema template of the site puts it under `drug`, `affectedBy`, `possibleTreatment` or `secondaryPrevention`. The inline `schema_drug` rows of earlier releases have no field any more.

## Scheduled location alerts

A location's Alert tab has two optional fields, **Alert Start** (`alert_start`) and **Alert End** (`alert_end`), each a date with a time entered in Central time. They schedule the location's own alert modification, whichever one is chosen. Outside the window the location behaves as if **Alert Modification** were "No modification", so it shows the alert from Find-a-Doc Settings. Both ends are inclusive to the minute, one field alone leaves the other side open, and with both empty the modification always applies. An end earlier than the start leaves no time at which it applies.

The system-wide alert follows the same rules when the site's `uams_fad_settings` global has the date fields `location_alert_start` and `location_alert_end`. Outside that window its heading and body do not show, and a location's own alert still does.

The add-on registers two computeds on `clinical_locations` for this, `alert_outside_window` and `system_alert_outside_window`. A site that caches whole pages shows a change at a window's edge only once the page is rendered again.

## Validation messages

The `specialty_taxonomy_term_type` rule reports five messages, which the add-on ships in `lang/en/validation.php` and reads as `aether-clinical::validation.specialty_taxonomy_term_type.<key>`: `invalid_rule_config`, `not_found`, `wrong_taxonomy`, `wrong_type` and `wrong_medical_query`. A host changes a line by defining the same key in `lang/vendor/aether-clinical/en/validation.php`; a key it leaves out keeps the add-on's text. A copy under `lang/vendor/statamic/` no longer applies.

## Locations that have not opened yet

A location's Opening tab announces a location before it opens. With **Is this location opening on a future date?** (`opening_query`) on and an **Opening Date** (`opening_date`) after today, the profile shows a notice with the date, says whether appointments can be made before it (`opening_appointments`: `not_accepting` or `accepting`), and shows the **Opening Information** text (`opening_info`) in a section of its own. The date is a calendar date in the site's display timezone, and the notice goes away by itself on that day. With the question off or no date the profile renders as it does for any open location.

While the date is ahead and the answer is `not_accepting`, the booking details are hidden until the opening date, so they can be filled in ahead of time:

- The appointment numbers (`phone_appointment_new`, `phone_appointment_return`) and the text on setting up an appointment (`setting_up_appointment_info`) do not show.
- The Call button, the location card and a provider's primary location use the general number (`phone`).
- The location table's appointments column is empty for the location.
- A shared number shows once, as Information.

With `accepting`, or no answer, everything shows as it is filled in.

A provider's profile follows the same rule. While every location listed on it is not open and not accepting appointments, it has no Make an Appointment button and no appointment section, the portal and the main appointment line included, and its location heading reads "Primary Location". A provider spotlight shows Learn More in place of Make an Appointment. One location that is open, or accepting, keeps all of it, whichever is listed first.

The phone line in a provider's appointment section is the patient portal's own, when the portal has both a number and a name for it. Otherwise it is the **Default Appointment Line** and **Default Appointment Line Name** of the Find-a-Doc settings, or the defaults of those two fields when the settings have never been saved. With no number or no name, the section leaves the phone line out, and a provider with no listed location either has no appointment section.

## Validation rules

The add-on registers two rules with the shared validation registry, so a blueprint field can name them in its `validate` list: `cms_specialty_code` (a Centers for Medicare & Medicaid Services specialty code: one digit or capital letter, then one digit) and `health_care_provider_taxonomy_code` (ten characters: three digits, two digits or capital letters, four digits, then `X`). Each reports its own message on a value that does not match.

The add-on also registers a schema merger for each code with `uams-web/aether-schema` (`CmsSpecialtyCodeMerger` and `HealthCareProviderTaxonomyCodeMerger`), so a schema node built for an entry carries the code as an identifier. Both registrations need `uams-web/aether-schema`, which this add-on requires.

## NPI taxonomy codes

`NppesRegistry` reads the taxonomy codes on an NPI's record in the public registry (NPPES), and `IndividualTaxonomyCodes` says what the primary one means. Both are in `UAMSWeb\Aether\Clinical\Nppes`, and need no setting or credential.

```php
$codes = (new NppesRegistry)->taxonomyCodes('1234567893');
```

This returns one `NpiTaxonomyCode` (`code`, `description`, `primary`) for each code on the record, or `null` when the registry has no record of the NPI. When the registry cannot be read it throws `NppesException`, so a failure is never mistaken for a record without codes.

`(new IndividualTaxonomyCodes)->classifyPrimary($codes)` returns one of these. `shouldAsk()` is true only for the first, where a form asks the provider whether the code is current.

| Status | The primary code |
| --- | --- |
| `Individual` | Has a `clinical_specializations` entry that is a valid selection |
| `Student` | Is `390200000X`, the code for a student or trainee |
| `Grouping` | Has an entry that only groups other codes, such as Pathology |
| `NotIndividual` | Has no entry, as for an organization's code |
| `None` | The record marks no code as primary |

`(new IndividualTaxonomyCodes)->replacements()` is a query for the entries a provider may pick instead: published, a valid selection, and not a UAMS extension. A code the code set has gained since the entries were last updated has no entry, so it reads as `NotIndividual` until one is added.

## Patient portal on a location profile

A location profile shows its patient portal before its providers and the related lists. The section prints the portal chosen in the location's `portals` field: the term's title, its `content`, and a link to its `official_website` that opens in a new tab. The link reads `link_text`, or "Log in to" and the title when that is empty. A location without a portal, or with the `_none` term, shows no section and no "On this page" link.

## Commands

```bash
php artisan content:split-location-address-override --dry-run
```

A one-time migration. It turns on the four address-group toggles (street, facility, unit and map) for each `clinical_locations` child that had the single `parent_address_override_query` toggle on, so each keeps rendering as it did. An entry an editor already split is left alone and a second run changes nothing. `--dry-run` lists the entries without changing them.

```bash
php artisan clinical:warm-provider-cards
php artisan content:backfill-location-regions --dry-run
```

Queues region derivation for each `clinical_locations` entry that has no region. `--dry-run` reports the locations without queueing.

```bash
php artisan press-ganey:map-identifiers --list=25
```

A read-only report of how the identifiers Press Ganey holds for providers and locations match `people` and `clinical_locations` entries: counts, then named lists of entries Press Ganey does not hold, identifiers shared by more than one entry, malformed NPIs, identifiers Press Ganey holds more than once, and Press Ganey identifiers no entry holds. A provider matches on the `npi` field. A location matches on its `press_ganey_id` list (a repeater of IDs, like the Epic DEP IDs) against the `id` of the Press Ganey record, a record matching when it equals any value in the list, because Press Ganey holds no NPI for a location and only some records carry a `code`; a location with no `press_ganey_id` is not reported as unmatched, and a Press Ganey record with no `id` is counted. The command still tallies the `codeType` values Press Ganey holds. `--list` sets how many names each list shows (`0` shows none, `-1` shows all). It writes nothing to either side and prints no credential, token or request address. Run it where the `press_ganey` credential is set and the full `people` set is imported.

```bash
php artisan nppes:fill-specializations
php artisan nppes:fill-specializations --write
```

Compares each provider's Clinical Specialization with the primary taxonomy code on their National Provider Identifier record in NPPES, the public registry. A provider here is a person with a stored `npi` to whom the field applies: clinical role and direct patient care are on, and they are not a resident or a fellow. The NPI is sent to the registry and nothing else is. Without `--write` nothing changes. With it, only an empty field is filled, with the entry for the primary code; a field that holds a value is never changed. A person with unpublished changes is not filled, because publishing those changes would replace what was written; publish or discard them and run the command again. Each save is printed as it happens.

The report lists each provider under one heading: would fill (or filled), has unpublished changes, differs, no answer (no record, no primary code, the student code, a code that only groups others, or a code with no entry), lookup or save failed, and already right. The exit status is a failure when any provider could not be looked up or saved, and the run goes on to the rest.

## Sorting locations by distance

The locations archive has a **Sort by distance** button. The distance is worked out in the browser, from the position the browser gives: no request carries the position, in the address, a header the add-on adds or a cookie.

- When the button is selected and a position is given, the script requests the archive with `?list=all` and the current search, filters and sort (`q`, `type`, `region`, `expertise` and `sort`). That page holds every match, up to 1,000, with no pagination, and each card carries `data-lat` and `data-lng`.
- The point is the location's `resolved_map`, so a location inside a facility is measured from the point it inherits. A location with no point, and a mobile unit, is listed after the others.
- The script is published to `public/vendor/aether-clinical/frontend/locations-distance.js` with the add-on's other public files (`php artisan vendor:publish --tag=aether-clinical`).
- The site's `Permissions-Policy` header must leave the browser's location feature allowed, or the browser gives no position.
