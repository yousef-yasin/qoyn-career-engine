<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\FinalEvaluation;

use Qoyn\RubricEngine\AggregationEngine\AggregationResult;
use Qoyn\RubricEngine\FinalEvaluation\Enum\FinalEvaluationStatus;
use Qoyn\RubricEngine\GateCriticalFailure\CriticalFailureResult;
use Qoyn\RubricEngine\GateCriticalFailure\GateEvaluationResult;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;
use Qoyn\RubricEngine\WeightResolution\WeightResolutionResult;

/**
 * Sprint 4 Phase 5, responsibility 3: the single, immutable, top-level
 * output of the Final Evaluation Engine for one submission - the object
 * this phase's own task requires: "Produce one immutable
 * FinalEvaluationResult object."
 *
 * Narrower in scope than
 * design/Sprint4_Phase1_Weighting_Architecture.md §9's own "Final
 * Evaluation Result Model," exactly as this phase's task narrows the
 * combination to four named inputs (Domain Aggregation results, Gate
 * Criteria results, Critical Failure results, Weight Resolution status)
 * rather than §9's full set (which also names Bonus Weight Processing and
 * the Sprint 3 Phase 6 FeedbackReport - neither of which exists as a
 * consumable engine output within this phase's given scope, so neither is
 * referenced here). A future phase may extend this model; extending it is
 * not this phase's task.
 *
 * Every constituent below is the exact instance produced by its own,
 * already-frozen or already-approved engine - never copied, re-derived, or
 * summarized away - per this phase's own task: "Preserve full traceability
 * to every previous engine result."
 * - $aggregationResult: Sprint 4 Phase 4's AggregationResult, which itself
 *   retains Sprint 3 Phase 4's DomainEvaluationResult[] unchanged.
 * - $gateResults: Sprint 3 Phase 5's GateEvaluationResult[], unchanged.
 * - $criticalFailureResults: Sprint 3 Phase 5's CriticalFailureResult[],
 *   unchanged.
 * - $weightResolutionResult: Sprint 4 Phase 3's WeightResolutionResult,
 *   unchanged.
 *
 * Contains no numeric score, weight, percentage, threshold, formula, or
 * grading outcome anywhere - $status and $diagnostics report only whether a
 * complete weighted evaluation is currently possible and, if not, why -
 * never the evaluation itself.
 *
 * Immutable: readonly properties, no setters, `final`. Constructed exactly
 * once, in full, by FinalEvaluationEngine::evaluate() - never mutated
 * in-place thereafter. A re-evaluation (e.g. after a Weighting Profile
 * Registry update in a future Sprint) produces a new instance, mirroring
 * QPES v1.0 Principle 8.5 and every prior Sprint 3/4 result type's own
 * immutability discipline.
 */
final class FinalEvaluationResult
{
    /**
     * @param GateEvaluationResult[] $gateResults the exact Sprint 3 Phase 5 instances given, unchanged
     * @param CriticalFailureResult[] $criticalFailureResults the exact Sprint 3 Phase 5 instances given, unchanged
     */
    public function __construct(
        public readonly ProjectTypeId $projectTypeId,
        public readonly FinalEvaluationStatus $status,
        public readonly AggregationResult $aggregationResult,
        public readonly array $gateResults,
        public readonly array $criticalFailureResults,
        public readonly WeightResolutionResult $weightResolutionResult,
        public readonly FinalEvaluationDiagnostics $diagnostics,
    ) {
    }

    /**
     * Convenience mirror of $status === FinalEvaluationStatus::Ready - the
     * direct answer to this phase's own task: "Report whether a complete
     * weighted evaluation is currently possible." Never true from real data
     * in this build (see FinalEvaluationStatus::Ready's own docblock).
     */
    public function isCompleteWeightedEvaluationPossible(): bool
    {
        return $this->status === FinalEvaluationStatus::Ready;
    }
}
