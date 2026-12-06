<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\GateCriticalFailure\Exception;

/**
 * Thrown when the input to GateCriteriaEngine::process() or
 * CriticalFailureEngine::detect() contains more than one
 * CriterionEvaluationResult for the same criterionId - an ambiguous,
 * invalid input, never silently resolved. This is what makes "duplicate
 * processing is impossible" an enforced guarantee rather than an
 * assumption about well-formed input.
 */
final class DuplicateCriterionResultException extends \RuntimeException
{
}
