<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AggregationEngine;

use Qoyn\RubricEngine\AggregationEngine\Enum\AggregationStatus;
use Qoyn\RubricEngine\DomainAggregation\DomainEvaluationResult;
use Qoyn\RubricEngine\Runtime\Enum\DomainId;
use Qoyn\RubricEngine\WeightResolution\PlaceholderResolutionEntry;

/**
 * One Domain's weighted-aggregation readiness, per
 * design/Sprint4_Phase1_Weighting_Architecture.md §7 - a diagnostic finding,
 * never a computed outcome.
 *
 * $sourceDomainResult is the exact Sprint 3 Phase 4 DomainEvaluationResult
 * instance this status was derived from, retained unchanged for
 * traceability. $blockingEntries lists every PlaceholderResolutionEntry
 * (Sprint 4 Phase 3) - the Domain's own and/or any of its non-Gate
 * contributing criteria's - that is still Unresolved; each is the exact
 * instance Sprint 4 Phase 3's WeightResolutionEngine already produced,
 * never copied or re-derived. Empty only when $status is `Ready`.
 *
 * Immutable: readonly properties, no setters, `final`.
 */
final class DomainAggregationStatus
{
    /**
     * @param PlaceholderResolutionEntry[] $blockingEntries
     */
    public function __construct(
        public readonly DomainId $domainId,
        public readonly AggregationStatus $status,
        public readonly array $blockingEntries,
        public readonly DomainEvaluationResult $sourceDomainResult,
    ) {
    }
}
