Written against v0.4.3.

Everything the add-on exposes to a host: configuration files, Antlers tags and modifiers, routes, page builder blocks, validation messages and a command.

## Configuration

The add-on merges two configuration files into the host's config under their own keys, `find_a_doc_api` and `clinical_provider_profile`. A host overrides a value through the environment variable named below, or by setting the key in its own config.

### `find_a_doc_api`

The read-only JSON API behind the UAMS Health app. Only providers eligible for a clinical profile and currently searchable are exposed, through an explicit allow-list of fields.

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `version` | string | `v1` | The payload contract version. It changes only for a breaking shape change. |
| `index_cache_ttl` | seconds, `0` to disable | `300` (`FIND_A_DOC_API_INDEX_CACHE_TTL`) | How long the eligible-provider index is cached. Entry edits appear after at most this long. |
| `rate_limit_per_minute` | integer | `60` (`FIND_A_DOC_API_RATE_LIMIT`) | The per-minute request cap on every endpoint. |

### `clinical_provider_profile`

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `base` | list of rules | see the file | Every rule must pass. |
| `paths` | named lists of rules | `appointments_and_locations`, `clinical_credentials` | At least one path must pass; within a path every rule must pass. |
| `location_date_refresh.enabled` | boolean | `true` (`PROVIDER_LOCATION_DATE_REFRESH_ENABLED`) | Runs the scheduled job that re-indexes people linked to a location whose date has passed. |
| `location_date_refresh.cron` | cron expression | `*/15 * * * *` (`PROVIDER_LOCATION_DATE_REFRESH_CRON`) | When the job runs, read in `statamic.system.display_timezone`. |

A rule names a `field` of the `person` blueprint and an `operator`: `equals`, `not_equals`, `not_empty`, `contains_any` or `has_published_entry`.

```php
// config/clinical_provider_profile.php
'location_date_refresh' => [
    'enabled' => true,
    'cron' => '*/15 * * * *',
],
```

## Antlers tags and modifiers

| Handle | Kind | What it does |
| --- | --- | --- |
| `location_regular_hours` | tag | Renders a location's regular hours, merging runs of consecutive days with identical copy into one row. Where two rules name the same day, the later rule wins. It prints nothing when no day resolves. |
| `location_modified_hours_notice` | tag | Renders the notice for active modified hours, including closures from the Find a Doc Settings global. Takes `special_hours`. |
| `clinical_resource_filter:provider_name` | tag | Names the provider the clinical resources archive is filtered to, for the notice above the results. Empty when no provider is requested, the slug names nobody, or that person is unpublished. |
| `clinical_resource_facets:locations`, `clinical_resource_facets:expertise` | tag | The `slug` and `title` of the published locations or areas of expertise, in title order, for the archive's facets. |
| `ap_style_time` | modifier | Formats a time in AP style. |
| `clinical_provider_eligible` | modifier | Filters a list of `people` entries to those eligible for a clinical profile and currently searchable. |
| `clinical_titles_carried` | modifier | The distinct `clinical_specializations` entry ids a list of providers carries, in first-seen order. |

## Routes

| Route | What it serves |
| --- | --- |
| `provider/{slug}` on `health` | The clinical provider profile, registered as the `provider` lens of `aether-people`. A host's `people_lenses.lenses.provider` entry wins over it. |
| `/{entry}/{section}` | One relationship-derived section of an area of expertise: `providers`, `locations`, `specialties`, `related` or `resources`. |
| `GET /api/v1/find-a-doc/providers` | The eligible providers. |
| `GET /api/v1/find-a-doc/providers/{provider}` | One provider. |

## Page builder blocks

Registered in the `uams_health` group: `uamsweb_block_fad_expertise` (Areas of Expertise), `uamsweb_block_fad_clinical_resources` (Clinical Resources), `uamsweb_block_fad_locations` (Locations) and `uamsweb_block_fad_providers` (Providers).

## Validation messages

The `specialty_taxonomy_term_type` rule reports five messages, which the add-on ships in `lang/en/validation.php` and reads as `aether-clinical::validation.specialty_taxonomy_term_type.<key>`: `invalid_rule_config`, `not_found`, `wrong_taxonomy`, `wrong_type` and `wrong_medical_query`. A host changes a line by defining the same key in `lang/vendor/aether-clinical/en/validation.php`; a key it leaves out keeps the add-on's text. A copy under `lang/vendor/statamic/` no longer applies.

## Command

```bash
php artisan content:split-location-address-override --dry-run
```

A one-time migration. It turns on the four address-group toggles (street, facility, unit and map) for each `clinical_locations` child that had the single `parent_address_override_query` toggle on, so each keeps rendering as it did. An entry an editor already split is left alone and a second run changes nothing. `--dry-run` lists the entries without changing them.
