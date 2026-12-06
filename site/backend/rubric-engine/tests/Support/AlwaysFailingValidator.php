<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests\Support;

use Qoyn\RubricEngine\Runtime\Contract\RubricValidatorInterface;
use Qoyn\RubricEngine\Runtime\Model\RubricModel;
use Qoyn\RubricEngine\Runtime\Validation\ValidationResult;
use Qoyn\RubricEngine\Runtime\Validation\ValidationViolation;

/**
 * A test-only RubricValidatorInterface implementation that always reports
 * exactly one violation, regardless of the RubricModel given to it. Used
 * only to exercise RubricBootstrap's failure-propagation paths (Strict vs.
 * Permissive policy) deterministically, without needing to mutate real
 * on-disk reference data to manufacture an invalid rubric.
 */
final class AlwaysFailingValidator implements RubricValidatorInterface
{
    public int $validateCalls = 0;

    public function validate(RubricModel $rubric): ValidationResult
    {
        $this->validateCalls++;

        return new ValidationResult([
            new ValidationViolation('TEST-FORCED-FAILURE', 'Deliberately forced failure for integration testing.', 'n/a'),
        ]);
    }
}
