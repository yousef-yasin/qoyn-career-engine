<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\GateCriticalFailure;

use Qoyn\RubricEngine\CriterionEvaluation\CriterionEvaluationResult;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\CriterionFinding;
use Qoyn\RubricEngine\GateCriticalFailure\Enum\CriticalFailureStatus;
use Qoyn\RubricEngine\GateCriticalFailure\Exception\DuplicateCriterionResultException;
use Qoyn\RubricEngine\Runtime\Contract\RubricRepositoryInterface;

/**
 * Concrete implementation of the Critical Failure Engine (Sprint 3 Phase
 * 5), per the approved
 * design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §6 (Critical
 * Failure Processing), narrowed to detection and disclosure only - this
 * phase does not apply any override to a Domain or overall outcome (QRS
 * v1.0 Chapter 5 §5.10 step 7), since that requires the numeric aggregate
 * explicitly out of scope here. It consumes CriterionEvaluationResults
 * Sprint 3 Phase 3 already produced; it never invokes
 * CriterionEvaluationEngine itself and never renders a new judgment.
 *
 * detect() sequences:
 *   1. Reject duplicate criterionId entries in the input outright.
 *   2. Identify every Critical-Failure-eligible criterion the Rubric
 *      declares (CriterionModel::$criticalFailureEligible, Sprint 1 Phase
 *      4 - currently exactly criterionId "63", Academic Integrity /
 *      Originality of Work) via RubricRepositoryInterface, never a
 *      hardcoded criterionId.
 *   3. For each, look up its already-produced CriterionEvaluationResult.
 *   4. Interpret that result (or its absence) into a CriticalFailureStatus.
 *   5. Produce one immutable CriticalFailureResult per eligible criterion.
 *
 * Per QRS v1.0 Chapter 5 §5.5.1: "A Critical Failure finding must always
 * be confirmed by a Human Reviewer before it takes effect." Since Sprint 3
 * Phase 3's HumanReviewerEvaluator is a documented stub that never renders
 * an actual human judgment, this engine can never legitimately produce
 * CriticalFailureStatus::Confirmed - only None or PendingHumanConfirmation
 * are ever emitted, honestly reflecting that no real confirmation
 * mechanism exists yet.
 *
 * Never mutates or discards its input array. Contains no numeric score,
 * weight, percentage, final-grade logic, feedback generation, or AI
 * provider call.
 */
final class CriticalFailureEngine
{
    /**
     * @param CriterionEvaluationResult[] $criterionResults
     * @return CriticalFailureResult[] one per Critical-Failure-eligible criterion the Rubric declares
     * @throws DuplicateCriterionResultException if the same criterionId appears more than once
     */
    public function detect(array $criterionResults, RubricRepositoryInterface $rubric): array
    {
        $resultsById = $this->indexByCriterionId($criterionResults);

        $cfResults = [];
        foreach ($rubric->getAllCriteria() as $criterion) {
            if (!$criterion->criticalFailureEligible) {
                continue;
            }

            $sourceResult = $resultsById[$criterion->criterionId] ?? null;
            [$status, $notes] = $this->deriveCriticalFailureStatus($sourceResult);

            $cfResults[] = new CriticalFailureResult(
                criterionId: $criterion->criterionId,
                status: $status,
                sourceResult: $sourceResult,
                notes: $notes,
            );
        }

        return $cfResults;
    }

    /**
     * @param CriterionEvaluationResult[] $criterionResults
     * @return array<string, CriterionEvaluationResult>
     * @throws DuplicateCriterionResultException
     */
    private function indexByCriterionId(array $criterionResults): array
    {
        $byId = [];
        foreach ($criterionResults as $result) {
            if (isset($byId[$result->criterionId])) {
                throw new DuplicateCriterionResultException(
                    "Duplicate CriterionEvaluationResult supplied for criterionId \"{$result->criterionId}\"."
                );
            }
            $byId[$result->criterionId] = $result;
        }

        return $byId;
    }

    /**
     * @return array{0: CriticalFailureStatus, 1: string}
     */
    private function deriveCriticalFailureStatus(?CriterionEvaluationResult $result): array
    {
        if ($result === null) {
            return [
                CriticalFailureStatus::PendingHumanConfirmation,
                'No evaluation result was supplied for this Critical-Failure-eligible criterion; a concern cannot be ruled out.',
            ];
        }

        return match ($result->finding) {
            CriterionFinding::Negative => [
                CriticalFailureStatus::PendingHumanConfirmation,
                'Finding indicates a possible violation; per QRS Chapter 5 §5.5.1 this requires Human Reviewer '
                . 'confirmation before it can take effect, and no such confirmation exists in this build.',
            ],
            CriterionFinding::Pending => [
                CriticalFailureStatus::PendingHumanConfirmation,
                'This criterion\'s own resolution is still pending Human Reviewer input; a concern cannot yet be ruled out.',
            ],
            CriterionFinding::Positive, CriterionFinding::Inconclusive, CriterionFinding::NotEvaluable => [
                CriticalFailureStatus::None,
                'Finding gives no indication of a Critical Failure (' . $result->finding->value . ').',
            ],
        };
    }
}
