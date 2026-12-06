<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests\Support;

use Qoyn\RubricEngine\Runtime\Contract\RubricValidatorInterface;
use Qoyn\RubricEngine\Runtime\Model\RubricModel;
use Qoyn\RubricEngine\Runtime\Validation\ValidationResult;

/**
 * Decorates a real RubricValidatorInterface implementation to count
 * invocations, for verifying "the Validator is invoked exactly once".
 * Wraps, never replaces, the genuine Sprint 2 Phase 3 Validator Engine.
 */
final class SpyValidator implements RubricValidatorInterface
{
    public int $validateCalls = 0;

    /** @var RubricModel[] */
    public array $receivedModels = [];

    public function __construct(private readonly RubricValidatorInterface $inner)
    {
    }

    public function validate(RubricModel $rubric): ValidationResult
    {
        $this->validateCalls++;
        $this->receivedModels[] = $rubric;

        return $this->inner->validate($rubric);
    }
}
