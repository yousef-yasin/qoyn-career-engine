<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\DomainAggregation;

use Qoyn\RubricEngine\CriterionEvaluation\CriterionEvaluationResult;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\CriterionFinding;
use Qoyn\RubricEngine\DomainAggregation\Exception\CriterionNotFoundException;
use Qoyn\RubricEngine\DomainAggregation\Exception\DuplicateCriterionResultException;
use Qoyn\RubricEngine\Runtime\Contract\RubricRepositoryInterface;
use Qoyn\RubricEngine\Runtime\Enum\DomainId;

/**
 * Concrete implementation of the Domain Aggregation Engine (Sprint 3
 * Phase 4), per the approved
 * design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §4 (Domain
 * Aggregation Pipeline), narrowed to exactly this phase's scope: grouping
 * and qualitative domain-level summarization only - no Required/Bonus
 * partitioning, no N/A sub-case distinction, and no numeric combination,
 * all reserved for a later phase.
 *
 * The Domain aggregation pipeline (responsibility 3) is this class's own
 * aggregate() method, sequencing:
 *   1. Accept CriterionEvaluationResults - taken exactly as given; this
 *      engine never invokes CriterionEvaluationEngine itself and never
 *      invents a result for a criterion that was not supplied.
 *   2. Resolve each result's owning Domain via RubricRepositoryInterface
 *      (Sprint 1/2, read-only) - the single source of truth for
 *      criterionId -> domainId, so a criterion can never be grouped into
 *      more than one Domain.
 *   3. Group results by Domain, rejecting (not silently resolving) any
 *      duplicate criterionId in the input.
 *   4. Derive one qualitative, non-numeric finding per Domain from its
 *      grouped CriterionEvaluationResults.
 *   5. Produce one immutable DomainEvaluationResult per represented Domain,
 *      each preserving every one of its contributing CriterionEvaluationResults
 *      in full.
 *
 * Contains no weight/percentage/score calculation, no Gate Criteria
 * processing, no Critical Failure processing, no overall project
 * evaluation, no feedback generation, and calls no AI provider. Only
 * Domains actually represented in the given results are produced - this
 * engine never fabricates a result, or a Domain entry, for a criterion it
 * was not given.
 */
final class DomainAggregationEngine
{
    /**
     * @param CriterionEvaluationResult[] $criterionResults
     * @return DomainEvaluationResult[] one per Domain represented in $criterionResults
     * @throws CriterionNotFoundException if a result's criterionId is unknown to $rubric
     * @throws DuplicateCriterionResultException if the same criterionId appears more than once
     */
    public function aggregate(array $criterionResults, RubricRepositoryInterface $rubric): array
    {
        /** @var array<string, CriterionEvaluationResult[]> $byDomain keyed by DomainId::value */
        $byDomain = [];
        $seenCriterionIds = [];

        foreach ($criterionResults as $result) {
            if (isset($seenCriterionIds[$result->criterionId])) {
                throw new DuplicateCriterionResultException(
                    "Duplicate CriterionEvaluationResult supplied for criterionId \"{$result->criterionId}\"."
                );
            }
            $seenCriterionIds[$result->criterionId] = true;

            $criterion = $rubric->findCriterion($result->criterionId);
            if ($criterion === null) {
                throw new CriterionNotFoundException(
                    "criterionId \"{$result->criterionId}\" does not resolve to any criterion in the given RubricRepositoryInterface."
                );
            }

            $byDomain[$criterion->domainId->value][] = $result;
        }

        $domainResults = [];
        foreach ($byDomain as $domainValue => $resultsForDomain) {
            $domainResults[] = new DomainEvaluationResult(
                domainId: DomainId::from($domainValue),
                finding: $this->deriveDomainFinding($resultsForDomain),
                criterionResults: $resultsForDomain,
            );
        }

        return $domainResults;
    }

    /**
     * Derives one qualitative Domain-level finding from its contributing
     * Criterion-level findings, per QRS v1.0 Chapter 5 §5.6's N/A-exclusion
     * philosophy (NotEvaluable criteria are excluded from the resolving
     * basis, never defaulted to a value) applied qualitatively, and the
     * same conservative "least-resolved-wins" precedence
     * CriterionEvaluation\Evaluators\HybridEvaluator (Sprint 3 Phase 3)
     * already applies at the sub-part level - kept consistent across the
     * engine family: Pending > Negative > Positive-only-if-unanimous >
     * Inconclusive, with an all-NotEvaluable Domain reported as
     * NotEvaluable itself. This is a QOYN Design Decision (QRS v1.0 does
     * not itself define a domain-level blending algorithm); it produces no
     * numeric value of any kind.
     *
     * @param CriterionEvaluationResult[] $resultsForDomain
     */
    private function deriveDomainFinding(array $resultsForDomain): CriterionFinding
    {
        $resolvable = array_values(array_filter(
            $resultsForDomain,
            static fn (CriterionEvaluationResult $r) => $r->finding !== CriterionFinding::NotEvaluable
        ));

        if ($resolvable === []) {
            return CriterionFinding::NotEvaluable;
        }

        $findings = array_map(static fn (CriterionEvaluationResult $r) => $r->finding, $resolvable);

        if (in_array(CriterionFinding::Pending, $findings, true)) {
            return CriterionFinding::Pending;
        }

        if (in_array(CriterionFinding::Negative, $findings, true)) {
            return CriterionFinding::Negative;
        }

        $allPositive = count(array_filter(
            $findings,
            static fn (CriterionFinding $f) => $f === CriterionFinding::Positive
        )) === count($findings);

        return $allPositive ? CriterionFinding::Positive : CriterionFinding::Inconclusive;
    }
}
