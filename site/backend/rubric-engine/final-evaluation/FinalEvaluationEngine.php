<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\FinalEvaluation;

use Qoyn\RubricEngine\AggregationEngine\AggregationResult;
use Qoyn\RubricEngine\FinalEvaluation\Enum\FinalEvaluationStatus;
use Qoyn\RubricEngine\FinalEvaluation\Exception\FinalEvaluationInputMismatchException;
use Qoyn\RubricEngine\FinalEvaluation\Pipeline\FinalEvaluationPipeline;
use Qoyn\RubricEngine\GateCriticalFailure\CriticalFailureResult;
use Qoyn\RubricEngine\GateCriticalFailure\GateEvaluationResult;
use Qoyn\RubricEngine\WeightResolution\WeightResolutionResult;

/**
 * Concrete implementation of the Final Evaluation Engine (Sprint 4 Phase 5),
 * per this phase's own task and the approved
 * design/Sprint4_Phase1_Weighting_Architecture.md §8 (Overall Evaluation
 * Strategy) and §9 (Final Evaluation Result Model), narrowed to exactly this
 * phase's scope.
 *
 * Combines four already-produced engine results for one submission:
 * - Domain Aggregation results: Sprint 4 Phase 4's AggregationResult.
 * - Gate Criteria results: Sprint 3 Phase 5's GateEvaluationResult[].
 * - Critical Failure results: Sprint 3 Phase 5's CriticalFailureResult[].
 * - Weight Resolution status: Sprint 4 Phase 3's WeightResolutionResult.
 *
 * This engine never invokes AggregationEngine, GateCriteriaEngine,
 * CriticalFailureEngine, or WeightResolutionEngine itself - it consumes
 * their outputs only, mirroring the layer-separation discipline every prior
 * Sprint 3/4 engine already established (Sprint 3 Review Finding: "no
 * engine instantiates or calls another engine"). It never invents a Gate
 * outcome, a Critical Failure finding, a Domain Aggregation readiness
 * determination, or a Weight Placeholder resolution not already produced by
 * those prior phases.
 *
 * Contains no numeric weight, score, percentage, threshold, formula, or
 * grading logic of any kind, and makes no AI, API, database, UI, or
 * dashboard call. Deterministic: the same four inputs always produce a
 * byte-identical FinalEvaluationResult, since this engine holds no mutable
 * state and FinalEvaluationPipeline is itself a pure function of its input.
 */
final class FinalEvaluationEngine
{
    public function __construct(
        private readonly FinalEvaluationPipeline $pipeline = new FinalEvaluationPipeline(),
    ) {
    }

    /**
     * @param GateEvaluationResult[] $gateResults Sprint 3 Phase 5 output for one submission
     * @param CriticalFailureResult[] $criticalFailureResults Sprint 3 Phase 5 output for one submission
     * @throws FinalEvaluationInputMismatchException if $aggregationResult and $weightResolution
     *         do not carry the same ProjectTypeId
     */
    public function evaluate(
        AggregationResult $aggregationResult,
        array $gateResults,
        array $criticalFailureResults,
        WeightResolutionResult $weightResolution,
    ): FinalEvaluationResult {
        $this->assertSameProjectType($aggregationResult, $weightResolution);

        $diagnostics = $this->pipeline->run($aggregationResult, $gateResults, $criticalFailureResults, $weightResolution);

        return new FinalEvaluationResult(
            projectTypeId: $aggregationResult->projectTypeId,
            status: $this->deriveStatus($diagnostics),
            aggregationResult: $aggregationResult,
            gateResults: $gateResults,
            criticalFailureResults: $criticalFailureResults,
            weightResolutionResult: $weightResolution,
            diagnostics: $diagnostics,
        );
    }

    private function assertSameProjectType(AggregationResult $aggregationResult, WeightResolutionResult $weightResolution): void
    {
        if ($aggregationResult->projectTypeId !== $weightResolution->projectTypeId) {
            throw new FinalEvaluationInputMismatchException(
                "AggregationResult projectTypeId \"{$aggregationResult->projectTypeId->value}\" does not match "
                . "WeightResolutionResult projectTypeId \"{$weightResolution->projectTypeId->value}\" - "
                . 'the given inputs do not describe the same Project Type / Rubric.'
            );
        }
    }

    /**
     * Priority order matches design doc §5/§8's own Gate-first sequencing
     * (QRS v1.0 Chapter 5 §5.10 step 1's short-circuit): a Gate failure is
     * checked, and reported, before Gate-pending, before weighting
     * completeness - never the reverse, and never merged into one check.
     */
    private function deriveStatus(FinalEvaluationDiagnostics $diagnostics): FinalEvaluationStatus
    {
        if ($diagnostics->failingGates !== []) {
            return FinalEvaluationStatus::GateFailed;
        }

        if ($diagnostics->pendingGates !== []) {
            return FinalEvaluationStatus::GatePending;
        }

        if (!$diagnostics->isCompleteWeightedEvaluationPossible()) {
            return FinalEvaluationStatus::WeightingUnresolved;
        }

        return FinalEvaluationStatus::Ready;
    }
}
