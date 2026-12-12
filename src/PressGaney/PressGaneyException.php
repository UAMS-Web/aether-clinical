<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\PressGaney;

use RuntimeException;

/**
 * A Press Ganey call that could not be completed.
 *
 * The message names the step and the HTTP status and never a URL, because the
 * token call carries the Application Secret in its query string.
 */
final class PressGaneyException extends RuntimeException {}
