<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests;

use Qoyn\RubricEngine\Bootstrap\RubricBootstrap;
use Qoyn\RubricEngine\Evidence\Enum\EvidenceType;
use Qoyn\RubricEngine\FinalEvaluation\Enum\FinalEvaluationStatus;
use Qoyn\RubricEngine\GateCriticalFailure\Enum\GateStatus;
use Qoyn\RubricEngine\Loader\RubricLoader;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;
use Qoyn\RubricEngine\Tests\Support\EnginePaths;
use Qoyn\RubricEngine\Tests\Support\Sprint4PipelineBuilder;
use Qoyn\RubricEngine\Validator\RubricValidator;

/**
 * Sprint 4 Phase 6, category 1: End-to-end pipeline integration tests.
 *
 * Exercises the full, real, wired-together pipeline named by this phase's
 * own task -
 *
 *   Loader -> Validator -> Bootstrap -> Evidence -> Criterion Evaluation ->
 *   Domain Aggregation -> Gate Criteria -> Critical Failure ->
 *   Weighting Profile -> Weight Resolution -> Aggregation Engine ->
 *   Final Evaluation Engine
 *
 * - against the real canonical rubric and a real, on-disk sample
 * Submission (fixtures/sample-submission/). No fakes, spies, or hand-built
 * intermediate results: every stage runs its exact frozen, approved engine,
 * mirroring EndToEndStartupTest's own "no fakes or spies" discipline one
 * layer up.
 */
final class Sprint4EndToEndPipelineTest extends TestCase
{
    private function readyRuntime(): \Qoyn\RubricEngine\Bootstrap\RubricRuntime
    {
        return (new RubricBootstrap(new RubricLoader(EnginePaths::root()), new RubricValidator()))->bootstrap();
    }

    public function testFullPipelineRunsWithoutErrorForEveryProjectType(): void
    {
        $rubric = $this->readyRuntime();

        foreach (ProjectTypeId::cases() as $projectTypeId) {
            $run = Sprint4PipelineBuilder::run($rubric, $projectTypeId);

            $this->assertInstanceOf(
                \Qoyn\RubricEngine\FinalEvaluation\FinalEvaluationResult::class,
                $run->finalResult,
                "Project Type {$projectTypeId->value}: the full pipeline must reach a FinalEvaluationResult without throwing."
            );
            $this->assertSame($projectTypeId, $run->finalResult->projectTypeId);
        }
    }

    public function testEvidenceLayerDiscoversAndClassifiesTheFixtureSubmission(): void
    {
        $rubric = $this->readyRuntime();
        $run = Sprint4PipelineBuilder::run($rubric, ProjectTypeId::WebApplications);

        $this->assertGreaterThan(0, $run->evidenceCollection->count(), 'The fixture submission must yield at least one classified EvidenceObject.');
        $this->assertGreaterThan(0, count($run->evidenceCollection->getByType(EvidenceType::DocumentaryEvidence)), 'README.md must classify as DocumentaryEvidence.');
        $this->assertGreaterThan(0, count($run->evidenceCollection->getByType(EvidenceType::StructuralEvidence)), 'src/App.php must classify as StructuralEvidence.');
        $this->assertGreaterThan(0, count($run->evidenceCollection->getByType(EvidenceType::BehavioralExecutionEvidence)), 'test-results.txt must classify as BehavioralExecutionEvidence (filename pattern beats extension).');
        $this->assertGreaterThan(0, count($run->evidenceCollection->getByType(EvidenceType::ComparativeBenchmarkEvidence)), 'benchmark_results.json must classify as ComparativeBenchmarkEvidence (filename pattern beats extension).');
        $this->assertCount(1, $run->evidenceCollection->getUnclassifiedArtifacts(), 'notes.xyz must be discovered but left unclassified (no matching rule).');
    }

    public function testCriterionEvaluationProducesExactlyOneResultPerSupportedCriterion(): void
    {
        $rubric = $this->readyRuntime();
        $run = Sprint4PipelineBuilder::run($rubric, ProjectTypeId::WebApplications);

        $supportedCount = count($rubric->getSupportedCriteriaForProjectType(ProjectTypeId::WebApplications));
        $this->assertCount($supportedCount, $run->criterionResults, 'Criterion Evaluation must produce exactly one CriterionEvaluationResult per criterion the Project Type supports - no omissions, no duplicates.');

        $seenCriterionIds = array_map(static fn ($r) => $r->criterionId, $run->criterionResults);
        $this->assertCount(count(array_unique($seenCriterionIds)), $seenCriterionIds, 'No criterionId may appear more than once across the CriterionEvaluationResult set.');
    }

