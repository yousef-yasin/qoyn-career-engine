<?php

declare(strict_types=1);

/**
 * Entry point for the Sprint 2 Phase 5 Core Engine Integration Test suite.
 * No external test framework or Composer autoloader is used (none is
 * available in this project) - a small PSR-4-style autoloader is
 * registered here, scoped only to the rubric-engine namespaces this suite
 * exercises.
 *
 * Usage: php rubric-engine/tests/run-tests.php
 */

$root = dirname(__DIR__);

spl_autoload_register(function (string $class) use ($root): void {
    $map = [
        'Qoyn\\RubricEngine\\Runtime\\' => $root . '/runtime/',
        'Qoyn\\RubricEngine\\Loader\\' => $root . '/loader/',
        'Qoyn\\RubricEngine\\Validator\\' => $root . '/validator/',
        'Qoyn\\RubricEngine\\Bootstrap\\' => $root . '/bootstrap/',
        'Qoyn\\RubricEngine\\Tests\\' => $root . '/tests/',
    ];
    foreach ($map as $prefix => $base) {
        if (str_starts_with($class, $prefix)) {
            $relative = substr($class, strlen($prefix));
            $path = $base . str_replace('\\', '/', $relative) . '.php';
            if (is_file($path)) {
                require $path;
            }

            return;
        }
    }
});

use Qoyn\RubricEngine\Tests\DeterminismTest;
use Qoyn\RubricEngine\Tests\EndToEndStartupTest;
use Qoyn\RubricEngine\Tests\FailurePropagationTest;
use Qoyn\RubricEngine\Tests\LoaderValidatorBootstrapIntegrationTest;
use Qoyn\RubricEngine\Tests\RuntimeReadinessTest;
use Qoyn\RubricEngine\Tests\Sprint1ContractRegressionTest;
use Qoyn\RubricEngine\Tests\TestRunner;

$testClasses = [
    EndToEndStartupTest::class,
    LoaderValidatorBootstrapIntegrationTest::class,
    RuntimeReadinessTest::class,
    FailurePropagationTest::class,
    DeterminismTest::class,
    Sprint1ContractRegressionTest::class,
];

$runner = new TestRunner();
$summary = $runner->run($testClasses);

$currentClass = null;
foreach ($summary['results'] as $result) {
    if ($result['class'] !== $currentClass) {
        $currentClass = $result['class'];
        echo "\n" . $currentClass . "\n" . str_repeat('-', strlen($currentClass)) . "\n";
    }
    $icon = match ($result['status']) {
        'PASS' => 'PASS',
        'FAIL' => 'FAIL',
        default => 'ERROR',
    };
    echo "  [{$icon}] {$result['method']}" . ($result['message'] !== '' ? " -- {$result['message']}" : '') . "\n";
}

$total = $summary['passed'] + $summary['failed'] + $summary['errors'];
echo "\n" . str_repeat('=', 60) . "\n";
echo "TOTAL: {$total}  PASSED: {$summary['passed']}  FAILED: {$summary['failed']}  ERRORS: {$summary['errors']}\n";
echo str_repeat('=', 60) . "\n";

exit(($summary['failed'] === 0 && $summary['errors'] === 0) ? 0 : 1);
