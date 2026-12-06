<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Runtime\Validation;

/**
 * The outcome of validating a RubricModel against the rule definitions
 * catalogued under rubric-engine/validation/ (Sprint 1 Phase 6). Pure data
 * holder: aggregating a list of violations into a pass/fail result is not
 * itself rule-evaluation logic - it is the result shape a future
 * RubricValidatorInterface implementation must return.
 */
final class ValidationResult
{
    /**
     * @param ValidationViolation[] $violations
     */
    public function __construct(
        private readonly array $violations = [],
    ) {
    }

    public function isValid(): bool
    {
        return count($this->violations) === 0;
    }

    /**
     * @return ValidationViolation[]
     */
    public function getViolations(): array
    {
        return $this->violations;
    }
}
