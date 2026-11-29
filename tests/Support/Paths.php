<?php

declare(strict_types=1);

if (! function_exists('servedResourcePath')) {
    /**
     * Resolve a file under the add-on's `resources/` directory, as a host that keeps no copy of it serves it.
     *
     * The tests read the add-on's shipped fieldsets and views through this, so a path written
     * relative to a host's `resources/` (with or without that prefix) names the add-on's own file.
     *
     * @param  string  $relative  The path relative to `resources/`, with or without that prefix.
     * @return string The absolute path of the file.
     */
    function servedResourcePath(string $relative): string
    {
        // Drop the leading `resources/` a caller may have kept
        $trimmed = preg_replace('#^resources/#', '', $relative) ?? $relative;

        // Build the path inside the add-on
        $path = dirname(__DIR__, 2).'/resources/'.$trimmed;

        // Fail loudly rather than let a caller read a missing file as empty
        if (! is_file($path)) {
            throw new RuntimeException(sprintf('No add-on file at %s (from %s).', $path, $relative));
        }

        return $path;
    }
}
