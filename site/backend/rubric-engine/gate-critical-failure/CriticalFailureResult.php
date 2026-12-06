<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\GateCriticalFailure;

use Qoyn\RubricEngine\CriterionEvaluation\CriterionEvaluationResult;
use Qoyn\RubricEngine\GateCriticalFailure\Enum\CriticalFailureStatus;

/**
 * Sprint 3 Phase 5, responsibility 4: one Critical-Failure-eligible
 * criterion's detection outcome, per
 * design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §6 (Critical
 * Failure Processing) - detection and disclosure only. This phase does not
 * apply any override to a Domain or overall outcome (that requires the
 * numeric aggregate this phase is explicitly forbidden from producing);
 * it only detects and reports.
 *
 * Carries the source CriterionEvaluationResult unchanged. Contains no
 * numeric score, weight, percentage, or final-grade contribution, and its
 * status can never be Confirmed in this Sprint's build (see
 * Enum\CriticalFailureStatus).
 *
 * Immutable: readonly properties, no setters, `final`.
 */
final class CriticalFailureResult
{
    public function __construct(
        public readonly string $criterionId,
        public readonly CriticalFailureStatus $status,
        public readonly ?CriterionEvaluationResult $sourceResult,
        public readonly string $notes,
    ) {
    }
}
