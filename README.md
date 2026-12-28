# Aether Clinical

A Statamic add-on that holds the clinical collections, the clinical provider layer and the Find a Doc blocks for UAMS Statamic sites.

## Requirements

PHP 8.4 or later and Statamic 6.43.2 or later.

## Installation

```bash
composer require uams-web/aether-clinical
```

The add-on's service provider is discovered through `extra.laravel.providers` in `composer.json`, so no manual registration is needed.

The add-on merges its settings under the config keys `find_a_doc_api`, `clinical_provider_profile` and `press_ganey`. No configuration file needs publishing: a host overrides a setting with its environment variable, or with a `config/<key>.php` of its own. [The wiki's Reference page](https://github.com/UAMS-Web/aether-clinical/wiki/Reference#configuration) lists the settings.

## Host requirements

The add-on serves its collection blueprints from its own directories, which needs the `statamic-blueprint-namespace-slash` patch for `statamic/cms` from [`uams-web/patches-statamic-cms`](https://github.com/UAMS-Web/patches-statamic-cms). Without it, a collection that lists its blueprints fails with "Undefined array key 0". A host application requires that package and lists the patch in its own patch configuration; this repository applies it as a dev patch for its tests. The reasoning is in [`docs/DECISIONS.md`](docs/DECISIONS.md).

The add-on also adds the ten provider fields (`expertise`, `special_interest_clinical_conditions`, `special_interest_clinical_services`, `clinical_resources`, `conditions`, `treatments`, `clinical_locations`, `service_line`, `clinical_specializations` and `podcast_guest_name_uams_health_talk`) and five read-only computed fields to the `person` blueprint of the `people` collection from `aether-people`, in the tabs and sections they had. The add-on's blueprints also import these fieldsets by bare handle, so the host must keep them: `uamsweb_brand_organization`, `uamsweb_entry_meta`, `uamsweb_entry_scripts`, `uamsweb_entry_site_navigation`, `uamsweb_header_selector_basic`, `uamsweb_header_selector_landing`, `uamsweb_post_cover_image`, `uamsweb_post_creator_roles_audio`, `uamsweb_post_creator_roles_text`, `uamsweb_post_entry_header`, `uamsweb_schema`, `uamsweb_video_segment_box`, `uamsweb_video_segment_vimeo` and `uamsweb_video_segment_youtube`. The common fields, `uamsweb_common` and its neighbors, come from `aether-shared`, which Composer installs with the add-on.

## Development

Developing against a host application is covered in [the development guide](docs/DEVELOPMENT.md), and the Packagist and Marketplace steps in [the submission checklist](docs/SUBMISSION.md). Decisions are recorded in [`docs/DECISIONS.md`](docs/DECISIONS.md).

## License

MIT. See [`LICENSE`](LICENSE).
