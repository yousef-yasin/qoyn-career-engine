<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Feedback;

use Qoyn\RubricEngine\CriterionEvaluation\Enum\CriterionFinding;
use Qoyn\RubricEngine\DomainAggregation\DomainEvaluationResult;
use Qoyn\RubricEngine\Feedback\Enum\FeedbackCategory;
use Qoyn\RubricEngine\GateCriticalFailure\CriticalFailureResult;
use Qoyn\RubricEngine\GateCriticalFailure\GateEvaluationResult;

/**
 * Concrete implementation of the Feedback Engine (Sprint 3 Phase 6), per
 * the approved design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §8
 * (Feedback Generation), narrowed to structured data only - no natural-
 * language synthesis, no AI provider call, no career/learning-path
 * recommendation, all explicitly excluded from this phase.
 *
 * The Feedback generation pipeline (responsibility 5) is this class's own
 * generate() method, sequencing:
 *   1. Consume existing evaluation results - Sprint 3 Phase 4's
 *      DomainEvaluationResult[] (which already preserves every contributing
 *      CriterionEvaluationResult from Phase 3) and Sprint 3 Phase 5's
 *      GateEvaluationResult[]/CriticalFailureResult[] - taken exactly as
 *      given; this engine never invokes any prior phase's engine itself
 *      and never invents a finding.
 *   2. For each Domain, derive one CriterionFeedback per contributing
 *      CriterionEvaluationResult, mapping its already-finalized finding to
 *      a feedback category (Strength/Weakness/Pending) without judging it
 *      further.
 *   3. Group those into one DomainFeedback per Domain, carrying its
 *      already-computed domain-level finding forward unchanged.
 *   4. Carry Sprint 3 Phase 5's Gate and Critical Failure results forward
 *      unchanged into the final FeedbackReport.
 *
 * Never mutates any CriterionEvaluationResult, DomainEvaluationResult,
 * GateEvaluationResult, or CriticalFailureResult it is given - all are
 * referenced directly, never copied-with-changes. Contains no numeric
 * score, weight, percentage, final-grade logic, or AI provider call.
 */
final class FeedbackEngine
{
    /**
     * @param DomainEvaluationResult[] $domainResults Sprint 3 Phase 4 output
     * @param GateEvaluationResult[] $gateResults Sprint 3 Phase 5 output
     * @param CriticalFailureResult[] $criticalFailureResults Sprint 3 Phase 5 output
     */
    public function generate(array $domainResults, array $gateResults, array $criticalFailureResults): FeedbackReport
    {
        $domainFeedback = [];
        foreach ($domainResults as $domainResult) {
            $criterionFeedback = [];
            foreach ($domainResult->criterionResults as $criterionResult) {
                $criterionFeedback[] = new CriterionFeedback(
                    criterionId: $criterionResult->criterionId,
                    category: $this->deriveCategory($criterionResult->finding),
                    citedEvidenceIds: $criterionResult->citedEvidenceIds,
                    notes: $criterionResult->notes,
                    sourceResult: $criterionResult,
                );
            }

            $domainFeedback[] = new DomainFeedback(
                domainId: $domainResult->domainId,
                domainFinding: $domainResult->finding,
                criterionFeedback: $criterionFeedback,
            );
        }

        return new FeedbackReport(
            domainFeedback: $domainFeedback,
            gateOutcomes: $gateResults,
            criticalFailureOutcomes: $criticalFailureResults,
        );
    }

    private function deriveCategory(CriterionFinding $finding): FeedbackCategory
    {
        return match ($finding) {
            CriterionFinding::Positive => FeedbackCategory::Strength,
            CriterionFinding::Negative => FeedbackCategory::Weakness,
            CriterionFinding::Pending, CriterionFinding::Inconclusive, CriterionFinding::NotEvaluable => FeedbackCategory::Pending,
        };
    }
}
