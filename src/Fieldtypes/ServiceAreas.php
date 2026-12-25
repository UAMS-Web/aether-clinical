<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Fieldtypes;

use Statamic\Fieldtypes\Grid;

/**
 * The location's service-area grid, which also opens a list saved before the grid existed.
 *
 * A mobile unit's `service_areas` was a list of plain strings before UAMS-Web/aether-clinical#314
 * made it a grid of `name`, `place_id` and `place_id_checked` rows. The Grid fieldtype reads each
 * row as an array and errors on a string, so the edit form for a location still holding the earlier
 * shape failed to open. Here each string becomes a row named for it, with no place ID, and saving
 * writes the grid shape. A row already an array is left as it is.
 */
class ServiceAreas extends Grid
{
    /**
     * The handle the location blueprint names.
     *
     * @var string
     */
    protected static $handle = 'clinical_service_areas';

    /**
     * Keep the fieldtype out of the Control Panel's list of types an editor can add to a blueprint.
     *
     * @var bool
     */
    protected $selectable = false;

    /**
     * Prepare the stored rows for the Control Panel, naming a row for each earlier plain string.
     *
     * @param  mixed  $data  The stored rows: arrays, or strings from before the grid.
     * @return array<array-key, mixed> The rows the grid component reads.
     */
    #[\Override]
    public function preProcess($data)
    {
        // Wrap a plain string as the row it stands for, and drop a blank one
        $rows = collect(is_array($data) ? $data : [])
            ->map(static fn (mixed $row): mixed => is_string($row) ? ['name' => $row] : $row)
            ->reject(static fn (mixed $row): bool => $row === [] || (is_array($row) && ($row['name'] ?? null) === ''))
            ->all();

        /** @var array<array-key, mixed> $prepared */
        $prepared = parent::preProcess(array_values($rows));

        return $prepared;
    }
}
