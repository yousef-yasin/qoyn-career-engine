<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\FinalEvaluation\Pipeline;

use Qoyn\RubricEngine\AggregationEngine\AggregationResult;
use Qoyn\RubricEngine\FinalEvaluation\FinalEvaluationDiagnostics;
use Qoyn\RubricEngine\GateCriticalFailure\CriticalFailureResult;
use Qoyn\RubricEngine\GateCriticalFailure\Enum\CriticalFailureStatus;
use Qoyn\RubricEngine\GateCriticalFailure\Enum\GateStatus;
use Qoyn\RubricEngine\GateCriticalFailure\GateEvaluationResult;
use Qoyn\RubricEngine\WeightResolution\WeightResolutionResult;

/**
 * Sprint 4 Phase 5, responsibility 4 (Final Evaluation Pipeline): for one
 * submission's Sprint 4 Phase 4 AggregationResult, Sprint 3 Phase 5
 * GateEvaluationResult[] and CriticalFailureResult[], and Sprint 4 Phase 3
 * WeightResolutionResult, classify every Gate outcome and Critical Failure
 * disclosure and assemble the complete FinalEvaluationDiagnostics.
 *
 * This pipeline never assigns a value, never resolves a placeholder, never
 * overrides a Gate or Critical Failure finding, and never computes a
 * combination or score - it only partitions and cross-references four
 * already-produced inputs and reports. Deterministic: the same four inputs
 * always produce the same FinalEvaluationDiagnostics, since this pipeline
 * holds no mutable state and `array_filter`/`array_values` over the given
 * arrays are themselves pure, order-preserving operations.
 */
final class FinalEvaluationPipeline
{
    public function run(
        AggregationResult $aggregationResult,
        array $gateResults,
        array $criticalFailureResults,
        WeightResolutionResult $weightResolution,
    ): FinalEvaluationDiagnostics {
        return new FinalEvaluationDiagnostics(
            failingGates: $this->filterGatesByStatus($gateResults, GateStatus::Failed),
            pendingGates: $this->filterGatesByStatus($gateResults, GateStatus::Pending),
            aggregationDiagnostics: $aggregationResult->diagnostics,
            unresolvedWeightEntries: $weightResolution->getUnresolvedEntries(),
            criticalFailureDisclosures: $this->filterCriticalFailureDisclosures($criticalFailureResults),
        );
    }

    /**
     * @param GateEvaluationResult[] $gateResults
     * @return GateEvaluationResult[]
     */
    private function filterGatesByStatus(array $gateResults, GateStatus $status): array
    {
        return array_values(array_filter(
            $gateResults,
            static fn (GateEvaluationResult $gate): bool => $gate->status === $status
        ));
    }

    /**
     * Every CriticalFailureResult whose status is not None - full
     * disclosure per QRS v1.0 Chapter 5 §5.5.1 rule 5, regardless of
     * whether it is Confirmed (structurally unreachable in this build) or
     * merely PendingHumanConfirmation.
     *
     * @param CriticalFailureResult[] $criticalFailureResults
     * @return CriticalFailureResult[]
     */
    private function filterCriticalFailureDisclosures(array $criticalFailureResults): array
    {
        return array_values(array_filter(
            $criticalFailureResults,
            static fn (CriticalFailureResult $cf): bool => $cf->status !== CriticalFailureStatus::None
        ));
    }
}
