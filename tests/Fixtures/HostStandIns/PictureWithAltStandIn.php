<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tests\Fixtures\HostStandIns;

use Statamic\Assets\Asset;
use Statamic\Tags\Tags;

/**
 * The host's `{{ picture_with_alt }}` tag, printing the values it was given.
 */
class PictureWithAltStandIn extends Tags
{
    /**
     * One `img` naming the asset, the alternative text and the crop.
     */
    public function index(): string
    {
        $image = $this->params->get('image');
        $alt = $this->params->get('alt') ?: ($image instanceof Asset ? $image->get('alt') : '');
        $crop = $this->params->get('aspect_ratio');
        $path = $image instanceof Asset ? $image->path() : null;

        return sprintf(
            '<img src="%s" alt="%s" data-crop="%s">',
            e(is_string($path) ? $path : ''),
            e(is_string($alt) ? $alt : ''),
            e(is_string($crop) ? $crop : ''),
        );
    }
}
