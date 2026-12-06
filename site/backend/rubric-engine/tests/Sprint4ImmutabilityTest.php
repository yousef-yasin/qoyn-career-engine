<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests;

use Qoyn\RubricEngine\AggregationEngine\AggregationDiagnostics;
use Qoyn\RubricEngine\AggregationEngine\AggregationResult;
use Qoyn\RubricEngine\AggregationEngine\DomainAggregationStatus;
use Qoyn\RubricEngine\Bootstrap\RubricBootstrap;
use Qoyn\RubricEngine\CriterionEvaluation\CriterionEvaluationResult;
use Qoyn\RubricEngine\DomainAggregation\DomainEvaluationResult;
use Qoyn\RubricEngine\Evidence\EvidenceObject;
use Qoyn\RubricEngine\Evidence\Submission;
use Qoyn\RubricEngine\Evidence\SubmissionArtifact;
use Qoyn\RubricEngine\FinalEvaluation\FinalEvaluationDiagnostics;
use Qoyn\RubricEngine\FinalEvaluation\FinalEvaluationResult;
use Qoyn\RubricEngine\GateCriticalFailure\CriticalFailureResult;
use Qoyn\RubricEngine\GateCriticalFailure\Enum\CriticalFailureStatus;
use Qoyn\RubricEngine\GateCriticalFailure\Enum\GateStatus;
use Qoyn\RubricEngine\GateCriticalFailure\GateEvaluationResult;
use Qoyn\RubricEngine\Loader\RubricLoader;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;
use Qoyn\RubricEngine\Tests\Support\EnginePaths;
use Qoyn\RubricEngine\Tests\Support\Sprint4PipelineBuilder;
use Qoyn\RubricEngine\Validator\RubricValidator;
use Qoyn\RubricEngine\WeightingProfile\BonusWeightPlaceholder;
use Qoyn\RubricEngine\WeightingProfile\CriterionWeightPlaceholder;
use Qoyn\RubricEngine\WeightingProfile\DomainWeightPlaceholder;
use Qoyn\RubricEngine\WeightingProfile\Enum\PlaceholderStatus;
use Qoyn\RubricEngine\WeightingProfile\Exception\WeightPlaceholderIntegrityException;
use Qoyn\RubricEngine\WeightingProfile\OverallWeightPlaceholder;
use Qoyn\RubricEngine\WeightingProfile\WeightingProfile;
use Qoyn\RubricEngine\WeightResolution\PlaceholderResolutionEntry;
use Qoyn\RubricEngine\WeightResolution\WeightResolutionResult;

/**
 * Sprint 4 Phase 6, category 3: Immutability tests across the full Sprint
 * 3/4 result-object family - "Verify immutability," per this phase's own
 * task.
 *
 * Two complementary techniques are used:
 * 1. A structural reflection sweep confirming every result-type class named
 *    below is `final` and every property it declares is `readonly` - this
 *    is the general, scalable guarantee (would catch a future accidental
 *    mutable property on any of these classes without needing to enumerate
 *    every property by hand).
 * 2. A handful of direct external-mutation attempts against real instances
 *    produced by the real pipeline, confirming PHP actually throws \Error
 *    at the point of violation - concrete proof the reflection sweep's
 *    guarantee is not merely declarative.
 */
final class Sprint4ImmutabilityTest extends TestCase
{
    /** @var class-string[] every Sprint 3/4 result-type class this suite guards */
    private const RESULT_TYPE_CLASSES = [
        Submission::class,
        SubmissionArtifact::class,
        EvidenceObject::class,
        CriterionEvaluationResult::class,
        DomainEvaluationResult::class,
        GateEvaluationResult::class,
        CriticalFailureResult::class,
        DomainWeightPlaceholder::class,
        CriterionWeightPlaceholder::class,
        BonusWeightPlaceholder::class,
        OverallWeightPlaceholder::class,
        WeightingProfile::class,
        PlaceholderResolutionEntry::class,
        WeightResolutionResult::class,
        AggregationResult::class,
        AggregationDiagnostics::class,
        DomainAggregationStatus::class,
        FinalEvaluationResult::class,
        FinalEvaluationDiagnostics::class,
    ];

    public function testEveryResultTypeClassIsFinal(): void
    {
        foreach (self::RESULT_TYPE_CLASSES as $class) {
            $this->assertTrue((new \ReflectionClass($class))->isFinal(), "{$class} must be declared final.");
        }
    }

