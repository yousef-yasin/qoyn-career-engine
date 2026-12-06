<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AggregationEngine;

use Qoyn\RubricEngine\AggregationEngine\Enum\AggregationStatus;
use Qoyn\RubricEngine\AggregationEngine\Pipeline\AggregationPipeline;
use Qoyn\RubricEngine\DomainAggregation\DomainEvaluationResult;
use Qoyn\RubricEngine\Runtime\Contract\RubricRepositoryInterface;
use Qoyn\RubricEngine\WeightResolution\WeightResolutionResult;

/**
 * Concrete implementation of the Aggregation Engine (Sprint 4 Phase 4), per
 * the approved design/Sprint4_Phase1_Weighting_Architecture.md §7 (Domain
 * Aggregation Strategy), narrowed to exactly this phase's scope: detecting
 * and reporting whether weighted aggregation is currently possible - never
 * performing it.
 *
 * Consumes Sprint 3 Phase 4's DomainEvaluationResult[] and Sprint 4 Phase
 * 3's WeightResolutionResult for the same Project Type; never invokes
 * DomainAggregationEngine or WeightResolutionEngine itself, and never
 * invents a finding or a placeholder resolution not already produced by
 * those prior phases.
 *
 * Contains no weight assignment, no numeric invention, no score
 * calculation, no percentage, no final grade, and no placeholder
 * resolution of any kind. Deterministic: the same inputs always produce a
 * byte-identical AggregationResult, since this engine holds no mutable
 * state and AggregationPipeline is itself a pure function of its input.
 */
final class AggregationEngine
{
    public function __construct(
        private readonly AggregationPipeline $pipeline = new AggregationPipeline(),
    ) {
    }

    /**
     * @param DomainEvaluationResult[] $domainResults Sprint 3 Phase 4 output for one submission
     */
    public function aggregate(
        array $domainResults,
        WeightResolutionResult $weightResolution,
        RubricRepositoryInterface $rubric,
    ): AggregationResult {
        $domainStatuses = $this->pipeline->run($domainResults, $weightResolution, $rubric);
        $diagnostics = new AggregationDiagnostics($domainStatuses);

        return new AggregationResult(
            projectTypeId: $weightResolution->projectTypeId,
            status: $diagnostics->isAggregationPossible() ? AggregationStatus::Ready : AggregationStatus::Blocked,
            domainEvaluationResults: $domainResults,
            diagnostics: $diagnostics,
        );
    }
}
