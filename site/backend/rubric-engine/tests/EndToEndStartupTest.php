<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests;

use Qoyn\RubricEngine\Bootstrap\BootstrapState;
use Qoyn\RubricEngine\Bootstrap\RubricBootstrap;
use Qoyn\RubricEngine\Bootstrap\RubricRuntime;
use Qoyn\RubricEngine\Loader\RubricLoader;
use Qoyn\RubricEngine\Runtime\Contract\RubricRepositoryInterface;
use Qoyn\RubricEngine\Tests\Support\EnginePaths;
use Qoyn\RubricEngine\Validator\RubricValidator;

/**
 * Sprint 2 Phase 5, category 1: End-to-End startup tests.
 *
 * Exercises the full, real, wired-together pipeline -
 * RubricLoader -> RubricValidator -> RubricBootstrap -> RubricRuntime -
 * against the actual on-disk canonical rubric (taxonomy/, reference-data/,
 * assembly/registry/). No fakes or spies: this is the same wiring a real
 * caller would use.
 */
final class EndToEndStartupTest extends TestCase
{
    public function testCanonicalRubricLoadsSuccessfully(): void
    {
        $loader = new RubricLoader(EnginePaths::root());
        $rubric = $loader->load();

        $this->assertCount(19, $rubric->getAllDomains(), 'Canonical rubric must load exactly 19 domains.');
        $this->assertCount(74, $rubric->getAllCriteria(), 'Canonical rubric must load exactly 74 criteria.');
        $this->assertCount(9, $rubric->getAllProjectTypes(), 'Canonical rubric must load exactly 9 project types.');
    }

    public function testCanonicalRubricValidatesSuccessfully(): void
    {
        $rubric = (new RubricLoader(EnginePaths::root()))->load();
        $result = (new RubricValidator())->validate($rubric);

        $this->assertTrue($result->isValid(), 'Canonical rubric must pass validation with zero violations, got: ' . $this->describeViolations($result));
    }

    public function testBootstrapReachesReadyWithCanonicalRubric(): void
    {
        $bootstrap = new RubricBootstrap(new RubricLoader(EnginePaths::root()), new RubricValidator());
        $runtime = $bootstrap->bootstrap();

        $this->assertSame(BootstrapState::Ready, $bootstrap->getState(), 'Bootstrap must reach the Ready state for the canonical rubric.');
        $this->assertInstanceOf(RubricRuntime::class, $runtime, 'bootstrap() must return a RubricRuntime.');
        $this->assertInstanceOf(RubricRepositoryInterface::class, $runtime, 'RubricRuntime must satisfy RubricRepositoryInterface.');
    }

    public function testEndToEndRuntimeExposesCanonicalCounts(): void
    {
        $runtime = (new RubricBootstrap(new RubricLoader(EnginePaths::root()), new RubricValidator()))->bootstrap();

        $this->assertCount(19, $runtime->getAllDomains());
        $this->assertCount(74, $runtime->getAllCriteria());
        $this->assertCount(9, $runtime->getAllProjectTypes());
        $this->assertNotNull($runtime->getValidationResult());
        $this->assertTrue($runtime->getValidationResult()->isValid());
    }

    private function describeViolations(\Qoyn\RubricEngine\Runtime\Validation\ValidationResult $result): string
    {
        return implode('; ', array_map(
            static fn ($v) => "[{$v->ruleId}] {$v->message}",
            $result->getViolations()
        ));
    }
}
