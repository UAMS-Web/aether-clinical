<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Statamic\Tags\Context;
use Statamic\Tags\Parameters;
use Statamic\Tags\Tags;

/**
 * Antlers tag: the points of the parking map on a location profile (UAMS-Web/aether-clinical#547).
 *
 * It returns the clinic and its parking area, in the order Find-a-Doc numbers them, each with its
 * directions link. The list is empty unless the location in scope has a parking map
 * (`resolved_parking_map`), because the location's own address never gets a map by itself. The
 * clinic is left out for a mobile unit, whose address is not shown, and when it has no point.
 *
 * Example:
 *   {{ $points = {location_parking_points :name="title"} }}
 *
 * @property Context $context
 * @property Parameters $params
 */
class LocationParkingPoints extends Tags
{
    /**
     * Registered Antlers handle `{{ location_parking_points }}`.
     *
     * @var string
     */
    protected static $handle = 'location_parking_points';

    /**
     * The points, first to last.
     *
     * @return list<array{lat: float, lng: float, label: string, url: string, link_label: string, type_title: string}>
     */
    public function index(): array
    {
        $name = $this->params->get('name');
        $parking = $this->point('resolved_parking_map', 'Parking', 'the parking area', 'the parking area');

        if ($parking === null) {
            return [];
        }

        $clinic = $this->context->value('is_mobile_unit')
            ? null
            : $this->point('resolved_parking_clinic_map', 'Clinic', \is_string($name) ? $name : 'the clinic', 'the clinic');

        return $clinic === null ? [$parking] : [$clinic, $parking];
    }

    /**
     * One point, or null when the field in scope holds no usable coordinate.
     *
     * @param  string  $field  The map value to read.
     * @param  string  $label  What the pin marks.
     * @param  string  $destination  Where the directions lead, for the link's accessible name.
     * @param  string  $type  The kind of destination, for the title the link reports to analytics.
     * @return array{lat: float, lng: float, label: string, url: string, link_label: string, type_title: string}|null
     */
    private function point(string $field, string $label, string $destination, string $type): ?array
    {
        $map = $this->context->value($field);
        $lat = \is_array($map) ? ($map['lat'] ?? null) : null;
        $lng = \is_array($map) ? ($map['lng'] ?? null) : null;

        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return null;
        }

        return [
            'lat' => (float) $lat,
            'lng' => (float) $lng,
            'label' => $label,
            'url' => 'https://www.google.com/maps/dir/Current+Location/'.(float) $lat.','.(float) $lng,
            'link_label' => 'Get directions to '.$destination,
            'type_title' => 'Get directions to '.$type,
        ];
    }
}
