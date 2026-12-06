<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\DomainAggregation\Exception;

/**
 * Thrown when a given CriterionEvaluationResult's criterionId does not
 * resolve to any criterion in the loaded RubricRepositoryInterface - an
 * engine-level defect (a result was produced for a criterion the Rubric
 * itself does not recognize), never a per-Submission finding.
 */
final class CriterionNotFoundException extends \RuntimeException
{
}