    public function testDomainAggregationGroupsEverySuppliedCriterionIntoARepresentedDomain(): void
    {
        $rubric = $this->readyRuntime();
        $run = Sprint4PipelineBuilder::run($rubric, ProjectTypeId::WebApplications);

        $totalCriterionResultsAcrossDomains = 0;
        foreach ($run->domainResults as $domainResult) {
            $totalCriterionResultsAcrossDomains += count($domainResult->criterionResults);
        }

        $this->assertSame(
            count($run->criterionResults),
            $totalCriterionResultsAcrossDomains,
            'Every CriterionEvaluationResult given to Domain Aggregation must be grouped into exactly one Domain - no criterion may be dropped or double-counted.'
        );
    }

    public function testGateCriteriaEngineProducesExactlyOneResultForTheKnownGateCriterion(): void
    {
        $rubric = $this->readyRuntime();
        $run = Sprint4PipelineBuilder::run($rubric, ProjectTypeId::WebApplications);

        $gateEntries = array_values(array_filter($run->gateResults, static fn ($g) => $g->criterionId === '4'));
        $this->assertCount(1, $gateEntries, 'Gate Criteria processing must produce exactly one GateEvaluationResult for criterionId "4" (Build & Execution Success).');
        $this->assertTrue(
            in_array($gateEntries[0]->status, [GateStatus::Passed, GateStatus::Failed, GateStatus::Pending], true),
            'GateEvaluationResult::$status must be one of the three declared GateStatus cases.'
        );
    }

    public function testCriticalFailureEngineProducesExactlyOneResultForTheKnownCriticalFailureCriterion(): void
    {
        $rubric = $this->readyRuntime();
        $run = Sprint4PipelineBuilder::run($rubric, ProjectTypeId::WebApplications);

        $cfEntries = array_values(array_filter($run->criticalFailureResults, static fn ($c) => $c->criterionId === '63'));
        $this->assertCount(1, $cfEntries, 'Critical Failure detection must produce exactly one CriticalFailureResult for criterionId "63" (Academic Integrity).');
    }

    public function testWeightingProfileAndWeightResolutionAreWiredForTheSameProjectType(): void
    {
        $rubric = $this->readyRuntime();
        $run = Sprint4PipelineBuilder::run($rubric, ProjectTypeId::WebApplications);

        $this->assertSame(ProjectTypeId::WebApplications, $run->weightingProfile->projectTypeId);
        $this->assertSame(ProjectTypeId::WebApplications, $run->weightResolution->projectTypeId);
        $this->assertGreaterThan(0, $run->weightResolution->getTotalCount(), 'Weight Resolution must report at least one Weight Placeholder entry.');
    }

    public function testAggregationEngineReportsBlockedGivenNoAssignedWeightsExistYet(): void
    {
        $rubric = $this->readyRuntime();
        $run = Sprint4PipelineBuilder::run($rubric, ProjectTypeId::WebApplications);

        // Honest, expected production state: QRS Chapter 6 does not exist, so
        // no Weight Placeholder this build loads is ever Assigned.
        $this->assertFalse($run->aggregationResult->diagnostics->isAggregationPossible(), 'Aggregation must report Blocked, not Ready, since no Weight Placeholder is Assigned in this build.');
    }

    public function testFinalEvaluationEngineReportsWeightingUnresolvedOrAGateBlockGivenTheFixtureSubmission(): void
    {
        $rubric = $this->readyRuntime();
        $run = Sprint4PipelineBuilder::run($rubric, ProjectTypeId::WebApplications);

        // The fixture submission's evidence is sparse relative to 74
        // criteria's real evidence requirements, so most criteria resolve
        // NotEvaluable/Pending rather than Positive - this is the realistic,
        // honest production shape (no Chapter 6, minimal evidence), not a
        // forced happy path. Whatever the Gate's own outcome, the pipeline
        // must reach a definite, well-typed status - never an exception.
        $this->assertTrue(
            in_array($run->finalResult->status, [FinalEvaluationStatus::GateFailed, FinalEvaluationStatus::GatePending, FinalEvaluationStatus::WeightingUnresolved], true),
            'With no assigned Weight Placeholders in this build, FinalEvaluationStatus::Ready must never be reached from real data.'
        );
        $this->assertFalse($run->finalResult->isCompleteWeightedEvaluationPossible());
        $this->assertGreaterThan(0, count($run->finalResult->diagnostics->getBlockingReasons()), 'A non-Ready FinalEvaluationResult must always explain at least one blocking reason.');
    }
}
