<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\CriterionEvaluation\Exception;

/**
 * Thrown when the EvaluationMethodologyRegistry has no entry for a
 * requested criterionId - an engine-level configuration defect (the
 * Registry is incomplete relative to the criteria a Rubric declares),
 * never a per-Submission evaluation finding.
 */
final class CriterionMethodologyNotFoundException extends \RuntimeException
{
}
