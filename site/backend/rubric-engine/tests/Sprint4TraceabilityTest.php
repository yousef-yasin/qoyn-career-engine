<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests;

use Qoyn\RubricEngine\Bootstrap\RubricBootstrap;
use Qoyn\RubricEngine\Loader\RubricLoader;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;
use Qoyn\RubricEngine\Tests\Support\EnginePaths;
use Qoyn\RubricEngine\Tests\Support\Sprint4PipelineBuilder;
use Qoyn\RubricEngine\Tests\Support\Sprint4PipelineRun;
use Qoyn\RubricEngine\Validator\RubricValidator;

/**
 * Sprint 4 Phase 6, category 4: Traceability tests - "Verify traceability,"
 * per this phase's own task.
 *
 * Every engine in this pipeline documents that it retains its inputs "as
 * the exact instance given," never a copy or a re-derivation. This suite
 * proves that claim with identity (===) assertions at every hop, from
 * Criterion Evaluation through the Final Evaluation Result - not merely
 * structural/value equality, which would pass even if an engine silently
 * cloned or rebuilt an object with the same field values.
 */
final class Sprint4TraceabilityTest extends TestCase
{
    private function readyRuntime(): \Qoyn\RubricEngine\Bootstrap\RubricRuntime
    {
        return (new RubricBootstrap(new RubricLoader(EnginePaths::root()), new RubricValidator()))->bootstrap();
    }

    private function run(): Sprint4PipelineRun
    {
        return Sprint4PipelineBuilder::run($this->readyRuntime(), ProjectTypeId::WebApplications);
    }

    public function testDomainAggregationRetainsTheExactCriterionEvaluationResultInstances(): void
    {
        $run = $this->run();

        $byCriterionId = [];
        foreach ($run->criterionResults as $result) {
            $byCriterionId[$result->criterionId] = $result;
        }

        foreach ($run->domainResults as $domainResult) {
            foreach ($domainResult->criterionResults as $criterionResult) {
                $this->assertSame(
                    $byCriterionId[$criterionResult->criterionId],
                    $criterionResult,
                    "DomainEvaluationResult for domain {$domainResult->domainId->value} must retain the exact CriterionEvaluationResult instance for criterionId {$criterionResult->criterionId}, not a copy."
                );
            }
        }
    }

    public function testAggregationResultRetainsTheExactDomainEvaluationResultArrayGiven(): void
    {
        $run = $this->run();

        $this->assertSame(
            $run->domainResults,
            $run->aggregationResult->domainEvaluationResults,
            'AggregationResult::$domainEvaluationResults must be the exact array of DomainEvaluationResult instances given to AggregationEngine::aggregate(), unchanged.'
        );
    }

    public function testAggregationDiagnosticsSourceDomainResultIsTheExactInstance(): void
    {
        $run = $this->run();

        $byDomainId = [];
        foreach ($run->domainResults as $domainResult) {
            $byDomainId[$domainResult->domainId->value] = $domainResult;
        }

        foreach ($run->aggregationResult->diagnostics->domainStatuses as $domainStatus) {
            $this->assertSame(
                $byDomainId[$domainStatus->domainId->value],
                $domainStatus->sourceDomainResult,
                "DomainAggregationStatus for domain {$domainStatus->domainId->value} must retain the exact source DomainEvaluationResult instance."
            );
        }
    }

    public function testAggregationDiagnosticsBlockingEntriesAreExactWeightResolutionInstances(): void
    {
        $run = $this->run();

        $this->assertGreaterThan(0, count($run->aggregationResult->diagnostics->getUnresolvedDependencies()), 'Precondition: this build must have at least one unresolved dependency to make this traceability check meaningful.');

        foreach ($run->aggregationResult->diagnostics->getUnresolvedDependencies() as $entry) {
            $this->assertTrue(
                in_array($entry, $run->weightResolution->entries, true),
                'Every blocking PlaceholderResolutionEntry reported by AggregationDiagnostics must be one of the exact instances WeightResolutionResult already produced, never a copy.'
            );
        }
    }

    public function testFinalEvaluationResultRetainsTheExactAggregationResultInstance(): void
    {
        $run = $this->run();

        $this->assertSame($run->aggregationResult, $run->finalResult->aggregationResult);
    }

    public function testFinalEvaluationResultRetainsTheExactWeightResolutionResultInstance(): void
    {
        $run = $this->run();

        $this->assertSame($run->weightResolution, $run->finalResult->weightResolutionResult);
    }

    public function testFinalEvaluationResultRetainsTheExactGateAndCriticalFailureArraysGiven(): void
    {
        $run = $this->run();

        $this->assertSame($run->gateResults, $run->finalResult->gateResults);
        $this->assertSame($run->criticalFailureResults, $run->finalResult->criticalFailureResults);
    }

    public function testFinalEvaluationDiagnosticsRetainsTheExactAggregationDiagnosticsInstance(): void
    {
        $run = $this->run();

        $this->assertSame(
            $run->aggregationResult->diagnostics,
            $run->finalResult->diagnostics->aggregationDiagnostics,
            'FinalEvaluationDiagnostics::$aggregationDiagnostics must be the exact AggregationDiagnostics instance from AggregationResult, never rebuilt.'
        );
    }

    public function testFinalEvaluationDiagnosticsUnresolvedWeightEntriesAreExactWeightResolutionInstances(): void
    {
        $run = $this->run();

        $this->assertGreaterThan(0, count($run->finalResult->diagnostics->unresolvedWeightEntries), 'Precondition: this build must have at least one unresolved Weight Placeholder entry to make this traceability check meaningful.');

        foreach ($run->finalResult->diagnostics->unresolvedWeightEntries as $entry) {
            $this->assertTrue(
                in_array($entry, $run->weightResolution->entries, true),
                'Every entry in FinalEvaluationDiagnostics::$unresolvedWeightEntries must be one of the exact PlaceholderResolutionEntry instances WeightResolutionResult already produced.'
            );
        }
    }

    public function testGateAndCriticalFailureResultsRetainTheExactSourceCriterionEvaluationResultInstance(): void
    {
        $run = $this->run();

        $byCriterionId = [];
        foreach ($run->criterionResults as $result) {
            $byCriterionId[$result->criterionId] = $result;
        }

        $checkedAtLeastOne = false;
        foreach ($run->gateResults as $gateResult) {
            if ($gateResult->sourceResult !== null) {
                $checkedAtLeastOne = true;
                $this->assertSame($byCriterionId[$gateResult->criterionId], $gateResult->sourceResult, "GateEvaluationResult for criterionId {$gateResult->criterionId} must retain the exact source CriterionEvaluationResult instance.");
            }
        }
        foreach ($run->criticalFailureResults as $cfResult) {
            if ($cfResult->sourceResult !== null) {
                $checkedAtLeastOne = true;
                $this->assertSame($byCriterionId[$cfResult->criterionId], $cfResult->sourceResult, "CriticalFailureResult for criterionId {$cfResult->criterionId} must retain the exact source CriterionEvaluationResult instance.");
            }
        }

        $this->assertTrue($checkedAtLeastOne, 'Precondition: at least one Gate or Critical Failure result must carry a non-null sourceResult to make this traceability check meaningful.');
    }
}
