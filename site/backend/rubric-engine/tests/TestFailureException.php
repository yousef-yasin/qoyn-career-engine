<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests;

/**
 * Thrown by TestCase's assert*() helpers on a failed assertion. Caught by
 * TestRunner on a per-test-method basis so one failing assertion does not
 * abort the rest of the suite.
 */
final class TestFailureException extends \RuntimeException
{
}
