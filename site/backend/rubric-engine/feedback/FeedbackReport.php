<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Feedback;

use Qoyn\RubricEngine\GateCriticalFailure\CriticalFailureResult;
use Qoyn\RubricEngine\GateCriticalFailure\GateEvaluationResult;

/**
 * Sprint 3 Phase 6, responsibility 4: the complete, top-level structured
 * feedback output, per
 * design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §8/§9.
 *
 * $gateOutcomes and $criticalFailureOutcomes are the exact
 * GateEvaluationResult[]/CriticalFailureResult[] instances Sprint 3 Phase
 * 5 produced, preserved unchanged - "Report gate outcomes" and "Report
 * critical-failure status" are satisfied by carrying those results
 * forward, never re-deriving or rewriting them.
 *
 * Contains no numeric score, weight, final-grade figure, AI-generated
 * text, or career/learning-path recommendation anywhere.
 *
 * Immutable: readonly properties, no setters, `final`.
 */
final class FeedbackReport
{
    /**
     * @param DomainFeedback[] $domainFeedback
     * @param GateEvaluationResult[] $gateOutcomes preserved unchanged from Sprint 3 Phase 5
     * @param CriticalFailureResult[] $criticalFailureOutcomes preserved unchanged from Sprint 3 Phase 5
     */
    public function __construct(
        public readonly array $domainFeedback,
        public readonly array $gateOutcomes,
        public readonly array $criticalFailureOutcomes,
    ) {
    }
}
