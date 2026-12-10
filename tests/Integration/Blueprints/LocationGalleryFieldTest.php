<?php

declare(strict_types=1);

use Statamic\Facades\Blueprint;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\Field;
use Statamic\Fields\FieldsetRepository;

/*
|--------------------------------------------------------------------------
| The location Photo Gallery holds up to four images
|--------------------------------------------------------------------------
|
| `gallery_image` reuses `aether-shared::uamsweb_common_images.image_1200x675`, which sets
| `max_files: 1`, while the field's instructions offer four images and the location import writes
| a list (UAMS-Web/aether-clinical#127). Statamic stores an assets field as a list when `max_files`
| is not 1. The blueprint raises the limit for the gallery only; `featured_image` and
| `wayfinding_image` use the same shared field and stay single.
|
| @command vendor/bin/pest tests/Integration/Blueprints/LocationGalleryFieldTest.php
*/

beforeEach(function (): void {
    // Read host fieldsets from the stand-ins, as the host would from its own directory
    app(FieldsetRepository::class)->setDirectory(__DIR__.'/../../Fixtures/HostFieldsets');
});

/**
 * An image field of the served `location` blueprint.
 *
 * @param  string  $handle  The field handle.
 */
function locationImageField(string $handle): Field
{
    $blueprint = Blueprint::in('collections/clinical_locations')->get('location');
    if (! $blueprint instanceof StatamicBlueprint) {
        throw new LogicException('The clinical_locations collection serves no location blueprint.');
    }

    $field = $blueprint->field($handle);
    if (! $field instanceof Field) {
        throw new LogicException("The location blueprint has no {$handle} field.");
    }

    return $field;
}

it('limits each image field of the location blueprint to the files it offers', function (string $handle, int $maxFiles): void {
    expect(locationImageField($handle)->get('max_files'))->toBe($maxFiles);
})->with([
    'gallery_image' => ['gallery_image', 4],
    'featured_image' => ['featured_image', 1],
    'wayfinding_image' => ['wayfinding_image', 1],
]);
