<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests;

use Qoyn\RubricEngine\Bootstrap\BootstrapState;
use Qoyn\RubricEngine\Bootstrap\RubricBootstrap;
use Qoyn\RubricEngine\Loader\RubricLoader;
use Qoyn\RubricEngine\Tests\Support\EnginePaths;
use Qoyn\RubricEngine\Validator\RubricValidator;

/**
 * Sprint 2 Phase 5, category 5: Determinism tests.
 *
 * Verifies "Repeated startup remains deterministic", "No duplicate runtime
 * instances", and provides a heuristic (not rigorous) check for
 * "No memory leaks or retained invalid state within the bootstrap
 * lifecycle" - PHP offers no exact leak-detection primitive, so this is a
 * bounded-growth smoke test, documented as such rather than overstated.
 */
final class DeterminismTest extends TestCase
{
    public function testRepeatedBootstrapCallsOnSameInstanceReturnIdenticalRuntimeNoDuplicates(): void
    {
        $bootstrap = new RubricBootstrap(new RubricLoader(EnginePaths::root()), new RubricValidator());

        $first = $bootstrap->bootstrap();
        $second = $bootstrap->bootstrap();
        $third = $bootstrap->bootstrap();

        $this->assertSame($first, $second, 'Repeated bootstrap() calls on the same instance must return the SAME RubricRuntime object, never a duplicate.');
        $this->assertSame($second, $third, 'Repeated bootstrap() calls on the same instance must return the SAME RubricRuntime object, never a duplicate.');
    }

    public function testTwoIndependentBootstrapsOfTheSameDataProduceIdenticalOutcomes(): void
    {
        $bootstrapA = new RubricBootstrap(new RubricLoader(EnginePaths::root()), new RubricValidator());
        $bootstrapB = new RubricBootstrap(new RubricLoader(EnginePaths::root()), new RubricValidator());

        $runtimeA = $bootstrapA->bootstrap();
        $runtimeB = $bootstrapB->bootstrap();

        $this->assertNotSame($runtimeA, $runtimeB, 'Two independent RubricBootstrap instances must NOT share the same RubricRuntime object (no hidden global singleton/cache).');
        $this->assertSame(count($runtimeA->getAllDomains()), count($runtimeB->getAllDomains()));
        $this->assertSame(count($runtimeA->getAllCriteria()), count($runtimeB->getAllCriteria()));
        $this->assertSame(count($runtimeA->getAllProjectTypes()), count($runtimeB->getAllProjectTypes()));
        $this->assertSame($runtimeA->getValidationResult()->isValid(), $runtimeB->getValidationResult()->isValid());
        $this->assertSame(BootstrapState::Ready, $bootstrapA->getState());
        $this->assertSame(BootstrapState::Ready, $bootstrapB->getState());
    }

    public function testValidationIsDeterministicAcrossRepeatedIndependentCalls(): void
    {
        $rubric = (new RubricLoader(EnginePaths::root()))->load();
        $validator = new RubricValidator();

        $resultOne = $validator->validate($rubric);
        $resultTwo = $validator->validate($rubric);

        $this->assertSame($resultOne->isValid(), $resultTwo->isValid());
        $this->assertSame(count($resultOne->getViolations()), count($resultTwo->getViolations()));
    }

    public function testRepeatedFreshLoadsProduceIdenticalStructuralCounts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $rubric = (new RubricLoader(EnginePaths::root()))->load();
            $this->assertCount(19, $rubric->getAllDomains(), "Iteration {$i}: domain count must remain stable across repeated loads.");
            $this->assertCount(74, $rubric->getAllCriteria(), "Iteration {$i}: criterion count must remain stable across repeated loads.");
            $this->assertCount(9, $rubric->getAllProjectTypes(), "Iteration {$i}: project-type count must remain stable across repeated loads.");
        }
    }

    /**
     * Heuristic memory-growth check, not a rigorous leak detector: runs many
     * full bootstrap cycles, discarding every reference, and asserts memory
     * usage does not grow without bound. PHP's memory manager and garbage
     * collector make an exact leak proof impractical from user-land test
     * code; this test is a bounded-growth smoke test only, and is reported
     * as such (see Sprint 2 Phase 5 completion report's "remaining
     * technical debt" section).
     */
    public function testNoUnboundedMemoryGrowthAcrossRepeatedBootstrapCycles(): void
    {
        // Warm up once so autoloading/opcache-level one-time costs are excluded
        // from the measured baseline.
        (new RubricBootstrap(new RubricLoader(EnginePaths::root()), new RubricValidator()))->bootstrap();
        gc_collect_cycles();
        $before = memory_get_usage();

        for ($i = 0; $i < 30; $i++) {
            $bootstrap = new RubricBootstrap(new RubricLoader(EnginePaths::root()), new RubricValidator());
            $runtime = $bootstrap->bootstrap();
            unset($runtime, $bootstrap);
        }

        gc_collect_cycles();
        $after = memory_get_usage();
        $growthBytes = $after - $before;

        // Generous threshold (5 MB) for 30 full load+validate cycles of a
        // small (19/74/9-object) graph - this is a smoke-level bound against
        // gross, unbounded growth (e.g. an accidental static accumulator),
        // not a precise leak measurement.
        $this->assertTrue($growthBytes < 5 * 1024 * 1024, "Memory grew by {$growthBytes} bytes across 30 bootstrap cycles, exceeding the 5MB smoke-test threshold.");
    }

    public function testNoRetainedInvalidStateBetweenIndependentBootstrapInstances(): void
    {
        // A failed bootstrap attempt on one instance must not leak state into
        // a completely separate instance (e.g. via a static/global cache).
        $failingBootstrap = new RubricBootstrap(new RubricLoader(EnginePaths::root() . '/does-not-exist'), new RubricValidator());
        try {
            $failingBootstrap->bootstrap();
        } catch (\Throwable) {
            // expected to fail; irrelevant to this test beyond that it does not affect the next instance
        }

        $freshBootstrap = new RubricBootstrap(new RubricLoader(EnginePaths::root()), new RubricValidator());
        $runtime = $freshBootstrap->bootstrap();

        $this->assertSame(BootstrapState::Ready, $freshBootstrap->getState());
        $this->assertCount(19, $runtime->getAllDomains());
    }
}
