<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\GateCriticalFailure;

use Qoyn\RubricEngine\CriterionEvaluation\CriterionEvaluationResult;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\CriterionFinding;
use Qoyn\RubricEngine\GateCriticalFailure\Enum\GateStatus;
use Qoyn\RubricEngine\GateCriticalFailure\Exception\DuplicateCriterionResultException;
use Qoyn\RubricEngine\Runtime\Contract\RubricRepositoryInterface;

/**
 * Concrete implementation of the Gate Criteria Engine (Sprint 3 Phase 5),
 * per the approved
 * design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §5 (Gate
 * Criteria Processing), narrowed to exactly this phase's scope: this
 * engine consumes CriterionEvaluationResults Sprint 3 Phase 3 already
 * produced - it never invokes CriterionEvaluationEngine itself, never
 * collects evidence, and never renders a new judgment of its own. It only
 * interprets an already-finalized finding through the Gate lens.
 *
 * The Gate processing pipeline (responsibility 5) is this class's own
 * process() method, sequencing:
 *   1. Reject duplicate criterionId entries in the input outright.
 *   2. Identify every Gate Criterion the Rubric declares
 *      (CriterionModel::$gateCriterion, Sprint 1 Phase 4 - currently
 *      exactly criterionId "4", Build & Execution Success) via
 *      RubricRepositoryInterface, never a hardcoded criterionId.
 *   3. For each, look up its already-produced CriterionEvaluationResult in
 *      the given input (if any).
 *   4. Interpret that result (or its absence) into a GateStatus - never
 *      inventing a finding, only re-expressing an existing one.
 *   5. Produce one immutable GateEvaluationResult per Gate Criterion.
 *
 * Never mutates or discards its input array - the given
 * CriterionEvaluationResult[] (and any DomainEvaluationResult[] a caller
 * holds alongside it) remain fully intact and usable after process()
 * returns. Contains no numeric score, weight, percentage, final-grade
 * logic, feedback generation, or AI provider call.
 */
final class GateCriteriaEngine
{
    /**
     * @param CriterionEvaluationResult[] $criterionResults
     * @return GateEvaluationResult[] one per Gate Criterion the Rubric declares
     * @throws DuplicateCriterionResultException if the same criterionId appears more than once
     */
    public function process(array $criterionResults, RubricRepositoryInterface $rubric): array
    {
        $resultsById = $this->indexByCriterionId($criterionResults);

        $gateResults = [];
        foreach ($rubric->getAllCriteria() as $criterion) {
            if (!$criterion->gateCriterion) {
                continue;
            }

            $sourceResult = $resultsById[$criterion->criterionId] ?? null;
            [$status, $notes] = $this->deriveGateStatus($sourceResult);

            $gateResults[] = new GateEvaluationResult(
                criterionId: $criterion->criterionId,
                status: $status,
                sourceResult: $sourceResult,
                notes: $notes,
            );
        }

        return $gateResults;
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
     * @return array{0: GateStatus, 1: string}
     */
    private function deriveGateStatus(?CriterionEvaluationResult $result): array
    {
        if ($result === null) {
            return [GateStatus::Pending, 'No evaluation result was supplied for this Gate Criterion.'];
        }

        return match ($result->finding) {
            CriterionFinding::Positive => [
                GateStatus::Passed,
                'Gate Criterion evidence confirms the required condition was met.',
            ],
            CriterionFinding::Negative => [
                GateStatus::Failed,
                'Gate Criterion evidence indicates the required condition was not met.',
            ],
            CriterionFinding::NotEvaluable => [
                GateStatus::Pending,
                'Gate evidence missing: ' . ($result->notEvaluableReason ?? 'Minimum Evidence Required was not met.'),
            ],
            CriterionFinding::Pending, CriterionFinding::Inconclusive => [
                GateStatus::Pending,
                'Gate Criterion result is not yet conclusive (' . $result->finding->value . ').',
            ],
        };
    }
}
