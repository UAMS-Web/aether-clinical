<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use ArrayAccess;
use Statamic\Fields\Value;
use Statamic\Tags\Tags;
use Stringable;

/**
 * Prints the name Find-a-Doc Settings gives a kind of clinical item (UAMS-Web/aether-clinical#411), as
 * `{{ fad_name:conditions fallback="Conditions" }}`. The part after the colon is the start of the
 * setting's handle: `conditions_single_name` for one item and `conditions_plural_name` otherwise.
 *
 * - `fallback`: today's text, printed when the setting is empty.
 * - `format`: text around the name, with `[name]` standing for it. It applies only to the setting.
 * - `count`: how many items are named. One takes the singular setting.
 * - `single`: takes the singular setting whatever the count.
 * - `setting`: the handle of a section setting (UAMS-Web/aether-clinical#410) that replaces all of the
 *   above when it is filled in. `fad_name:text` prints only the setting, and nothing without one.
 * - `raw`: leaves the text unescaped, for a partial parameter that the partial itself escapes.
 */
final class FadName extends Tags
{
    /**
     * The configured name of a kind of item, or the fallback.
     */
    public function wildcard(string $kind): string
    {
        $handle = $this->params->get('setting');
        $text = \is_string($handle) ? $this->fill($this->setting($handle)) : '';

        // A setting left with a placeholder nothing here can fill is not shown
        if (str_contains($text, '[')) {
            $text = '';
        }

        if ($text === '' && $kind !== 'text') {
            $text = $this->fill($this->named($kind));
        }

        return $this->params->bool('raw') ? $text : e($text);
    }

    /**
     * The words for a kind of item: its name setting, or the fallback.
     */
    private function named(string $kind): string
    {
        $single = $this->params->bool('single') || $this->params->int('count') === 1;
        $name = $this->setting($kind.($single ? '_single_name' : '_plural_name'));

        if ($name === '') {
            $fallback = $this->params->get('fallback');

            return \is_string($fallback) ? $fallback : '';
        }

        $format = $this->params->get('format');

        return \is_string($format) ? str_replace('[name]', $name, $format) : $name;
    }

    /**
     * Fill Find-a-Doc's placeholders from the page being rendered.
     */
    private function fill(string $text): string
    {
        if (! str_contains($text, '[')) {
            return $text;
        }

        $providers = $this->setting('provider_plural_name');
        $title = $this->contextText('title');
        $person = $this->contextText('display_name_short_with_prefix');
        $values = ['[Providers]' => $providers === '' ? 'Providers' : $providers];

        if ($title !== '') {
            $values += ['[Area of Expertise Title]' => $title, '[the Location Title]' => $title];
        }

        if ($person !== '') {
            $values += [
                '[Provider Short Name]' => $person,
                "[Provider Short Name's]" => $person.(str_ends_with($person, 's') ? "'" : "'s"),
            ];
        }

        return strtr($text, $values);
    }

    /**
     * A value of the current scope as plain text. A computed text object gives its `text`.
     */
    private function contextText(string $key): string
    {
        $value = $this->context->value($key);

        if ($value instanceof Value) {
            $value = $value->value();
        }

        if (\is_array($value)) {
            $value = $value['text'] ?? null;
        } elseif (\is_object($value)) {
            $value = get_object_vars($value)['text'] ?? ($value instanceof Stringable ? (string) $value : null);
        }

        return \is_string($value) ? trim(strip_tags($value)) : '';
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
