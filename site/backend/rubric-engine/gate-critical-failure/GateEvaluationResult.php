<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\GateCriticalFailure;

use Qoyn\RubricEngine\CriterionEvaluation\CriterionEvaluationResult;
use Qoyn\RubricEngine\GateCriticalFailure\Enum\GateStatus;

/**
 * Sprint 3 Phase 5, responsibility 3: one Gate Criterion's outcome, per
 * design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §5 (Gate
 * Criteria Processing) - a Gate Verdict, structural only.
 *
 * Carries the source CriterionEvaluationResult unchanged (never modified,
 * never re-derived) so the original evidence-cited finding remains fully
 * traceable alongside this Gate-specific interpretation of it. Contains no
 * numeric score, weight, percentage, or final-grade contribution.
 *
 * Immutable: readonly properties, no setters, `final`.
 */
final class GateEvaluationResult
{
    public function __construct(
        public readonly string $criterionId,
        public readonly GateStatus $status,
        public readonly ?CriterionEvaluationResult $sourceResult,
        public readonly string $notes,
    ) {
    }
}
