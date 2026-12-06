<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests;

use Qoyn\RubricEngine\AggregationEngine\AggregationEngine;
use Qoyn\RubricEngine\AggregationEngine\Enum\AggregationStatus;
use Qoyn\RubricEngine\CriterionEvaluation\CriterionEvaluationEngine;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\ConfidenceBand;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\CriterionFinding;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\EvaluatorType;
use Qoyn\RubricEngine\DomainAggregation\DomainAggregationEngine;
use Qoyn\RubricEngine\Evidence\Enum\EvidenceType;
use Qoyn\RubricEngine\FinalEvaluation\Enum\FinalEvaluationStatus;
use Qoyn\RubricEngine\FinalEvaluation\FinalEvaluationEngine;
use Qoyn\RubricEngine\GateCriticalFailure\CriticalFailureEngine;
use Qoyn\RubricEngine\GateCriticalFailure\Enum\CriticalFailureStatus;
use Qoyn\RubricEngine\GateCriticalFailure\Enum\GateStatus;
use Qoyn\RubricEngine\GateCriticalFailure\GateCriteriaEngine;
use Qoyn\RubricEngine\WeightingProfile\Enum\PlaceholderStatus;
use Qoyn\RubricEngine\WeightingProfile\Enum\RequiredOrBonusDesignation;
use Qoyn\RubricEngine\WeightingProfile\WeightingProfileRegistry;
use Qoyn\RubricEngine\WeightResolution\Enum\PlaceholderKind;
use Qoyn\RubricEngine\WeightResolution\Enum\ResolutionStatus;
use Qoyn\RubricEngine\WeightResolution\WeightResolutionEngine;

/**
 * Sprint 4 Phase 6, category 5: Regression tests for Sprint 3 and Sprint 4
 * Phase 1-5 contracts, extending Sprint1ContractRegressionTest's own
 * pattern one layer up. Guards against a future edit silently changing any
 * enum's membership or any engine's public method surface - this suite
 * would fail if that ever happened, exactly as Sprint1ContractRegressionTest
 * already guards runtime/.
 */
final class Sprint4ContractRegressionTest extends TestCase
{
    // --- Sprint 3 enums -----------------------------------------------

    public function testCriterionFindingEnumStillHasExactlyFiveCases(): void
    {
        $this->assertCount(5, CriterionFinding::cases());
    }

    public function testEvaluatorTypeEnumStillHasExactlyFourCases(): void
    {
        $this->assertCount(4, EvaluatorType::cases());
    }

    public function testConfidenceBandEnumStillHasExactlyFourCases(): void
    {
        $this->assertCount(4, ConfidenceBand::cases());
    }

    public function testEvidenceTypeEnumStillHasExactlySixCases(): void
    {
        $this->assertCount(6, EvidenceType::cases());
    }

    public function testGateStatusEnumStillHasExactlyThreeCases(): void
    {
        $this->assertCount(3, GateStatus::cases());
    }

    public function testCriticalFailureStatusEnumStillHasExactlyThreeCases(): void
    {
        $this->assertCount(3, CriticalFailureStatus::cases());
    }

    // --- Sprint 4 Phase 2-5 enums --------------------------------------

    public function testPlaceholderStatusEnumStillHasExactlyTwoCases(): void
    {
        $this->assertCount(2, PlaceholderStatus::cases());
    }

    public function testRequiredOrBonusDesignationEnumStillHasExactlyThreeCases(): void
    {
        $this->assertCount(3, RequiredOrBonusDesignation::cases());
    }

    public function testWeightResolutionStatusEnumStillHasExactlyTwoCases(): void
    {
        $this->assertCount(2, ResolutionStatus::cases());
    }

    public function testPlaceholderKindEnumStillHasExactlyFourCases(): void
    {
        $this->assertCount(4, PlaceholderKind::cases());
    }

    public function testAggregationStatusEnumStillHasExactlyTwoCases(): void
    {
        $this->assertCount(2, AggregationStatus::cases());
    }

    public function testFinalEvaluationStatusEnumStillHasExactlyFourCases(): void
    {
        $this->assertCount(4, FinalEvaluationStatus::cases());
    }

    // --- Engine method surfaces -----------------------------------------

    public function testGateCriteriaEngineStillDeclaresProcess(): void
    {
        $this->assertTrue((new \ReflectionClass(GateCriteriaEngine::class))->hasMethod('process'));
    }

    public function testCriticalFailureEngineStillDeclaresDetect(): void
    {
        $this->assertTrue((new \ReflectionClass(CriticalFailureEngine::class))->hasMethod('detect'));
    }

    public function testDomainAggregationEngineStillDeclaresAggregate(): void
    {
        $this->assertTrue((new \ReflectionClass(DomainAggregationEngine::class))->hasMethod('aggregate'));
    }

    public function testCriterionEvaluationEngineStillDeclaresEvaluate(): void
    {
        $this->assertTrue((new \ReflectionClass(CriterionEvaluationEngine::class))->hasMethod('evaluate'));
    }

    public function testWeightingProfileRegistryStillDeclaresThreeMethods(): void
    {
        $methods = array_map(
            static fn (\ReflectionMethod $m) => $m->getName(),
            (new \ReflectionClass(WeightingProfileRegistry::class))->getMethods(\ReflectionMethod::IS_PUBLIC)
        );
        sort($methods);

        $this->assertSame(['__construct', 'getProjectTypeCount', 'getWeightingProfile', 'hasWeightingProfile'], $methods);
    }

    public function testWeightResolutionEngineStillDeclaresResolveAndResolveAll(): void
    {
        $reflection = new \ReflectionClass(WeightResolutionEngine::class);
        $this->assertTrue($reflection->hasMethod('resolve'));
        $this->assertTrue($reflection->hasMethod('resolveAll'));
    }

    public function testAggregationEngineStillDeclaresAggregate(): void
    {
        $this->assertTrue((new \ReflectionClass(AggregationEngine::class))->hasMethod('aggregate'));
    }

    public function testFinalEvaluationEngineStillDeclaresEvaluate(): void
    {
        $this->assertTrue((new \ReflectionClass(FinalEvaluationEngine::class))->hasMethod('evaluate'));
    }

    // --- Known canonical facts (mirrors Sprint1ContractRegressionTest / RuntimeReadinessTest) ---

    public function testKnownGateAndCriticalFailureCriterionIdsRemainStable(): void
    {
        $rubric = (new \Qoyn\RubricEngine\Bootstrap\RubricBootstrap(
            new \Qoyn\RubricEngine\Loader\RubricLoader(\Qoyn\RubricEngine\Tests\Support\EnginePaths::root()),
            new \Qoyn\RubricEngine\Validator\RubricValidator()
        ))->bootstrap();

        $gateCriterion = $rubric->findCriterion('4');
        $this->assertNotNull($gateCriterion);
        $this->assertTrue($gateCriterion->gateCriterion);

        $criticalFailureCriterion = $rubric->findCriterion('63');
        $this->assertNotNull($criticalFailureCriterion);
        $this->assertTrue($criticalFailureCriterion->criticalFailureEligible);
    }
}
