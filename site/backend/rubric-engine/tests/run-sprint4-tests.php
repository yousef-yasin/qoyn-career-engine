<?php

declare(strict_types=1);

/**
 * Entry point for the Sprint 4 Phase 6 integration/end-to-end test suite.
 *
 * A separate entry point from run-tests.php (Sprint 2 Phase 5's own,
 * frozen suite entry point) rather than an edit to it, since this phase's
 * governing instruction prohibits modifying any existing file. This script
 * autoloads every namespace the full Sprint 1-4 Phase 5 pipeline requires -
 * run-tests.php's own autoloader intentionally only ever mapped
 * Runtime/Loader/Validator/Bootstrap/Tests, since no test file before this
 * phase exercised Evidence, Criterion Evaluation, Domain Aggregation, Gate
 * Criteria, Critical Failure, Weighting Profile, Weight Resolution,
 * Aggregation Engine, or Final Evaluation.
 *
 * Usage: php rubric-engine/tests/run-sprint4-tests.php
 */

$root = dirname(__DIR__);

spl_autoload_register(function (string $class) use ($root): void {
    $map = [
        'Qoyn\\RubricEngine\\Runtime\\' => $root . '/runtime/',
        'Qoyn\\RubricEngine\\Loader\\' => $root . '/loader/',
        'Qoyn\\RubricEngine\\Validator\\' => $root . '/validator/',
        'Qoyn\\RubricEngine\\Bootstrap\\' => $root . '/bootstrap/',
        'Qoyn\\RubricEngine\\Evidence\\' => $root . '/evidence/',
        'Qoyn\\RubricEngine\\CriterionEvaluation\\' => $root . '/criterion-evaluation/',
        'Qoyn\\RubricEngine\\DomainAggregation\\' => $root . '/domain-aggregation/',
        'Qoyn\\RubricEngine\\GateCriticalFailure\\' => $root . '/gate-critical-failure/',
        'Qoyn\\RubricEngine\\WeightingProfile\\' => $root . '/weighting-profile/',
        'Qoyn\\RubricEngine\\WeightResolution\\' => $root . '/weight-resolution/',
        'Qoyn\\RubricEngine\\AggregationEngine\\' => $root . '/aggregation-engine/',
        'Qoyn\\RubricEngine\\FinalEvaluation\\' => $root . '/final-evaluation/',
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

use Qoyn\RubricEngine\Tests\Sprint4ContractRegressionTest;
use Qoyn\RubricEngine\Tests\Sprint4DeterminismTest;
use Qoyn\RubricEngine\Tests\Sprint4EndToEndPipelineTest;
use Qoyn\RubricEngine\Tests\Sprint4ImmutabilityTest;
use Qoyn\RubricEngine\Tests\Sprint4TraceabilityTest;
use Qoyn\RubricEngine\Tests\TestRunner;

$testClasses = [
    Sprint4EndToEndPipelineTest::class,
    Sprint4DeterminismTest::class,
    Sprint4ImmutabilityTest::class,
    Sprint4TraceabilityTest::class,
    Sprint4ContractRegressionTest::class,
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
