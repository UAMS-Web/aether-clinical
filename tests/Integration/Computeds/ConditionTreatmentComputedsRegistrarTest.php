<?php

declare(strict_types=1);

use Statamic\Facades\Collection;
use UAMSWeb\Aether\Clinical\Computeds\Registration\ConditionTreatmentComputedsRegistrar;

covers(ConditionTreatmentComputedsRegistrar::class);

/**
 * Both page types read the address of the filtered resources list (UAMS-Web/aether-clinical#645).
 *
 * @command  vendor/bin/pest tests/Integration/Computeds/ConditionTreatmentComputedsRegistrarTest.php
 */
it('registers the resources list address on the condition and treatment collections', function (string $collection): void {
    app(ConditionTreatmentComputedsRegistrar::class)->register();

    expect(Collection::getComputedCallbacks($collection)->keys()->all())->toContain('entry_resources_url');
})->with(['clinical_conditions', 'clinical_services']);
