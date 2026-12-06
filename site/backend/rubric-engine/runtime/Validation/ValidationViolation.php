<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Runtime\Validation;

/**
 * A single, reported violation of one rule catalogued under
 * rubric-engine/validation/ (Sprint 1 Phase 6). Pure data holder: recording
 * a violation is not itself rule-evaluation logic - it is the result shape
 * a future RubricValidatorInterface implementation must report through.
 */
final class ValidationViolation
{
    /**
     * @param string $ruleId one of the rule identifiers catalogued in
     *        rubric-engine/validation/rule-index.json (e.g. "RF-05", "CC-01")
     * @param string $message human-readable description of what failed
     * @param string|null $path an optional pointer to the offending location
     *        within the validated RubricModel (e.g. a criterionId or domainId)
     */
    public function __construct(
        public readonly string $ruleId,
        public readonly string $message,
        public readonly ?string $path = null,
    ) {
    }
}
