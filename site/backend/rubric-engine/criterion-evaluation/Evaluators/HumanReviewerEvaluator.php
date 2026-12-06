<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\CriterionEvaluation\Evaluators;

use Qoyn\RubricEngine\CriterionEvaluation\CriterionEvaluationResult;
use Qoyn\RubricEngine\CriterionEvaluation\CriterionEvaluator;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\ConfidenceBand;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\CriterionFinding;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\EvaluatorType;
use Qoyn\RubricEngine\CriterionEvaluation\Methodology\CriterionMethodology;

/**
 * The HumanReviewer CriterionEvaluator (QRS v1.0 Chapter 4 §4.0.1/QPES
 * v1.0 §12.3). QPES §12.3 treats Human Judgment as authoritative for the
 * criteria it governs, but that authority requires an actual human
 * reviewer to act - a review-queue/intake mechanism
 * design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §3 explicitly
 * named as future-Sprint work, not this phase's.
 *
 * This evaluator honestly reports that evidence sufficient to route to
 * Human Review exists, and that the human determination is Pending - it
 * never fabricates a human judgment, per this phase's exclusion on
 * deciding pass/fail and Sprint 3 Phase 1's own Failure Conditions
 * guidance.
 */
final class HumanReviewerEvaluator implements CriterionEvaluator
{
    public function evaluate(CriterionMethodology $methodology, array $evidence): CriterionEvaluationResult
    {
        return new CriterionEvaluationResult(
            criterionId: $methodology->criterionId,
            finding: CriterionFinding::Pending,
            evaluatorType: EvaluatorType::HumanReviewer,
            confidenceBand: ConfidenceBand::NotApplicable,
            citedEvidenceIds: array_map(static fn ($e) => $e->evidenceId, $evidence),
            notes: 'Routed to Human Reviewer per this criterion\'s methodology; awaiting a human determination. '
                . 'No human review intake mechanism is implemented in this phase, so this finding remains Pending.',
        );
    }
}
