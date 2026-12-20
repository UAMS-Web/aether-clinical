<?php

declare(strict_types=1);

use Statamic\Facades\Fieldset;

/*
|--------------------------------------------------------------------------
| The organizations the service line pickers offer (UAMS-Web/aether-clinical#283)
|--------------------------------------------------------------------------
|
| `service_line` and `service_line_multiple` offer service lines and any organization marked
| selectable for them. The rule lives in the host's scope, so the test pins the handle each
| field names.
|
| @command vendor/bin/pest tests/Integration/Blueprints/ServiceLineFieldTest.php
*/

it('filters the picker with the clinical service line scope', function (string $handle): void {
    $field = Fieldset::find('aether-clinical::uamsweb_common_fad')?->field($handle);

    expect($field?->get('query_scopes'))->toBe(['entries_by_clinical_service_line']);
})->with(['service_line', 'service_line_multiple']);
