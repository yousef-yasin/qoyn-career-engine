<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests\Support;

use Qoyn\RubricEngine\AggregationEngine\AggregationEngine;
use Qoyn\RubricEngine\CriterionEvaluation\CriterionEvaluationEngine;
use Qoyn\RubricEngine\CriterionEvaluation\Methodology\EvaluationMethodologyRegistry;
use Qoyn\RubricEngine\Evidence\EvidenceProcessingPipeline;
use Qoyn\RubricEngine\Evidence\Requirements\CriterionEvidenceRequirements;
use Qoyn\RubricEngine\Evidence\Submission;
use Qoyn\RubricEngine\DomainAggregation\DomainAggregationEngine;
use Qoyn\RubricEngine\FinalEvaluation\FinalEvaluationEngine;
use Qoyn\RubricEngine\GateCriticalFailure\CriticalFailureEngine;
use Qoyn\RubricEngine\GateCriticalFailure\GateCriteriaEngine;
use Qoyn\RubricEngine\Runtime\Contract\RubricRepositoryInterface;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;
use Qoyn\RubricEngine\WeightingProfile\WeightingProfileRegistry;
use Qoyn\RubricEngine\WeightResolution\WeightResolutionEngine;

/**
 * Sprint 4 Phase 6 test-support object: assembles the complete, real
 * pipeline this phase's task names, in order -
 *
 *   Evidence -> Criterion Evaluation -> Domain Aggregation ->
 *   Gate Criteria + Critical Failure -> Weighting Profile ->
 *   Weight Resolution -> Aggregation Engine -> Final Evaluation Engine
 *
 * - against a real, on-disk sample Submission (fixtures/sample-submission/)
 * and a real, already-bootstrapped RubricRepositoryInterface (Loader ->
 * Validator -> Bootstrap, Sprint 1/2), for one given ProjectTypeId.
 *
 * This class never invents a shortcut, a mock, or a hand-built intermediate
 * result: every stage below calls the exact same frozen, approved engine a
 * real caller would, in the exact same order, with no engine invoking
 * another engine itself - only this test-support builder sequences them,
 * mirroring the wiring RubricBootstrap itself uses one layer down (Sprint 2
 * Phase 3). Deterministic: the same RubricRepositoryInterface, ProjectTypeId,
 * and Submission root always produce a structurally identical
 * Sprint4PipelineRun, since every engine it calls is itself deterministic
 * (see each engine's own docblock) and this builder holds no state of its
 * own.
 *
 * Test-support code only - not part of the Sprint 4 engine deliverable
 * itself, and never invoked by any of runtime/, loader/, validator/,
 * bootstrap/, evidence/, criterion-evaluation/, domain-aggregation/,
 * gate-critical-failure/, weighting-profile/, weight-resolution/,
 * aggregation-engine/, or final-evaluation/.
 */
final class Sprint4PipelineBuilder
{
    public static function sampleSubmissionRoot(): string
    {
        return EnginePaths::root() . '/tests/fixtures/sample-submission';
    }

    public static function run(RubricRepositoryInterface $rubric, ProjectTypeId $projectTypeId, ?string $submissionRoot = null): Sprint4PipelineRun
    {
        $root = EnginePaths::root();

        // Stage: Evidence (Sprint 3 Phase 2).
        $submission = new Submission(
            submissionId: 'sprint4-phase6-fixture-' . $projectTypeId->value,
            projectTypeId: $projectTypeId,
            rootPath: $submissionRoot ?? self::sampleSubmissionRoot(),
        );
        $evidenceCollection = (new EvidenceProcessingPipeline())->process($submission, $rubric);

        // Stage: Criterion Evaluation (Sprint 3 Phase 3) - one call per
        // criterion the governing Project Type supports, exactly as a real
        // caller would drive CriterionEvaluationEngine (Sprint 3 Phase 1 §3:
        // "Evaluates exactly ONE criterion per call").
        $methodologyRegistry = new EvaluationMethodologyRegistry(
            $root . '/criterion-evaluation/reference-data/criterion-evaluation-methodology.json',
            new CriterionEvidenceRequirements($root . '/evidence/reference-data/criterion-evidence-requirements.json'),
        );
        $criterionEngine = new CriterionEvaluationEngine($methodologyRegistry);

        $criterionResults = [];
        foreach ($rubric->getSupportedCriteriaForProjectType($projectTypeId) as $criterion) {
            $criterionResults[] = $criterionEngine->evaluate($evidenceCollection, $criterion->criterionId);
        }

        // Stage: Domain Aggregation (Sprint 3 Phase 4).
        $domainResults = (new DomainAggregationEngine())->aggregate($criterionResults, $rubric);

        // Stage: Gate Criteria + Critical Failure (Sprint 3 Phase 5).
        $gateResults = (new GateCriteriaEngine())->process($criterionResults, $rubric);
        $criticalFailureResults = (new CriticalFailureEngine())->detect($criterionResults, $rubric);

        // Stage: Weighting Profile (Sprint 4 Phase 2).
        $weightingProfile = (new WeightingProfileRegistry($rubric))->getWeightingProfile($projectTypeId);

        // Stage: Weight Resolution (Sprint 4 Phase 3).
        $weightResolution = (new WeightResolutionEngine())->resolve($weightingProfile);

        // Stage: Aggregation Engine (Sprint 4 Phase 4).
        $aggregationResult = (new AggregationEngine())->aggregate($domainResults, $weightResolution, $rubric);

        // Stage: Final Evaluation Engine (Sprint 4 Phase 5).
        $finalResult = (new FinalEvaluationEngine())->evaluate($aggregationResult, $gateResults, $criticalFailureResults, $weightResolution);

        return new Sprint4PipelineRun(
            submission: $submission,
            evidenceCollection: $evidenceCollection,
            criterionResults: $criterionResults,
            domainResults: $domainResults,
            gateResults: $gateResults,
            criticalFailureResults: $criticalFailureResults,
            weightingProfile: $weightingProfile,
            weightResolution: $weightResolution,
            aggregationResult: $aggregationResult,
            finalResult: $finalResult,
        );
    }
}
