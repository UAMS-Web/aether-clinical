<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tests\Support;

/**
 * Find-a-Doc Settings with every heading, introduction, image, link and name setting of the clinical
 * pages filled in, for a page that must print none of them (UAMS-Web/aether-clinical#594).
 */
final class FilledFadSettings
{
    /**
     * The settings, by handle. Every text holds the word `Setting`.
     *
     * @return array<string, string|array<string, string>>
     */
    public static function all(): array
    {
        $settings = [];

        foreach (['provider', 'location', 'location_descendant', 'expertise', 'expertise_descendant', 'clinical_resource', 'conditions', 'treatments'] as $kind) {
            foreach (['single_name', 'plural_name'] as $name) {
                $settings["{$kind}_{$name}"] = 'Setting name';
            }

            foreach (['provider', 'location', 'expertise', 'clinical_resource', 'general'] as $page) {
                foreach (['title', 'intro', 'more_text', 'more_link_text', 'more_link_descr'] as $part) {
                    $settings["{$kind}_fpage_{$part}_{$page}"] = "Setting {$part}";
                }

                $settings["{$kind}_fpage_featured_image_{$page}"] = ['url' => '/assets/Setting.jpg'];
            }
        }

        return $settings;
    }
}
