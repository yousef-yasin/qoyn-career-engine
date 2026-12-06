<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Runtime\Exception;

/**
 * Thrown by a RubricLoaderInterface implementation when underlying
 * reference-data or taxonomy source data cannot be read or parsed.
 * Declared here as part of the Runtime Foundation's contract surface;
 * no concrete throwing implementation exists yet (Loader logic is
 * out of scope for Sprint 1 Phase 7).
 */
final class RubricLoadException extends \RuntimeException
{
}
