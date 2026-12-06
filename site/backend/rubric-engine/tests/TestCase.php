<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests;

/**
 * Minimal, dependency-free test-case base class for the Core Engine
 * Integration Tests (Sprint 2 Phase 5).
 *
 * No PHPUnit (or any other testing framework) is available in this project
 * (no composer.json, and the only PHPUnit present on this machine is a
 * PEAR-installed ~3.x build that emits PHP 8.1 deprecation warnings on
 * `--version` and targets an obsolete, pre-namespace API). This harness is
 * a deliberately small xUnit-style substitute: assertion failures throw
 * TestFailureException, which TestRunner catches per test method so one
 * failing assertion does not abort the whole suite.
 */
abstract class TestCase
{
    /**
     * Override in a subclass to run shared setup before each test* method.
     */
    public function setUp(): void
    {
    }

    /**
     * Override in a subclass to run shared teardown after each test* method.
     */
    public function tearDown(): void
    {
    }

    protected function assertTrue(bool $condition, string $message = ''): void
    {
        if (!$condition) {
            throw new TestFailureException($message !== '' ? $message : 'Failed asserting that condition is true.');
        }
    }

    protected function assertFalse(bool $condition, string $message = ''): void
    {
        $this->assertTrue(!$condition, $message !== '' ? $message : 'Failed asserting that condition is false.');
    }

    protected function assertNull(mixed $value, string $message = ''): void
    {
        $this->assertTrue($value === null, $message !== '' ? $message : 'Failed asserting that value is null.');
    }

    protected function assertNotNull(mixed $value, string $message = ''): void
    {
        $this->assertTrue($value !== null, $message !== '' ? $message : 'Failed asserting that value is not null.');
    }

    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            $expectedStr = is_scalar($expected) || $expected === null ? var_export($expected, true) : get_debug_type($expected);
            $actualStr = is_scalar($actual) || $actual === null ? var_export($actual, true) : get_debug_type($actual);
            throw new TestFailureException($message !== '' ? $message : "Failed asserting that {$actualStr} is identical to {$expectedStr}.");
        }
    }

    protected function assertNotSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected === $actual) {
            throw new TestFailureException($message !== '' ? $message : 'Failed asserting that two values are not identical.');
        }
    }

    protected function assertEquals(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected != $actual) { // phpcs:ignore -- intentional loose comparison for structural equality
            throw new TestFailureException($message !== '' ? $message : 'Failed asserting that two values are equal.');
        }
    }

    protected function assertInstanceOf(string $class, mixed $object, string $message = ''): void
    {
        if (!($object instanceof $class)) {
            $actual = is_object($object) ? get_class($object) : get_debug_type($object);
            throw new TestFailureException($message !== '' ? $message : "Failed asserting that {$actual} is an instance of {$class}.");
        }
    }

    protected function assertCount(int $expected, array $actual, string $message = ''): void
    {
        if (count($actual) !== $expected) {
            throw new TestFailureException($message !== '' ? $message : "Failed asserting that count " . count($actual) . " matches expected {$expected}.");
        }
    }

    protected function assertGreaterThan(int|float $expected, int|float $actual, string $message = ''): void
    {
        if (!($actual > $expected)) {
            throw new TestFailureException($message !== '' ? $message : "Failed asserting that {$actual} is greater than {$expected}.");
        }
    }

    protected function assertEmpty(array $value, string $message = ''): void
    {
        if (count($value) !== 0) {
            throw new TestFailureException($message !== '' ? $message : 'Failed asserting that array is empty.');
        }
    }

    protected function fail(string $message): void
    {
        throw new TestFailureException($message);
    }
}
