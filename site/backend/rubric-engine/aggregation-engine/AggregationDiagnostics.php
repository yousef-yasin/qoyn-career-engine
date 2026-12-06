<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AggregationEngine;

use Qoyn\RubricEngine\AggregationEngine\Enum\AggregationStatus;
use Qoyn\RubricEngine\WeightResolution\PlaceholderResolutionEntry;

/**
 * Sprint 4 Phase 4, responsibility 3: the complete diagnostic report over
 * every Domain the Aggregation Engine inspected for one submission -
 * "report unresolved dependencies preventing aggregation," per this
 * phase's own task.
 *
 * Contains no numeric weight, score, percentage, or final grade - a
 * readiness report only. The accessor methods below are pure,
 * side-effect-free derivations over the immutable $domainStatuses array;
 * none of them store separate, potentially-inconsistent state.
 *
 * Immutable: readonly properties, no setters, `final`.
 */
final class AggregationDiagnostics
{
    /**
     * @param DomainAggregationStatus[] $domainStatuses one per Domain represented in the aggregation attempt
     */
    public function __construct(
        public readonly array $domainStatuses,
    ) {
    }

    public function isAggregationPossible(): bool
    {
        foreach ($this->domainStatuses as $domainStatus) {
            if ($domainStatus->status === AggregationStatus::Blocked) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return DomainAggregationStatus[]
     */
    public function getBlockedDomains(): array
    {
        return array_values(array_filter(
            $this->domainStatuses,
            static fn (DomainAggregationStatus $domainStatus): bool => $domainStatus->status === AggregationStatus::Blocked
        ));
    }

    /**
     * @return PlaceholderResolutionEntry[] every distinct blocking entry across every Domain, in encounter order
     */
    public function getUnresolvedDependencies(): array
    {
        $all = [];
        foreach ($this->domainStatuses as $domainStatus) {
            foreach ($domainStatus->blockingEntries as $entry) {
                $all[] = $entry;
            }
        }

        return $all;
    }

    /**
     * Groups every unresolved dependency by the QRS v1.0 Chapter 5 §5.12
     * Open Numeric Decision it cites, mirroring
     * WeightResolution\WeightResolutionResult::getUnresolvedGroupedByDecisionReference().
     *
     * @return array<string, PlaceholderResolutionEntry[]> keyed by openNumericDecisionReference
     */
    public function getUnresolvedDependenciesGroupedByDecisionReference(): array
    {
        $grouped = [];
        foreach ($this->getUnresolvedDependencies() as $entry) {
            $grouped[$entry->openNumericDecisionReference][] = $entry;
        }

        return $grouped;
    }
}
