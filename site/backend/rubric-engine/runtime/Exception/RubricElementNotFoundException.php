<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Runtime\Exception;

/**
 * Thrown by a strict (non-nullable-returning) lookup against an
 * already-loaded rubric object graph when the requested identifier does
 * not resolve to any loaded object. Purely a data-integrity signal; carries
 * no evaluation, scoring, or weighting meaning.
 */
final class RubricElementNotFoundException extends \RuntimeException
{
}
