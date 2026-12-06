<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests;

use Qoyn\RubricEngine\Bootstrap\BootstrapState;
use Qoyn\RubricEngine\Bootstrap\Exception\RubricValidationFailedException;
use Qoyn\RubricEngine\Bootstrap\RubricBootstrap;
use Qoyn\RubricEngine\Bootstrap\ValidationFailurePolicy;
use Qoyn\RubricEngine\Loader\RubricLoader;
use Qoyn\RubricEngine\Runtime\Exception\RubricLoadException;
use Qoyn\RubricEngine\Tests\Support\AlwaysFailingValidator;
use Qoyn\RubricEngine\Tests\Support\EnginePaths;
use Qoyn\RubricEngine\Tests\Support\SpyLoader;
use Qoyn\RubricEngine\Validator\RubricValidator;

/**
 * Sprint 2 Phase 5, category 4: Failure propagation tests.
 *
 * Verifies "Failure scenarios terminate correctly" - a failed startup must
 * throw a deterministic, well-typed exception and must never leave a
 * partially initialized runtime accessible.
 */
final class FailurePropagationTest extends TestCase
{
    public function testStrictPolicyThrowsOnValidationFailure(): void
    {
        $bootstrap = new RubricBootstrap(new RubricLoader(EnginePaths::root()), new AlwaysFailingValidator(), ValidationFailurePolicy::Strict);

        $threw = false;
        try {
            $bootstrap->bootstrap();
        } catch (RubricValidationFailedException $e) {
            $threw = true;
            $this->assertCount(1, $e->getValidationResult()->getViolations());
            $this->assertSame('TEST-FORCED-FAILURE', $e->getValidationResult()->getViolations()[0]->ruleId);
        }

        $this->assertTrue($threw, 'Strict policy must throw RubricValidationFailedException when the Validator reports violations.');
        $this->assertSame(BootstrapState::Failed, $bootstrap->getState());
    }

    public function testFailedBootstrapNeverExposesAPartialRuntime(): void
    {
        $bootstrap = new RubricBootstrap(new RubricLoader(EnginePaths::root()), new AlwaysFailingValidator(), ValidationFailurePolicy::Strict);

        try {
            $bootstrap->bootstrap();
            $this->fail('Expected RubricValidationFailedException was not thrown.');
        } catch (RubricValidationFailedException) {
            // expected
        }

        $reflection = new \ReflectionProperty(RubricBootstrap::class, 'runtime');
        $reflection->setAccessible(true);
        $this->assertNull($reflection->getValue($bootstrap), 'A RubricBootstrap that failed validation must never have assigned an internal RubricRuntime.');
    }

    public function testLoaderFailurePropagatesAsRubricLoadException(): void
    {
        $badLoader = new RubricLoader(EnginePaths::root() . '/this-path-does-not-exist');
        $bootstrap = new RubricBootstrap($badLoader, new RubricValidator());

        $threw = false;
        try {
            $bootstrap->bootstrap();
        } catch (RubricLoadException) {
            $threw = true;
        }

        $this->assertTrue($threw, 'A Loader failure must propagate as RubricLoadException.');
        $this->assertSame(BootstrapState::Failed, $bootstrap->getState());
        $this->assertNull($bootstrap->getLastValidationResult(), 'The Validator must never have run if the Loader itself failed.');
    }

    public function testLoaderStillInvokedExactlyOnceEvenWhenValidationFails(): void
    {
        $spyLoader = new SpyLoader(new RubricLoader(EnginePaths::root()));
        $failingValidator = new AlwaysFailingValidator();
        $bootstrap = new RubricBootstrap($spyLoader, $failingValidator, ValidationFailurePolicy::Strict);

        try {
            $bootstrap->bootstrap();
        } catch (RubricValidationFailedException) {
            // expected
        }

        $this->assertSame(1, $spyLoader->loadCalls);
        $this->assertSame(1, $failingValidator->validateCalls);
    }

    public function testPermissivePolicyExposesViolationsWithoutAborting(): void
    {
        $bootstrap = new RubricBootstrap(new RubricLoader(EnginePaths::root()), new AlwaysFailingValidator(), ValidationFailurePolicy::Permissive);
        $runtime = $bootstrap->bootstrap();

        $this->assertSame(BootstrapState::Ready, $bootstrap->getState(), 'Permissive policy must still reach Ready despite violations.');
        $this->assertFalse($runtime->getValidationResult()->isValid());
        $this->assertCount(1, $runtime->getValidationResult()->getViolations());
    }

    public function testFailedInstanceDoesNotRetainBrokenStateAcrossAFreshRetry(): void
    {
        // A failed RubricBootstrap is not required to self-heal, but a *fresh*
        // RubricBootstrap instance (the recommended retry pattern) must behave
        // exactly as if the prior failure never happened - no static/global
        // state leaks between independent Bootstrap instances.
        $failing = new RubricBootstrap(new RubricLoader(EnginePaths::root()), new AlwaysFailingValidator(), ValidationFailurePolicy::Strict);
        try {
            $failing->bootstrap();
        } catch (RubricValidationFailedException) {
            // expected
        }

        $fresh = new RubricBootstrap(new RubricLoader(EnginePaths::root()), new RubricValidator());
        $runtime = $fresh->bootstrap();

        $this->assertSame(BootstrapState::Ready, $fresh->getState());
        $this->assertTrue($runtime->getValidationResult()->isValid());
    }
}
