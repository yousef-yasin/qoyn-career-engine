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
 * The Hybrid CriterionEvaluator (QRS v1.0 Chapter 4 §4.0.1): sequences a
 * criterion's declared sub-parts, dispatching each to the base evaluator
 * matching its own evaluatorType (never nested Hybrid, per
 * Rubric_Configuration_Schema.md §10 rule 12), and blends their findings
 * into one overall result.
 *
 * Blending rule (a QOYN Design Decision for this phase - QRS Chapter 4
 * does not itself define a blending algorithm, only that sub-parts exist):
 * if any sub-part is Pending, the whole criterion is Pending (it cannot be
 * more resolved than its least-resolved sub-part); otherwise if any
 * sub-part is Negative, the whole is Negative; otherwise Positive only if
 * every sub-part is Positive; otherwise Inconclusive. This is a
 * conservative, evidence-preserving rule - it never reports Positive
 * unless every sub-part actually did, per Sprint 3 Phase 1's explicit
 * warning that "a Hybrid criterion whose first sub-part fails must not
 * silently skip to the next sub-part with fabricated input." Any
 * weighting between sub-parts (QRS Ch.5 §5.1 Level 4) remains explicitly
 * out of scope for this phase.
 */
final class HybridEvaluator implements CriterionEvaluator
{
    public function __construct(
        private readonly ObjectiveEngineEvaluator $objectiveEngineEvaluator,
        private readonly UnavailableAIEvaluator $aiEvaluator,
        private readonly HumanReviewerEvaluator $humanReviewerEvaluator,
    ) {
    }

    public function evaluate(CriterionMethodology $methodology, array $evidence): CriterionEvaluationResult
    {
        $subResults = [];
        foreach ($methodology->subParts as $subPart) {
            $delegate = match ($subPart->evaluatorType) {
                EvaluatorType::ObjectiveEngine => $this->objectiveEngineEvaluator,
                EvaluatorType::AIEvaluator => $this->aiEvaluator,
                EvaluatorType::HumanReviewer => $this->humanReviewerEvaluator,
                EvaluatorType::Hybrid => throw new \LogicException(
                    "Criterion \"{$methodology->criterionId}\" declares a nested Hybrid sub-part (\"{$subPart->subPartId}\"), which is not permitted."
                ),
            };
            $subResults[$subPart->subPartId] = $delegate->evaluate($methodology, $evidence);
        }

        $findings = array_map(static fn (CriterionEvaluationResult $r) => $r->finding, $subResults);
        $allPositive = $findings !== [] && count(array_filter(
            $findings,
            static fn (CriterionFinding $f) => $f === CriterionFinding::Positive
        )) === count($findings);

        $overallFinding = match (true) {
            in_array(CriterionFinding::Pending, $findings, true) => CriterionFinding::Pending,
            in_array(CriterionFinding::Negative, $findings, true) => CriterionFinding::Negative,
            $allPositive => CriterionFinding::Positive,
            default => CriterionFinding::Inconclusive,
        };

        $citedEvidenceIds = [];
        foreach ($subResults as $r) {
            $citedEvidenceIds = array_merge($citedEvidenceIds, $r->citedEvidenceIds);
        }
        $citedEvidenceIds = array_values(array_unique($citedEvidenceIds));

        $subPartSummary = implode('; ', array_map(
            static fn (string $id, CriterionEvaluationResult $r) => "{$id}={$r->finding->value} ({$r->evaluatorType->value})",
            array_keys($subResults),
            array_values($subResults)
        ));

        return new CriterionEvaluationResult(
            criterionId: $methodology->criterionId,
            finding: $overallFinding,
            evaluatorType: EvaluatorType::Hybrid,
            confidenceBand: ConfidenceBand::Blended,
            citedEvidenceIds: $citedEvidenceIds,
            notes: "Blended from sub-parts: {$subPartSummary}.",
        );
    }
}
