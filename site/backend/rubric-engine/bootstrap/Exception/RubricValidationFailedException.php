<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Bootstrap\Exception;

use Qoyn\RubricEngine\Runtime\Validation\ValidationResult;

/**
 * Thrown by RubricBootstrap when the Validator Engine reports one or more
 * violations and the configured ValidationFailurePolicy is Strict.
 *
 * This is the deterministic startup-failure signal Sprint 2 Phase 4
 * requires: given the same RubricModel and the same Validator, the same
 * ValidationResult (and therefore the same exception) is produced every
 * time - never a partially initialized runtime.
 *
 * A Loader failure (RubricLoadException, Sprint 1 Phase 7 / Sprint 2 Phase 2)
 * is a different, pre-existing failure mode and is deliberately left to
 * propagate unmodified through RubricBootstrap rather than being wrapped
 * here - it already carries a clear, specific message from the Loader, and
 * introducing a second exception type over it would obscure rather than
 * clarify the cause.
 */
final class RubricValidationFailedException extends \RuntimeException
{
    public function __construct(private readonly ValidationResult $validationResult)
    {
        $count = count($validationResult->getViolations());
        parent::__construct("Rubric Engine startup aborted: validation failed with {$count} violation(s) under the Strict validation-failure policy.");
    }

    public function getValidationResult(): ValidationResult
    {
        return $this->validationResult;
    }
}
