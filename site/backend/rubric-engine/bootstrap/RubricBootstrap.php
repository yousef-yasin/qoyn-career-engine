<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Bootstrap;

use Qoyn\RubricEngine\Bootstrap\Exception\RubricValidationFailedException;
use Qoyn\RubricEngine\Runtime\Contract\RubricLoaderInterface;
use Qoyn\RubricEngine\Runtime\Contract\RubricRepositoryInterface;
use Qoyn\RubricEngine\Runtime\Contract\RubricValidatorInterface;
use Qoyn\RubricEngine\Runtime\Contract\RuntimeBootstrapInterface;
use Qoyn\RubricEngine\Runtime\Exception\RubricLoadException;
use Qoyn\RubricEngine\Runtime\Validation\ValidationResult;

/**
 * Concrete implementation of RuntimeBootstrapInterface (Sprint 1 Phase 8),
 * per the approved design/Sprint2_Phase1_Core_Engine_Architecture.md §3.
 *
 * Orchestrates, in strict order:
 *   1. Loading   - invoke the injected RubricLoaderInterface::load() exactly once
 *   2. Validating - invoke the injected RubricValidatorInterface::validate() exactly
 *                   once, if one was configured
 *   3. Ready-state creation - wrap the result in a RubricRuntime, only once both
 *                   prior steps have succeeded (or Validating was skipped entirely)
 *
 * Contains no loading logic (delegated entirely to RubricLoaderInterface, Sprint 2
 * Phase 2) and no rule-evaluation logic (delegated entirely to
 * RubricValidatorInterface, Sprint 2 Phase 3) - only orchestration, exactly as
 * the approved architecture specifies.
 *
 * Idempotent once Ready: a second bootstrap() call on the same instance
 * returns the already-built RubricRuntime without invoking the Loader or
 * Validator again. This is what makes "the Loader is invoked exactly once"
 * and "the Validator is invoked exactly once" hold for the full lifetime of
 * one RubricBootstrap instance, not merely within a single call. A fresh
 * RubricBootstrap instance (or a deliberate retry after a Failed state) is
 * a new bootstrap attempt and is not constrained by this guarantee.
 */
final class RubricBootstrap implements RuntimeBootstrapInterface
{
    private BootstrapState $state = BootstrapState::Uninitialized;

    private ?ValidationResult $lastValidationResult = null;

    private ?RubricRuntime $runtime = null;

    public function __construct(
        private readonly RubricLoaderInterface $loader,
        private readonly ?RubricValidatorInterface $validator = null,
        private readonly ValidationFailurePolicy $failurePolicy = ValidationFailurePolicy::Strict,
    ) {
    }

    /**
     * @throws RubricLoadException if the Loader fails (Sprint 2 Phase 2's own
     *         failure mode, propagated unmodified - see
     *         RubricValidationFailedException's docblock for why it is not wrapped)
     * @throws RubricValidationFailedException if the Validator reports one or
     *         more violations and the configured policy is Strict
     */
    public function bootstrap(): RubricRepositoryInterface
    {
        if ($this->state === BootstrapState::Ready) {
            /** @var RubricRuntime $runtime guaranteed non-null whenever state is Ready */
            $runtime = $this->runtime;

            return $runtime;
        }

        try {
            $this->state = BootstrapState::Loading;
            $rubric = $this->loader->load();
            $this->state = BootstrapState::Loaded;

            $validationResult = null;
            if ($this->validator !== null) {
                $this->state = BootstrapState::Validating;
                $validationResult = $this->validator->validate($rubric);
                $this->lastValidationResult = $validationResult;

                if (!$validationResult->isValid() && $this->failurePolicy === ValidationFailurePolicy::Strict) {
                    throw new RubricValidationFailedException($validationResult);
                }
            }

            // Runtime initialization / Ready-state creation: the runtime is
            // assigned and the state transitions to Ready only here, in the
            // same step, after every prior check has already passed - there
            // is no code path that leaves $this->runtime set while $this->state
            // is anything other than Ready, so a partially initialized runtime
            // can never be observed by a caller.
            $this->runtime = new RubricRuntime($rubric, $validationResult);
            $this->state = BootstrapState::Ready;

            return $this->runtime;
        } catch (\Throwable $e) {
            $this->state = BootstrapState::Failed;
            $this->runtime = null;
            throw $e;
        }
    }

    /**
     * The ValidationResult from the most recent bootstrap() attempt, or null
     * if no RubricValidatorInterface was configured, or if bootstrap() has
     * not yet been called (per RuntimeBootstrapInterface's own contract).
     */
    public function getLastValidationResult(): ?ValidationResult
    {
        return $this->lastValidationResult;
    }

    /**
     * Observability hook (not part of RuntimeBootstrapInterface): the current
     * Bootstrap Lifecycle state, per BootstrapState.
     */
    public function getState(): BootstrapState
    {
        return $this->state;
    }
}
