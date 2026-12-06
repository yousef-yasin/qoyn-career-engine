<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests;

use Qoyn\RubricEngine\Runtime\Contract\RubricLoaderInterface;
use Qoyn\RubricEngine\Runtime\Contract\RubricRepositoryInterface;
use Qoyn\RubricEngine\Runtime\Contract\RubricValidatorInterface;
use Qoyn\RubricEngine\Runtime\Contract\RuntimeBootstrapInterface;
use Qoyn\RubricEngine\Runtime\Enum\ApplicabilityStatus;
use Qoyn\RubricEngine\Runtime\Enum\CriterionStatus;
use Qoyn\RubricEngine\Runtime\Enum\DomainId;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;
use Qoyn\RubricEngine\Runtime\Enum\SourceClassification;
use Qoyn\RubricEngine\Runtime\Model\RubricModel;

/**
 * Sprint 2 Phase 5, category 6: Regression tests for Sprint 1 contracts.
 *
 * Guards against Sprint 2 work having silently changed any Sprint 1
 * interface signature or enum membership - these tests would fail if a
 * future edit altered runtime/ in a way this suite did not anticipate.
 */
final class Sprint1ContractRegressionTest extends TestCase
{
    public function testRubricLoaderInterfaceStillDeclaresFourMethods(): void
    {
        $methods = array_map(
            static fn (\ReflectionMethod $m) => $m->getName(),
            (new \ReflectionClass(RubricLoaderInterface::class))->getMethods()
        );
        sort($methods);

        $this->assertSame(['load', 'loadCriteria', 'loadDomains', 'loadProjectTypes'], $methods);
    }

    public function testRubricValidatorInterfaceStillDeclaresOneMethod(): void
    {
        $methods = array_map(
            static fn (\ReflectionMethod $m) => $m->getName(),
            (new \ReflectionClass(RubricValidatorInterface::class))->getMethods()
        );

        $this->assertSame(['validate'], $methods);
    }

    public function testRubricRepositoryInterfaceStillDeclaresNineMethods(): void
    {
        $methods = array_map(
            static fn (\ReflectionMethod $m) => $m->getName(),
            (new \ReflectionClass(RubricRepositoryInterface::class))->getMethods()
        );
        sort($methods);

        $this->assertSame([
            'findCriterion', 'findDomain', 'findProjectType',
            'getAllCriteria', 'getAllDomains', 'getAllProjectTypes',
            'getCriteriaForDomain', 'getSupportedCriteriaForProjectType', 'getSupportedDomainsForProjectType',
        ], $methods);
    }

    public function testRuntimeBootstrapInterfaceStillDeclaresTwoMethods(): void
    {
        $methods = array_map(
            static fn (\ReflectionMethod $m) => $m->getName(),
            (new \ReflectionClass(RuntimeBootstrapInterface::class))->getMethods()
        );
        sort($methods);

        $this->assertSame(['bootstrap', 'getLastValidationResult'], $methods);
    }

    public function testRubricModelStillImplementsRepositoryInterface(): void
    {
        $this->assertTrue(
            (new \ReflectionClass(RubricModel::class))->implementsInterface(RubricRepositoryInterface::class)
        );
    }

    public function testDomainIdEnumStillHasExactlyNineteenCases(): void
    {
        $this->assertCount(19, DomainId::cases());
    }

    public function testProjectTypeIdEnumStillHasExactlyNineCases(): void
    {
        $this->assertCount(9, ProjectTypeId::cases());
    }

    public function testSourceClassificationEnumStillHasExactlyFiveCases(): void
    {
        $this->assertCount(5, SourceClassification::cases());
    }

    public function testCriterionStatusEnumStillHasExactlyTwoCases(): void
    {
        $this->assertCount(2, CriterionStatus::cases());
    }

    public function testApplicabilityStatusEnumStillHasExactlyThreeCases(): void
    {
        $this->assertCount(3, ApplicabilityStatus::cases());
    }
}
