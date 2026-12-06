<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests;

use Qoyn\RubricEngine\Bootstrap\RubricBootstrap;
use Qoyn\RubricEngine\Loader\RubricLoader;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;
use Qoyn\RubricEngine\Tests\Support\EnginePaths;
use Qoyn\RubricEngine\Tests\Support\Sprint4PipelineBuilder;
use Qoyn\RubricEngine\Validator\RubricValidator;

/**
 * Sprint 4 Phase 6, category 2: Determinism tests for the full Sprint 3/4
 * pipeline - "Verify deterministic behavior," per this phase's own task.
 *
 * Runs the complete pipeline (Evidence through Final Evaluation) twice,
 * from two independently bootstrapped RubricRepositoryInterface instances,
 * against the same fixture Submission, and asserts every stage's
 * structural output is identical - while confirming the two runs never
 * share a single mutable/cached object (no hidden global state), mirroring
 * DeterminismTest's own "two independent bootstraps... must NOT share the
 * same object" discipline one layer up.
 */
final class Sprint4DeterminismTest extends TestCase
{
    private function readyRuntime(): \Qoyn\RubricEngine\Bootstrap\RubricRuntime
    {
        return (new RubricBootstrap(new RubricLoader(EnginePaths::root()), new RubricValidator()))->bootstrap();
    }

    public function testTwoIndependentFullPipelineRunsProduceStructurallyIdenticalOutcomes(): void
    {
        $runA = Sprint4PipelineBuilder::run($this->readyRuntime(), ProjectTypeId::WebApplications);
        $runB = Sprint4PipelineBuilder::run($this->readyRuntime(), ProjectTypeId::WebApplications);

        $this->assertSame($runA->evidenceCollection->count(), $runB->evidenceCollection->count());
        $this->assertSame(count($runA->evidenceCollection->getUnclassifiedArtifacts()), count($runB->evidenceCollection->getUnclassifiedArtifacts()));

        $this->assertSame(count($runA->criterionResults), count($runB->criterionResults));
        $findingsA = array_map(static fn ($r) => $r->criterionId . ':' . $r->finding->value, $runA->criterionResults);
        $findingsB = array_map(static fn ($r) => $r->criterionId . ':' . $r->finding->value, $runB->criterionResults);
        $this->assertSame($findingsA, $findingsB, 'Every criterionId->finding pair must be identical (and identically ordered) across two independent runs.');

        $this->assertSame(count($runA->domainResults), count($runB->domainResults));
        $this->assertSame(count($runA->gateResults), count($runB->gateResults));
        $this->assertSame(count($runA->criticalFailureResults), count($runB->criticalFailureResults));

        $this->assertSame($runA->weightResolution->getTotalCount(), $runB->weightResolution->getTotalCount());
        $this->assertSame($runA->weightResolution->getUnresolvedCount(), $runB->weightResolution->getUnresolvedCount());
        $this->assertSame($runA->weightResolution->getResolvedCount(), $runB->weightResolution->getResolvedCount());

        $this->assertSame($runA->aggregationResult->status, $runB->aggregationResult->status);
        $this->assertSame(
            count($runA->aggregationResult->diagnostics->getBlockedDomains()),
            count($runB->aggregationResult->diagnostics->getBlockedDomains())
        );

        $this->assertSame($runA->finalResult->status, $runB->finalResult->status);
        $this->assertSame($runA->finalResult->diagnostics->getBlockingReasons(), $runB->finalResult->diagnostics->getBlockingReasons());
        $this->assertSame($runA->finalResult->isCompleteWeightedEvaluationPossible(), $runB->finalResult->isCompleteWeightedEvaluationPossible());
    }

    public function testTwoIndependentRunsNeverShareTheSameObjectInstances(): void
    {
        $rubric = $this->readyRuntime();
        $runA = Sprint4PipelineBuilder::run($rubric, ProjectTypeId::WebApplications);
        $runB = Sprint4PipelineBuilder::run($rubric, ProjectTypeId::WebApplications);

        $this->assertNotSame($runA->evidenceCollection, $runB->evidenceCollection, 'Two independent pipeline runs must not share the same EvidenceCollection instance.');
        $this->assertNotSame($runA->weightResolution, $runB->weightResolution, 'Two independent pipeline runs must not share the same WeightResolutionResult instance (no hidden singleton/cache).');
        $this->assertNotSame($runA->aggregationResult, $runB->aggregationResult, 'Two independent pipeline runs must not share the same AggregationResult instance.');
        $this->assertNotSame($runA->finalResult, $runB->finalResult, 'Two independent pipeline runs must not share the same FinalEvaluationResult instance.');
    }

    public function testRepeatedFullPipelineRunsAcrossAllProjectTypesStayStructurallyStable(): void
    {
        $rubric = $this->readyRuntime();

        foreach (ProjectTypeId::cases() as $projectTypeId) {
            $first = Sprint4PipelineBuilder::run($rubric, $projectTypeId);
            $second = Sprint4PipelineBuilder::run($rubric, $projectTypeId);

            $this->assertSame(
                $first->finalResult->status,
                $second->finalResult->status,
                "Project Type {$projectTypeId->value}: FinalEvaluationStatus must be identical across two runs against the same fixture."
            );
        }
    }
}
