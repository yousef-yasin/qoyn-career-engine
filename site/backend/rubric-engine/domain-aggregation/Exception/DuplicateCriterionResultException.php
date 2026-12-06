<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\DomainAggregation\Exception;

/**
 * Thrown when the input to DomainAggregationEngine::aggregate() contains
 * more than one CriterionEvaluationResult for the same criterionId - an
 * ambiguous, invalid input (which of the two should be preserved?), never
 * silently resolved by picking one and discarding the other. This is what
 * makes "no duplicate Criterion appears" an enforced guarantee rather than
 * an assumption about well-formed input.
 */
final class DuplicateCriterionResultException extends \RuntimeException
{
}
