# Aether Clinical

A Statamic add-on that holds the clinical collections, the clinical provider layer and the Find a Doc blocks for UAMS Statamic sites.

## Requirements

PHP 8.4 or later and Statamic 6.35 or later.

## Installation

```bash
composer require uams-web/aether-clinical
```

The add-on's service provider is discovered through `extra.laravel.providers` in `composer.json`, so no manual registration is needed. Publish the configuration file with:

```bash
php artisan vendor:publish --tag=aether-clinical-config
```

## Development

Developing against a host application is covered in [the development guide](docs/DEVELOPMENT.md), and the Packagist and Marketplace steps in [the submission checklist](docs/SUBMISSION.md). Decisions are recorded in [`docs/DECISIONS.md`](docs/DECISIONS.md).

## License

MIT. See [`LICENSE`](LICENSE).
