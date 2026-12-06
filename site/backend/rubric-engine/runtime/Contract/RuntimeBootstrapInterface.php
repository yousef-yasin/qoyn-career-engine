<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Runtime\Contract;

use Qoyn\RubricEngine\Runtime\Validation\ValidationResult;

/**
 * Contract for wiring the Runtime Foundation's other three contracts
 * together: a RubricLoaderInterface implementation (produces a RubricModel),
 * an optional RubricValidatorInterface implementation (checks it), and the
 * resulting RubricRepositoryInterface exposed to downstream consumers.
 *
 * Introduced in Sprint 1 Phase 8 (Rubric Assembly Layer). This interface
 * declares the *shape* of that wiring only - it connects existing
 * components by naming the relationship between them, and performs no
 * loading, validation, evaluation, or weight assignment itself. A
 * conforming implementation delegates every substantive step to the
 * RubricLoaderInterface and RubricValidatorInterface implementations it is
 * given via its own constructor (not declared here, since PHP interfaces
 * do not mandate constructor signatures); neither implementation exists
 * yet (both remain contract-only per Sprint 1 Phase 7), so no concrete
 * RuntimeBootstrapInterface implementation exists yet either.
 */
interface RuntimeBootstrapInterface
{
    /**
     * Bootstraps the Runtime Foundation: obtains a RubricModel from the
     * configured RubricLoaderInterface, optionally checks it via the
     * configured RubricValidatorInterface, and returns the result as a
     * RubricRepositoryInterface for downstream consumers.
     *
     * Must not itself read a file, parse JSON, or evaluate a rule - every
     * substantive step is delegated to the injected Loader/Validator.
     */
    public function bootstrap(): RubricRepositoryInterface;

    /**
     * Returns the ValidationResult produced by the most recent bootstrap()
     * call, or null if no RubricValidatorInterface was configured, or if
     * bootstrap() has not yet been called.
     */
    public function getLastValidationResult(): ?ValidationResult;
}
