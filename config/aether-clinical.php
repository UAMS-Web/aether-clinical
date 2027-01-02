<?php

declare(strict_types=1);

// The add-on's settings, read as `config('aether-clinical.<key>')`. A host publishes this file with
// `php artisan vendor:publish --tag=aether-clinical-config` to change one.
return [

    // Whether each section of an area of expertise (providers, locations, sub-specialties, related
    // areas, resources) also has a page of its own at `/{area}/{section}`. `true` or `false`.
    // Off, an area is one page, its section addresses answer 404 and nothing links to them.
    'expertise_section_pages' => false,

];