    public function testEveryPropertyOnEveryResultTypeClassIsReadonly(): void
    {
        foreach (self::RESULT_TYPE_CLASSES as $class) {
            $reflection = new \ReflectionClass($class);
            foreach ($reflection->getProperties() as $property) {
                if ($property->isStatic()) {
                    continue;
                }
                $this->assertTrue(
                    $property->isReadOnly(),
                    "{$class}::\${$property->getName()} must be declared readonly."
                );
            }
        }
    }

    public function testWritingToFinalEvaluationResultStatusFromOutsideThrowsError(): void
    {
        $rubric = $this->readyRuntime();
        $run = Sprint4PipelineBuilder::run($rubric, ProjectTypeId::WebApplications);

        $threw = false;
        try {
            $run->finalResult->status = \Qoyn\RubricEngine\FinalEvaluation\Enum\FinalEvaluationStatus::Ready;
        } catch (\Error) {
            $threw = true;
        }

        $this->assertTrue($threw, 'Writing to FinalEvaluationResult::$status from outside the class must throw \\Error.');
    }

    public function testWritingToWeightResolutionResultEntriesFromOutsideThrowsError(): void
    {
        $rubric = $this->readyRuntime();
        $run = Sprint4PipelineBuilder::run($rubric, ProjectTypeId::WebApplications);

        $threw = false;
        try {
            $run->weightResolution->entries = [];
        } catch (\Error) {
            $threw = true;
        }

        $this->assertTrue($threw, 'Writing to WeightResolutionResult::$entries from outside the class must throw \\Error.');
    }

    public function testWritingToAggregationResultStatusFromOutsideThrowsError(): void
    {
        $rubric = $this->readyRuntime();
        $run = Sprint4PipelineBuilder::run($rubric, ProjectTypeId::WebApplications);

        $threw = false;
        try {
            $run->aggregationResult->status = \Qoyn\RubricEngine\AggregationEngine\Enum\AggregationStatus::Ready;
        } catch (\Error) {
            $threw = true;
        }

        $this->assertTrue($threw, 'Writing to AggregationResult::$status from outside the class must throw \\Error.');
    }

    public function testWritingToCriterionEvaluationResultFindingFromOutsideThrowsError(): void
    {
        $rubric = $this->readyRuntime();
        $run = Sprint4PipelineBuilder::run($rubric, ProjectTypeId::WebApplications);

        $threw = false;
        try {
            $run->criterionResults[0]->finding = \Qoyn\RubricEngine\CriterionEvaluation\Enum\CriterionFinding::Positive;
        } catch (\Error) {
            $threw = true;
        }

        $this->assertTrue($threw, 'Writing to CriterionEvaluationResult::$finding from outside the class must throw \\Error.');
    }

    public function testWeightPlaceholderConstructorRejectsAnUnresolvedPlaceholderCarryingAValue(): void
    {
        $threw = false;
        try {
            new OverallWeightPlaceholder(
                projectTypeId: ProjectTypeId::WebApplications,
                placeholderStatus: PlaceholderStatus::Unresolved,
                openNumericDecisionReference: 'QRS v1.0 Chapter 5 §5.12 items 8 and 17',
                value: 1.0,
            );
        } catch (WeightPlaceholderIntegrityException) {
            $threw = true;
        }

        $this->assertTrue($threw, 'Constructing an Unresolved Weight Placeholder with a non-null value must be structurally rejected, never silently accepted.');
    }

    public function testWeightPlaceholderConstructorRejectsAnAssignedPlaceholderWithNoAssignmentReference(): void
    {
        $threw = false;
        try {
            new DomainWeightPlaceholder(
                domainId: \Qoyn\RubricEngine\Runtime\Enum\DomainId::from((\Qoyn\RubricEngine\Runtime\Enum\DomainId::cases()[0])->value),
                projectTypeId: ProjectTypeId::WebApplications,
                placeholderStatus: PlaceholderStatus::Assigned,
                openNumericDecisionReference: 'QRS v1.0 Chapter 5 §5.12 item 2',
                value: 1.0,
                unit: 'ratio',
            );
        } catch (WeightPlaceholderIntegrityException) {
            $threw = true;
        }

        $this->assertTrue($threw, 'Constructing an Assigned Weight Placeholder with no assignmentReference must be structurally rejected, never silently accepted.');
    }

    private function readyRuntime(): \Qoyn\RubricEngine\Bootstrap\RubricRuntime
    {
        return (new RubricBootstrap(new RubricLoader(EnginePaths::root()), new RubricValidator()))->bootstrap();
    }
}
