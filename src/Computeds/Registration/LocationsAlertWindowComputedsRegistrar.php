<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Computeds\Registration;

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Facades\GlobalSet;
use Statamic\Globals\GlobalSet as GlobalSetItem;
use Statamic\Globals\Variables;
use UAMSWeb\Aether\Clinical\Locations\AlertWindow;

/**
 * Registers the two `clinical_locations` computeds that say an alert is outside its scheduled
 * window (UAMS-Web/uams-statamic#75): `alert_outside_window` for the location's own alert
 * modification, and `system_alert_outside_window` for the system-wide alert in the Find-a-Doc
 * Settings global.
 *
 * Both are true only outside a window, so a view that reads neither, or an alert with no window,
 * shows the alert as before.
 */
final readonly class LocationsAlertWindowComputedsRegistrar
{
    /**
     * Handle of the Find-a-Doc Settings global that carries the system-wide alert.
     */
    private const string GLOBAL_HANDLE = 'uams_fad_settings';

    /**
     * @param  AlertWindow  $window  Compares a window with the current time.
     */
    public function __construct(
        private AlertWindow $window
    ) {}

    /**
     * Register both alert window computeds on the `clinical_locations` collection.
     */
    public function register(): void
    {
        // Alias the injected service for the computed callbacks
        $window = $this->window;

        // Whether the location's own alert modification is outside its window
        Collection::computed(
            'clinical_locations',
            'alert_outside_window',
            static fn (Entry $entry, mixed $_stored): bool => $window->isOutside($entry->get('alert_start'), $entry->get('alert_end'))
        );

        // Whether the system-wide alert is outside its window
        Collection::computed(
            'clinical_locations',
            'system_alert_outside_window',
            static function (Entry $_entry, mixed $_stored) use ($window): bool {
                $settings = self::settings();

                return $window->isOutside($settings?->get('location_alert_start'), $settings?->get('location_alert_end'));
            }
        );
    }

    /**
     * The Find-a-Doc Settings values, or null when the site has no such global.
     */
    private static function settings(): ?Variables
    {
        /** @var GlobalSetItem|null $set */
        $set = GlobalSet::findByHandle(self::GLOBAL_HANDLE);

        // The alert fields are not localizable, so the default site holds them for every site
        /** @var Variables|null $variables */
        $variables = $set?->inDefaultSite();

        return $variables;
    }
}
