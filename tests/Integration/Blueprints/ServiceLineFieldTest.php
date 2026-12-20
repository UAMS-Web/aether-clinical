<?php

declare(strict_types=1);

use Statamic\Facades\Fieldset;

/*
|--------------------------------------------------------------------------
| The organizations the service line pickers offer (UAMS-Web/aether-clinical#283)
|--------------------------------------------------------------------------
|
| A provider or location belongs to a service line, a college, or an academic department, so
| `service_line` and `service_line_multiple` offer all three. The scopes are the host's, which
| unions the roles the handles name, so the test pins the handles each field lists.
|
| @command vendor/bin/pest tests/Integration/Blueprints/ServiceLineFieldTest.php
*/

it('offers service lines, colleges and academic departments', function (string $handle): void {
    $field = Fieldset::find('aether-clinical::uamsweb_common_fad')?->field($handle);

    expect($field?->get('query_scopes'))->toBe([
        'entries_by_organization_role_service_line',
        'entries_by_organization_role_college',
        'entries_by_organization_role_department_academic',
    ]);
})->with(['service_line', 'service_line_multiple']);
