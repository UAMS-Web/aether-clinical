<?php

declare(strict_types=1);

use UAMSWeb\Aether\People\Lenses\PeopleLensRegistry;

/**
 * The name the provider lens goes by (UAMS-Web/aether-clinical#480).
 *
 * @command  vendor/bin/pest tests/Integration/Lenses/ProviderLensLabelTest.php
 */
it('registers the provider lens as the clinical provider profile', function (): void {
    expect(app(PeopleLensRegistry::class)->get('provider')?->label)->toBe('Clinical provider profile');
});
