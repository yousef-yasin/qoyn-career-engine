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
 * A deliberate placeholder for the AIEvaluator category (QRS v1.0 Chapter
 * 4 §4.0.1/QPES v1.0 §12.2), used only because this phase is explicitly
 * forbidden from calling any AI provider.
 *
 * This class NEVER calls an AI provider, model, or prompt of any kind. It
 * exists purely so that criteria whose methodology declares AIEvaluator
 * can still be routed through the CriterionEvaluationEngine without a
 * crash - producing an honest "Pending, no AI Evaluator available" result
 * rather than fabricating a finding. The real AI Evaluator implementation
 * is the Extension Point
 * design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §10 already
 * designed and explicitly deferred; this class is a conforming, inert
 * stand-in until that extension point is filled by a future Sprint,
 * satisfying the CriterionEvaluator contract identically so no caller-side
 * change will be needed when it is replaced.
 */
final class UnavailableAIEvaluator implements CriterionEvaluator
{
    public function evaluate(CriterionMethodology $methodology, array $evidence): CriterionEvaluationResult
    {
        return new CriterionEvaluationResult(
            criterionId: $methodology->criterionId,
            finding: CriterionFinding::Pending,
            evaluatorType: EvaluatorType::AIEvaluator,
            confidenceBand: ConfidenceBand::NotApplicable,
            citedEvidenceIds: array_map(static fn ($e) => $e->evidenceId, $evidence),
            notes: 'This criterion\'s methodology declares an AI Evaluator, but no AI Evaluator implementation is '
                . 'registered in this build (Sprint 3 Phase 3 explicitly excludes calling any AI provider). '
                . 'See design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §10 for the extension point a future '
                . 'Sprint must fill.',
        );
    }
}
