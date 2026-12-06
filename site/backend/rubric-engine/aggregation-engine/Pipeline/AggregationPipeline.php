<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AggregationEngine\Pipeline;

use Qoyn\RubricEngine\AggregationEngine\DomainAggregationStatus;
use Qoyn\RubricEngine\AggregationEngine\Enum\AggregationStatus;
use Qoyn\RubricEngine\AggregationEngine\Exception\AggregationDependencyMismatchException;
use Qoyn\RubricEngine\DomainAggregation\DomainEvaluationResult;
use Qoyn\RubricEngine\Runtime\Contract\RubricRepositoryInterface;
use Qoyn\RubricEngine\WeightResolution\Enum\PlaceholderKind;
use Qoyn\RubricEngine\WeightResolution\Enum\ResolutionStatus;
use Qoyn\RubricEngine\WeightResolution\PlaceholderResolutionEntry;
use Qoyn\RubricEngine\WeightResolution\WeightResolutionResult;

/**
 * Sprint 4 Phase 4, responsibility 4 (Aggregation Pipeline): for one
 * submission's DomainEvaluationResult[] (Sprint 3 Phase 4) and the matching
 * WeightResolutionResult (Sprint 4 Phase 3), determine each Domain's
 * weighted-aggregation readiness, per
 * design/Sprint4_Phase1_Weighting_Architecture.md §7.
 *
 * For each Domain: aggregation is blocked unless (a) the Domain's own
 * Weight Placeholder is Resolved, and (b) every one of its contributing,
 * non-Gate criteria's Weight Placeholder is Resolved. Gate Criteria
 * (CriterionModel::$gateCriterion) are structurally outside the Weight
 * Hierarchy (Rubric_Configuration_Schema.md §9's Gate Criterion rule;
 * design/Sprint4_Phase1_Weighting_Architecture.md §5) and are skipped
 * entirely here - never treated as a blocker, never expected to have a
 * Weight Placeholder in the first place.
 *
 * This pipeline never assigns a value, never resolves a placeholder, and
 * never computes a combination - it only cross-references two already-
 * produced inputs and reports. Deterministic: the same
 * DomainEvaluationResult[] and WeightResolutionResult always produce the
 * same ordered list of DomainAggregationStatus, since it holds no mutable
 * state and iterates its inputs' own arrays in their given order.
 */
final class AggregationPipeline
{
    /**
     * @param DomainEvaluationResult[] $domainResults
     * @return DomainAggregationStatus[]
     * @throws AggregationDependencyMismatchException if a Domain or a non-Gate criterion in
     *         $domainResults has no corresponding entry in $weightResolution
     */
    public function run(array $domainResults, WeightResolutionResult $weightResolution, RubricRepositoryInterface $rubric): array
    {
        $domainEntries = $this->indexByDomainId($weightResolution);
        $criterionEntries = $this->indexByCriterionId($weightResolution);

        $statuses = [];
        foreach ($domainResults as $domainResult) {
            $statuses[] = $this->evaluateDomain($domainResult, $domainEntries, $criterionEntries, $rubric);
        }

        return $statuses;
    }

    /**
     * @param array<string, PlaceholderResolutionEntry> $domainEntries
     * @param array<string, PlaceholderResolutionEntry> $criterionEntries
     */
    private function evaluateDomain(
        DomainEvaluationResult $domainResult,
        array $domainEntries,
        array $criterionEntries,
        RubricRepositoryInterface $rubric,
    ): DomainAggregationStatus {
        $blocking = [];

        $domainEntry = $domainEntries[$domainResult->domainId->value] ?? null;
        if ($domainEntry === null) {
            throw new AggregationDependencyMismatchException(
                "No Domain Weight Placeholder resolution entry was found for domainId \"{$domainResult->domainId->value}\" "
                . 'in the given WeightResolutionResult - the DomainEvaluationResult and WeightResolutionResult inputs '
                . 'do not describe the same Project Type / Rubric.'
            );
        }
        if ($domainEntry->resolutionStatus === ResolutionStatus::Unresolved) {
            $blocking[] = $domainEntry;
        }

        foreach ($domainResult->criterionResults as $criterionResult) {
            $criterion = $rubric->findCriterion($criterionResult->criterionId);
            if ($criterion === null) {
                throw new AggregationDependencyMismatchException(
                    "criterionId \"{$criterionResult->criterionId}\" does not resolve to any criterion in the given RubricRepositoryInterface."
                );
            }

            if ($criterion->gateCriterion) {
                // Structurally outside the Weight Hierarchy - never a blocker.
                continue;
            }

            $criterionEntry = $criterionEntries[$criterionResult->criterionId] ?? null;
            if ($criterionEntry === null) {
                throw new AggregationDependencyMismatchException(
                    "No Criterion Weight Placeholder resolution entry was found for criterionId \"{$criterionResult->criterionId}\" "
                    . 'in the given WeightResolutionResult - the DomainEvaluationResult and WeightResolutionResult inputs '
                    . 'do not describe the same Project Type / Rubric.'
                );
            }
            if ($criterionEntry->resolutionStatus === ResolutionStatus::Unresolved) {
                $blocking[] = $criterionEntry;
            }
        }

        return new DomainAggregationStatus(
            domainId: $domainResult->domainId,
            status: $blocking === [] ? AggregationStatus::Ready : AggregationStatus::Blocked,
            blockingEntries: $blocking,
            sourceDomainResult: $domainResult,
        );
    }

    /**
     * @return array<string, PlaceholderResolutionEntry> keyed by DomainId::value
     */
    private function indexByDomainId(WeightResolutionResult $weightResolution): array
    {
        $byDomain = [];
        foreach ($weightResolution->entries as $entry) {
            if ($entry->placeholderKind === PlaceholderKind::Domain) {
                $byDomain[$entry->domainId->value] = $entry;
            }
        }

        return $byDomain;
    }

    /**
     * @return array<string, PlaceholderResolutionEntry> keyed by criterionId
     */
    private function indexByCriterionId(WeightResolutionResult $weightResolution): array
    {
        $byCriterion = [];
        foreach ($weightResolution->entries as $entry) {
            if ($entry->placeholderKind === PlaceholderKind::Criterion) {
                $byCriterion[$entry->criterionId] = $entry;
            }
        }

        return $byCriterion;
    }
}
