<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests;

use Qoyn\RubricEngine\Bootstrap\BootstrapState;
use Qoyn\RubricEngine\Bootstrap\RubricBootstrap;
use Qoyn\RubricEngine\Loader\RubricLoader;
use Qoyn\RubricEngine\Tests\Support\EnginePaths;
use Qoyn\RubricEngine\Validator\RubricValidator;

/**
 * Sprint 2 Phase 5, category 3: Runtime readiness tests.
 *
 * Verifies "Runtime repository exposes all expected objects" and
 * "No orphan runtime objects" against the real canonical rubric.
 */
final class RuntimeReadinessTest extends TestCase
{
    private function readyRuntime(): \Qoyn\RubricEngine\Bootstrap\RubricRuntime
    {
        return (new RubricBootstrap(new RubricLoader(EnginePaths::root()), new RubricValidator()))->bootstrap();
    }

    public function testRuntimeUnavailableBeforeBootstrapCompletes(): void
    {
        $bootstrap = new RubricBootstrap(new RubricLoader(EnginePaths::root()), new RubricValidator());

        $this->assertSame(BootstrapState::Uninitialized, $bootstrap->getState());
        $this->assertNull($bootstrap->getLastValidationResult(), 'No ValidationResult should exist before bootstrap() has run.');
    }

    public function testRuntimeBecomesAvailableOnlyAfterReady(): void
    {
        $bootstrap = new RubricBootstrap(new RubricLoader(EnginePaths::root()), new RubricValidator());
        $runtime = $bootstrap->bootstrap();

        $this->assertSame(BootstrapState::Ready, $bootstrap->getState());
        $this->assertNotNull($runtime);
    }

    public function testRuntimeExposesEveryDomainByLookup(): void
    {
        $runtime = $this->readyRuntime();

        foreach (\Qoyn\RubricEngine\Runtime\Enum\DomainId::cases() as $domainId) {
            $this->assertNotNull($runtime->findDomain($domainId), "Domain {$domainId->value} must be resolvable via findDomain().");
        }
    }

    public function testRuntimeExposesEveryProjectTypeByLookup(): void
    {
        $runtime = $this->readyRuntime();

        foreach (\Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId::cases() as $projectTypeId) {
            $this->assertNotNull($runtime->findProjectType($projectTypeId), "Project Type {$projectTypeId->value} must be resolvable via findProjectType().");
        }
    }

    public function testNoOrphanRuntimeObjectsEveryCriterionResolvesToALoadedDomain(): void
    {
        $runtime = $this->readyRuntime();

        $total = 0;
        foreach (\Qoyn\RubricEngine\Runtime\Enum\DomainId::cases() as $domainId) {
            $total += count($runtime->getCriteriaForDomain($domainId));
        }

        $this->assertSame(74, $total, 'The sum of getCriteriaForDomain() across all 19 domains must equal 74 - no criterion may be orphaned (belonging to no resolvable domain) or double-counted.');
    }

    public function testNoOrphanRuntimeObjectsEveryProjectTypeReferenceResolves(): void
    {
        $runtime = $this->readyRuntime();

        foreach ($runtime->getAllProjectTypes() as $projectType) {
            $resolvedCriteria = $runtime->getSupportedCriteriaForProjectType($projectType->projectTypeId);
            $resolvedDomains = $runtime->getSupportedDomainsForProjectType($projectType->projectTypeId);

            $this->assertSame(
                count($projectType->supportedCriteria),
                count($resolvedCriteria),
                "Project Type {$projectType->projectTypeId->value}: every declared supportedCriteria entry must resolve to a real loaded CriterionModel (no silent drops)."
            );
            $this->assertSame(
                count($projectType->supportedDomains),
                count($resolvedDomains),
                "Project Type {$projectType->projectTypeId->value}: every declared supportedDomains entry must resolve to a real loaded DomainModel (no silent drops)."
            );
        }
    }

    public function testKnownCanonicalFlagsAreCarriedThroughToRuntime(): void
    {
        $runtime = $this->readyRuntime();

        $gateCriterion = $runtime->findCriterion('4');
        $this->assertNotNull($gateCriterion);
        $this->assertTrue($gateCriterion->gateCriterion, 'criterionId 4 (Build & Execution Success) must be flagged gateCriterion=true.');

        $criticalFailureCriterion = $runtime->findCriterion('63');
        $this->assertNotNull($criticalFailureCriterion);
        $this->assertTrue($criticalFailureCriterion->criticalFailureEligible, 'criterionId 63 (Academic Integrity) must be flagged criticalFailureEligible=true.');
    }
}
