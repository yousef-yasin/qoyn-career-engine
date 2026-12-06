<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AggregationEngine;

use Qoyn\RubricEngine\AggregationEngine\Enum\AggregationStatus;
use Qoyn\RubricEngine\DomainAggregation\DomainEvaluationResult;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;

/**
 * Sprint 4 Phase 4, responsibility 2: the sole output shape of the
 * Aggregation Engine for one submission's Domain-level aggregation attempt,
 * per the approved design/Sprint4_Phase1_Weighting_Architecture.md §7
 * (Domain Aggregation Strategy) - narrowed to readiness detection only,
 * exactly as this phase scopes it.
 *
 * $domainEvaluationResults is Sprint 3 Phase 4's own output, retained
 * completely unchanged - per QRS v1.0 Chapter 5 §5.10's "domain-level
 * outcomes... retained and reported individually... one never a
 * replacement for the other." This engine never mutates, re-derives, or
 * summarizes it away.
 *
 * Contains no numeric weight, score, percentage, or final grade anywhere -
 * $status and $diagnostics report only whether weighted combination is
 * currently possible and why not, never the combination itself.
 *
 * Immutable: readonly properties, no setters, `final`.
 */
final class AggregationResult
{
    /**
     * @param DomainEvaluationResult[] $domainEvaluationResults the exact Sprint 3 Phase 4 instances given, unchanged
     */
    public function __construct(
        public readonly ProjectTypeId $projectTypeId,
        public readonly AggregationStatus $status,
        public readonly array $domainEvaluationResults,
        public readonly AggregationDiagnostics $diagnostics,
    ) {
    }
}
