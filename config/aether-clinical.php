<?php

declare(strict_types=1);

// The add-on's settings, read as `config('aether-clinical.<key>')`. A host publishes this file with
// `php artisan vendor:publish --tag=aether-clinical-config` to change one.
return [

    // Whether each section of an area of expertise (providers, locations, sub-specialties, related
    // areas, resources) also has a page of its own at `/{area}/{section}`. `true` or `false`.
    // Off, an area is one page, its section addresses answer 404 and nothing links to them.
    'expertise_section_pages' => false,

    // How many days a provider card's stored HTML is kept. `0` stores none. A card is rendered
    // again whenever anything it prints changes, so this only bounds the size of the store.
    'provider_card_cache_days' => 30,

];
