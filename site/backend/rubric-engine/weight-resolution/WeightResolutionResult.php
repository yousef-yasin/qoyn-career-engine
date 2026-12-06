<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\WeightResolution;

use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;
use Qoyn\RubricEngine\WeightResolution\Enum\ResolutionStatus;

/**
 * Sprint 4 Phase 3, responsibility 2: the sole output shape of the Weight
 * Resolution Engine for one Project Type - every PlaceholderResolutionEntry
 * produced by inspecting that Project Type's WeightingProfile (Sprint 4
 * Phase 2), preserved in full.
 *
 * Contains no numeric weight, no score, no aggregate, and no formula of any
 * kind - a resolution-status report only. The accessor methods below are
 * pure, side-effect-free derivations over the immutable $entries array;
 * none of them store separate, potentially-inconsistent state.
 *
 * Immutable: readonly properties, no setters, `final`.
 */
final class WeightResolutionResult
{
    /**
     * @param PlaceholderResolutionEntry[] $entries every placeholder inspected for this Project Type
     */
    public function __construct(
        public readonly ProjectTypeId $projectTypeId,
        public readonly array $entries,
    ) {
    }

    /**
     * @return PlaceholderResolutionEntry[]
     */
    public function getUnresolvedEntries(): array
    {
        return array_values(array_filter(
            $this->entries,
            static fn (PlaceholderResolutionEntry $entry): bool => $entry->resolutionStatus === ResolutionStatus::Unresolved
        ));
    }

    /**
     * @return PlaceholderResolutionEntry[]
     */
    public function getResolvedEntries(): array
    {
        return array_values(array_filter(
            $this->entries,
            static fn (PlaceholderResolutionEntry $entry): bool => $entry->resolutionStatus === ResolutionStatus::Resolved
        ));
    }

    public function isFullyResolved(): bool
    {
        return $this->getUnresolvedEntries() === [];
    }

    public function getTotalCount(): int
    {
        return count($this->entries);
    }

    public function getUnresolvedCount(): int
    {
        return count($this->getUnresolvedEntries());
    }

    public function getResolvedCount(): int
    {
        return count($this->getResolvedEntries());
    }

    /**
     * Groups every unresolved entry by the QRS v1.0 Chapter 5 §5.12 Open
     * Numeric Decision it cites, so a caller can see, at a glance, which
     * deferred decisions are blocking the most placeholders.
     *
     * @return array<string, PlaceholderResolutionEntry[]> keyed by openNumericDecisionReference
     */
    public function getUnresolvedGroupedByDecisionReference(): array
    {
        $grouped = [];
        foreach ($this->getUnresolvedEntries() as $entry) {
            $grouped[$entry->openNumericDecisionReference][] = $entry;
        }

        return $grouped;
    }
}
