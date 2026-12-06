<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\CriterionEvaluation;

use Qoyn\RubricEngine\CriterionEvaluation\Enum\ConfidenceBand;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\CriterionFinding;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\EvaluatorType;
use Qoyn\RubricEngine\CriterionEvaluation\Evaluators\HumanReviewerEvaluator;
use Qoyn\RubricEngine\CriterionEvaluation\Evaluators\HybridEvaluator;
use Qoyn\RubricEngine\CriterionEvaluation\Evaluators\ObjectiveEngineEvaluator;
use Qoyn\RubricEngine\CriterionEvaluation\Evaluators\UnavailableAIEvaluator;
use Qoyn\RubricEngine\CriterionEvaluation\Methodology\EvaluationMethodologyRegistry;
use Qoyn\RubricEngine\Evidence\EvidenceCollection;

/**
 * Concrete implementation of the Criterion Evaluation Engine (Sprint 3
 * Phase 3), per the approved
 * design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §3 (Criterion
 * Evaluation Pipeline).
 *
 * Evaluates exactly ONE criterion per call - responsibility 5, the
 * criterion-level evaluation pipeline, is this class's own evaluate()
 * method, sequencing:
 *   1. Load its Evaluation Methodology  -> EvaluationMethodologyRegistry
 *   2. Select this criterion's candidate evidence -> EvidenceCollection::getForCriterion()
 *   3. Re-filter to only evidence matching this criterion's declared
 *      required Evidence Types (defensive - "unsupported evidence is
 *      rejected cleanly", independent of whether Sprint 3 Phase 2's own
 *      association already agreed)
 *   4. Check the Minimum Evidence Required floor (QRS Ch.4 §4.0.7); if
 *      unmet, finalize as NotEvaluable and stop - no CriterionEvaluator is
 *      ever invoked on insufficient evidence
 *   5. Dispatch to the CriterionEvaluator matching the methodology's
 *      declared evaluatorType
 *   6. Return the resulting CriterionEvaluationResult
 *
 * Contains no Domain Aggregation, no weight/score calculation, no Gate
 * Criteria processing, no Critical Failure processing, no feedback
 * generation, and calls no AI provider - all explicitly excluded from this
 * phase and reserved for later ones. Deterministic: the same
 * EvidenceCollection and criterionId always produce an identical
 * CriterionEvaluationResult.
 */
final class CriterionEvaluationEngine
{
    public function __construct(
        private readonly EvaluationMethodologyRegistry $registry,
        private readonly ObjectiveEngineEvaluator $objectiveEngineEvaluator = new ObjectiveEngineEvaluator(),
        private readonly UnavailableAIEvaluator $aiEvaluator = new UnavailableAIEvaluator(),
        private readonly HumanReviewerEvaluator $humanReviewerEvaluator = new HumanReviewerEvaluator(),
        private readonly ?HybridEvaluator $hybridEvaluator = null,
    ) {
    }

    public function evaluate(EvidenceCollection $evidenceCollection, string $criterionId): CriterionEvaluationResult
    {
        // Step 1: Load its Evaluation Methodology.
        $methodology = $this->registry->getMethodology($criterionId);

        // Step 2: Select this criterion's candidate evidence.
        $candidateEvidence = $evidenceCollection->getForCriterion($criterionId);

        // Step 3: Re-filter to only evidence matching this criterion's
        // declared required Evidence Types - unsupported/irrelevant evidence
        // present in the collection is excluded cleanly here, never causing
        // an error.
        $relevantEvidence = array_values(array_filter(
            $candidateEvidence,
            static fn ($e) => in_array($e->evidenceType, $methodology->evidenceTypes, true)
        ));

        // Step 4: Minimum Evidence Required floor (QRS Ch.4 §4.0.7 / QRS
        // Ch.5 §5.6). Unmet evidence is a routine, expected, reported
        // outcome - never an exception.
        if (count($relevantEvidence) === 0) {
            return new CriterionEvaluationResult(
                criterionId: $criterionId,
                finding: CriterionFinding::NotEvaluable,
                evaluatorType: $methodology->evaluatorType,
                confidenceBand: ConfidenceBand::NotApplicable,
                citedEvidenceIds: [],
                notes: 'No qualifying evidence was found for this criterion.',
                notEvaluableReason: "Minimum Evidence Required not met: {$methodology->minimumEvidenceRequired}",
            );
        }

        // Step 5: Dispatch to the CriterionEvaluator matching this
        // criterion's declared Evaluator category.
        $evaluator = match ($methodology->evaluatorType) {
            EvaluatorType::ObjectiveEngine => $this->objectiveEngineEvaluator,
            EvaluatorType::AIEvaluator => $this->aiEvaluator,
            EvaluatorType::HumanReviewer => $this->humanReviewerEvaluator,
            EvaluatorType::Hybrid => $this->hybridEvaluator ?? new HybridEvaluator(
                $this->objectiveEngineEvaluator,
                $this->aiEvaluator,
                $this->humanReviewerEvaluator,
            ),
        };

        // Step 6: Produce one immutable CriterionEvaluationResult.
        return $evaluator->evaluate($methodology, $relevantEvidence);
    }
}
