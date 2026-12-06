<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\FinalEvaluation;

use Qoyn\RubricEngine\AggregationEngine\AggregationDiagnostics;
use Qoyn\RubricEngine\GateCriticalFailure\CriticalFailureResult;
use Qoyn\RubricEngine\GateCriticalFailure\GateEvaluationResult;
use Qoyn\RubricEngine\WeightResolution\PlaceholderResolutionEntry;

/**
 * Sprint 4 Phase 5, responsibility 2: the complete diagnostic report over
 * why a complete weighted evaluation is, or is not, currently possible for
 * one submission - "if weighting is unresolved, expose clear diagnostics
 * explaining why," per this phase's own task.
 *
 * Combines four already-produced diagnostic sources without re-deriving any
 * of them:
 * - $failingGates / $pendingGates: the exact Sprint 3 Phase 5
 *   GateEvaluationResult instances whose status is Failed / Pending.
 * - $aggregationDiagnostics: Sprint 4 Phase 4's own AggregationDiagnostics
 *   instance, unchanged - per-Domain blocking detail (Domain and
 *   Criterion-level Weight Placeholders only).
 * - $unresolvedWeightEntries: every Unresolved PlaceholderResolutionEntry
 *   (Sprint 4 Phase 3) across the *entire* WeightingProfile for this Project
 *   Type - Domain, Criterion, Bonus, and Overall alike. This deliberately
 *   overlaps with $aggregationDiagnostics for Domain/Criterion entries (both
 *   describe the same underlying facts at different granularities); it is
 *   the only source that also covers Bonus and Overall placeholders, which
 *   Domain Aggregation never inspects. A "complete" weighted evaluation
 *   requires the Overall Weight Placeholder to be resolved too, not only
 *   every Domain's - this is why both sources are kept, not collapsed.
 * - $criticalFailureDisclosures: every Sprint 3 Phase 5 CriticalFailureResult
 *   whose status is not None - full disclosure per QRS v1.0 Chapter 5
 *   §5.5.1 rule 5 ("each individually disclosed"). Never treated as a
 *   blocker of $isCompleteWeightedEvaluationPossible(): a confirmed Critical
 *   Failure is an override applied to an eventual Verdict (design doc §6),
 *   not a precondition for whether weighted aggregation is possible - and
 *   `Confirmed` is structurally unreachable in this build regardless (see
 *   `GateCriticalFailure\Enum\CriticalFailureStatus`).
 *
 * Contains no numeric weight, score, percentage, threshold, or grading logic
 * anywhere - a readiness/diagnostic report only, mirroring
 * `AggregationEngine\AggregationDiagnostics` and
 * `WeightResolution\WeightResolutionResult`'s own established shape and
 * naming conventions one layer up.
 *
 * Immutable: readonly properties, no setters, `final`. The accessor methods
 * below are pure, side-effect-free derivations over the immutable
 * constructor arguments; none of them store separate, potentially
 * inconsistent state.
 */
final class FinalEvaluationDiagnostics
{
    /**
     * @param GateEvaluationResult[] $failingGates every given GateEvaluationResult whose status is Failed
     * @param GateEvaluationResult[] $pendingGates every given GateEvaluationResult whose status is Pending
     * @param PlaceholderResolutionEntry[] $unresolvedWeightEntries every Unresolved entry across the full WeightResolutionResult
     * @param CriticalFailureResult[] $criticalFailureDisclosures every given CriticalFailureResult whose status is not None
     */
    public function __construct(
        public readonly array $failingGates,
        public readonly array $pendingGates,
        public readonly AggregationDiagnostics $aggregationDiagnostics,
        public readonly array $unresolvedWeightEntries,
        public readonly array $criticalFailureDisclosures,
    ) {
    }

    /**
     * True only when every Gate Criterion Passed, Domain Aggregation is
     * Ready for every Domain, and every Weight Placeholder in the full
     * Weighting Profile (Domain, Criterion, Bonus, Overall) is Resolved.
     * Never true from real data in this build - QRS Chapter 6 does not
     * exist - exactly as `AggregationDiagnostics::isAggregationPossible()`
     * and `WeightResolutionResult::isFullyResolved()`, which this method
     * composes, are themselves never true from real data yet.
     */
    public function isCompleteWeightedEvaluationPossible(): bool
    {
        return $this->failingGates === []
            && $this->pendingGates === []
            && $this->aggregationDiagnostics->isAggregationPossible()
            && $this->unresolvedWeightEntries === [];
    }

    /**
     * One human-readable line per distinct blocking condition currently in
     * effect, in the same priority order FinalEvaluationEngine checks them.
     * Empty only when isCompleteWeightedEvaluationPossible() is true.
     *
     * @return string[]
     */
    public function getBlockingReasons(): array
    {
        $reasons = [];

        if ($this->failingGates !== []) {
            $reasons[] = sprintf(
                '%d Gate Criterion/Criteria failed, which halts evaluation entirely - no further aggregation is attempted.',
                count($this->failingGates)
            );
        }

        if ($this->pendingGates !== []) {
            $reasons[] = sprintf(
                '%d Gate Criterion/Criteria are still Pending; evaluation cannot proceed until every Gate Criterion resolves to Passed or Failed.',
                count($this->pendingGates)
            );
        }

        if (!$this->aggregationDiagnostics->isAggregationPossible()) {
            $reasons[] = sprintf(
                '%d Domain(s) are Blocked because their own Domain Weight Placeholder, or a contributing criterion\'s Weight Placeholder, is still Unresolved.',
                count($this->aggregationDiagnostics->getBlockedDomains())
            );
        }

        if ($this->unresolvedWeightEntries !== []) {
            $reasons[] = sprintf(
                '%d Weight Placeholder(s) remain Unresolved across the Weighting Profile (Domain, Criterion, Bonus, and/or Overall) - QRS Chapter 6 has not yet assigned any Weight value.',
                count($this->unresolvedWeightEntries)
            );
        }

        return $reasons;
    }

    /**
     * Groups every Unresolved Weight Placeholder entry (the full-profile
     * set, §see $unresolvedWeightEntries) by the QRS v1.0 Chapter 5 §5.12
     * Open Numeric Decision it cites, mirroring
     * `WeightResolutionResult::getUnresolvedGroupedByDecisionReference()`
     * and `AggregationDiagnostics::getUnresolvedDependenciesGroupedByDecisionReference()`
     * one layer up, so a caller can see, at a glance across the whole final
     * evaluation, which deferred decisions are blocking the most.
     *
     * @return array<string, PlaceholderResolutionEntry[]> keyed by openNumericDecisionReference
     */
    public function getUnresolvedGroupedByDecisionReference(): array
    {
        $grouped = [];
        foreach ($this->unresolvedWeightEntries as $entry) {
            $grouped[$entry->openNumericDecisionReference][] = $entry;
        }

        return $grouped;
    }
}
