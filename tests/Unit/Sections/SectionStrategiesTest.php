<?php

declare(strict_types=1);

use UAMSWeb\Aether\Clinical\ClinicalExpertise\ClinicalExpertiseSectionResolver;
use UAMSWeb\Aether\Clinical\Sections\SectionStrategies;

/**
 * The strategies behind the `/{entry}/{section}` route (UAMS-Web/uams-statamic#160).
 *
 * @covers \UAMSWeb\Aether\Clinical\Sections\SectionStrategies
 *
 * @command  vendor/bin/pest tests/Unit/Sections/SectionStrategiesTest.php
 */
it('offers an address to the area of expertise sections', function (): void {
    $resolver = new ClinicalExpertiseSectionResolver;

    expect((new SectionStrategies($resolver))->all())->toBe([$resolver]);
});

it('holds the route to the tokens of every strategy', function (): void {
    expect((new SectionStrategies(new ClinicalExpertiseSectionResolver))->routeConstraint())
        ->toBe('providers|locations|specialties|related|resources');
});
