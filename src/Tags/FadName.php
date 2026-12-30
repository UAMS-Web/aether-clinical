<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use ArrayAccess;
use Statamic\Fields\Value;
use Statamic\Tags\Tags;

/**
 * Prints the name Find-a-Doc Settings gives a kind of clinical item (UAMS-Web/aether-clinical#411), as
 * `{{ fad_name:conditions fallback="Conditions" }}`. The part after the colon is the start of the
 * setting's handle: `conditions_single_name` for one item and `conditions_plural_name` otherwise.
 *
 * - `fallback`: today's text, printed when the setting is empty.
 * - `format`: text around the name, with `[name]` standing for it. It applies only to the setting.
 * - `count`: how many items are named. One takes the singular setting.
 * - `single`: takes the singular setting whatever the count.
 * - `raw`: leaves the text unescaped, for a partial parameter that the partial itself escapes.
 */
final class FadName extends Tags
{
    /**
     * The configured name of a kind of item, or the fallback.
     */
    public function wildcard(string $kind): string
    {
        $single = $this->params->bool('single') || $this->params->int('count') === 1;
        $name = $this->setting($kind.($single ? '_single_name' : '_plural_name'));

        if ($name === '') {
            $text = $this->params->get('fallback');
            $text = \is_string($text) ? $text : '';
        } else {
            $format = $this->params->get('format');
            $text = \is_string($format) ? str_replace('[name]', $name, $format) : $name;
        }

        return $this->params->bool('raw') ? $text : e($text);
    }

    /**
     * One setting of the `uams_fad_settings` global in the current scope, trimmed.
     */
    private function setting(string $handle): string
    {
        $settings = $this->context->value('uams_fad_settings');

        if (! \is_array($settings) && ! $settings instanceof ArrayAccess) {
            return '';
        }

        $value = $settings[$handle] ?? null;

        if ($value instanceof Value) {
            $value = $value->value();
        }

        return \is_string($value) ? trim($value) : '';
    }
}
