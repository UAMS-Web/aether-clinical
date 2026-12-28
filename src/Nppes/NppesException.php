<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Nppes;

use RuntimeException;

/**
 * A registry lookup that could not be completed, so nothing is known about the NPI.
 *
 * It is never thrown for an NPI the registry answered about, including one it has no record of.
 */
final class NppesException extends RuntimeException {}
