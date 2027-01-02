<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Places;

/**
 * Stand-ins for the two types of `uams-web/aether-campus-wayfinding` the clinical add-on reaches by name
 * (UAMS-Web/aether-clinical#340), with the shapes its `#135` interface and the search words of `#136` document. The real package is not installed here.
 */
if (! class_exists(SuppliedPlace::class, false)) {
    final readonly class SuppliedPlace
    {
        public function __construct(
            public string $id,
            public string $title,
            public ?string $url = null,
            public ?float $lat = null,
            public ?float $lng = null,
            public ?string $coterminousBuilding = null,
            /** @var array<mixed> */
            public array $keywords = [],
        ) {}
    }

    final class PlaceSources
    {
        /** @var array<string, callable(): list<SuppliedPlace>> */
        public array $sources = [];

        /**
         * @param  callable(): list<SuppliedPlace>  $source
         */
        public function register(string $name, callable $source): void
        {
            $this->sources[$name] = $source;
        }
    }
}
