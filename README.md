# Aether Clinical

A Statamic add-on that holds the clinical collections, the clinical provider layer and the Find a Doc blocks for UAMS Statamic sites.

## Requirements

PHP 8.4 or later and Statamic 6.43.2 or later.

## Installation

```bash
composer require uams-web/aether-clinical
```

The add-on's service provider is discovered through `extra.laravel.providers` in `composer.json`, so no manual registration is needed. Publish the configuration file with:

```bash
php artisan vendor:publish --tag=aether-clinical-config
```

## Host requirements

The add-on serves its collection blueprints from its own directories, which needs the `statamic-blueprint-namespace-slash` patch for `statamic/cms` from [`uams-web/patches-statamic-cms`](https://github.com/UAMS-Web/patches-statamic-cms). Without it, a collection that lists its blueprints fails with "Undefined array key 0". A host application requires that package and lists the patch in its own patch configuration; this repository applies it as a dev patch for its tests. The reasoning is in [`docs/DECISIONS.md`](docs/DECISIONS.md).

The add-on also adds eleven provider fields (`expertise`, `special_interest_clinical_conditions`, `special_interest_clinical_services`, `clinical_resources`, `conditions`, `treatments`, `clinical_locations`, `service_line`, `clinical_specializations`, `podcast_guest_name_uams_health_talk` and `related_providers`) and five read-only computed fields to the `person` blueprint of the `people` collection from `aether-people`, in the tabs and sections they had. `related_providers` is the provider's care team: list each provider on the other's profile by syncing the field with itself in the host. Its fieldsets import the host's own fieldsets (`uamsweb_common` and others) by bare handle, so the host must keep them.

## Development

Developing against a host application is covered in [the development guide](docs/DEVELOPMENT.md), and the Packagist and Marketplace steps in [the submission checklist](docs/SUBMISSION.md). Decisions are recorded in [`docs/DECISIONS.md`](docs/DECISIONS.md).

## License

MIT. See [`LICENSE`](LICENSE).
