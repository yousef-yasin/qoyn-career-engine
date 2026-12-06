<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests;

/**
 * Discovers every public test*() method (via reflection) on each given
 * TestCase subclass, runs it in isolation (setUp -> test -> tearDown),
 * and reports pass/fail/error results without stopping the suite on a
 * single failure.
 */
final class TestRunner
{
    /**
     * @param class-string<TestCase>[] $testClassNames
     * @return array{results: array<int, array{class:string, method:string, status:string, message:string}>, passed:int, failed:int, errors:int}
     */
    public function run(array $testClassNames): array
    {
        $results = [];
        $passed = 0;
        $failed = 0;
        $errors = 0;

        foreach ($testClassNames as $className) {
            $reflection = new \ReflectionClass($className);
            $methods = array_filter(
                $reflection->getMethods(\ReflectionMethod::IS_PUBLIC),
                static fn (\ReflectionMethod $m): bool => str_starts_with($m->getName(), 'test') && $m->getDeclaringClass()->getName() === $className
            );

            foreach ($methods as $method) {
                $instance = new $className();
                $methodName = $method->getName();

                try {
                    $instance->setUp();
                    $instance->{$methodName}();
                    $instance->tearDown();
                    $results[] = ['class' => $className, 'method' => $methodName, 'status' => 'PASS', 'message' => ''];
                    $passed++;
                } catch (TestFailureException $e) {
                    $results[] = ['class' => $className, 'method' => $methodName, 'status' => 'FAIL', 'message' => $e->getMessage()];
                    $failed++;
                } catch (\Throwable $e) {
                    $results[] = ['class' => $className, 'method' => $methodName, 'status' => 'ERROR', 'message' => get_class($e) . ': ' . $e->getMessage()];
                    $errors++;
                }
            }
        }

        return ['results' => $results, 'passed' => $passed, 'failed' => $failed, 'errors' => $errors];
    }
}
