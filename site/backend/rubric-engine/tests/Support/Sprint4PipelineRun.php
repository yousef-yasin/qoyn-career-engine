<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests\Support;

use Qoyn\RubricEngine\AggregationEngine\AggregationResult;
use Qoyn\RubricEngine\Evidence\EvidenceCollection;
use Qoyn\RubricEngine\Evidence\Submission;
use Qoyn\RubricEngine\FinalEvaluation\FinalEvaluationResult;
use Qoyn\RubricEngine\WeightingProfile\WeightingProfile;
use Qoyn\RubricEngine\WeightResolution\WeightResolutionResult;

/**
 * Sprint 4 Phase 6 test-support object: one immutable bundle holding the
 * exact output of every stage of one full pipeline run (Evidence through
 * Final Evaluation), assembled by Sprint4PipelineBuilder::run().
 *
 * Exists so Phase 6's test classes (End-to-End, Determinism, Immutability,
 * Traceability) can each assert on any intermediate stage's output - not
 * only the final one - without each test file re-wiring the eleven
 * downstream engines itself. This class performs no evaluation of its own;
 * it only carries what Sprint4PipelineBuilder already produced, unchanged.
 *
 * Immutable: readonly properties, no setters, `final`. Test-support code
 * only - not part of the Sprint 4 engine deliverable itself.
 */
final class Sprint4PipelineRun
{
    /**
     * @param \Qoyn\RubricEngine\CriterionEvaluation\CriterionEvaluationResult[] $criterionResults one per criterion in getSupportedCriteriaForProjectType()
     * @param \Qoyn\RubricEngine\DomainAggregation\DomainEvaluationResult[] $domainResults Sprint 3 Phase 4 output
     * @param \Qoyn\RubricEngine\GateCriticalFailure\GateEvaluationResult[] $gateResults Sprint 3 Phase 5 output
     * @param \Qoyn\RubricEngine\GateCriticalFailure\CriticalFailureResult[] $criticalFailureResults Sprint 3 Phase 5 output
     */
    public function __construct(
        public readonly Submission $submission,
        public readonly EvidenceCollection $evidenceCollection,
        public readonly array $criterionResults,
        public readonly array $domainResults,
        public readonly array $gateResults,
        public readonly array $criticalFailureResults,
        public readonly WeightingProfile $weightingProfile,
        public readonly WeightResolutionResult $weightResolution,
        public readonly AggregationResult $aggregationResult,
        public readonly FinalEvaluationResult $finalResult,
    ) {
    }
}
