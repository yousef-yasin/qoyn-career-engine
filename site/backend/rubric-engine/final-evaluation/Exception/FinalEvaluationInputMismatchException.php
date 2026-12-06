<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\FinalEvaluation\Exception;

/**
 * Thrown when a given AggregationResult (Sprint 4 Phase 4) and a given
 * WeightResolutionResult (Sprint 4 Phase 3) do not carry the same
 * ProjectTypeId - meaning the two inputs handed to FinalEvaluationEngine do
 * not describe the same submission's Project Type / Rubric, or one of them
 * was built from a different run than the other.
 *
 * This mirrors `AggregationEngine\Exception\AggregationDependencyMismatchException`
 * exactly (Sprint 4 Phase 4's own cross-input consistency check), applied
 * one layer higher. Always an engine-level defect - never a per-Submission
 * finding - since a correctly-assembled pair of inputs for one evaluation
 * run can never legitimately disagree on ProjectTypeId.
 */
final class FinalEvaluationInputMismatchException extends \RuntimeException
{
}
