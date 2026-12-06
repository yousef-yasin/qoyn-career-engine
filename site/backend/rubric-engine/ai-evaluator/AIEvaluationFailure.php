<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvaluator;

use Qoyn\RubricEngine\AIEvaluator\Enum\AIEvaluationFailureStage;
use Qoyn\RubricEngine\AIEvaluator\Exception\AIEvaluationResultIntegrityException;

/**
 * Sprint 5 Phase 3, responsibility 10 (failure propagation): the
 * structured record of why one orchestrated AI evaluation session did
 * not complete successfully.
 *
 * Retains the exact originating `\Throwable` instance (`$cause`) where
 * one exists, per this engagement's established traceability discipline
 * ("preserve full traceability to every previous... result") - never a
 * lossy, string-only summary in place of the real exception. `$cause` is
 * nullable only because a future, non-exception-driven failure mode is
 * conceivable (e.g. a synchronous policy rejection with no underlying
 * throwable); every failure this phase's own `AIEvaluationOrchestrator`
 * actually produces does carry one.
 *
 * Immutable: readonly properties, no setters, `final`.
 */
final class AIEvaluationFailure
{
    public function __construct(
        public readonly AIEvaluationFailureStage $stage,
        public readonly string $reason,
        public readonly ?\Throwable $cause = null,
    ) {
        if ($reason === '') {
            throw new AIEvaluationResultIntegrityException('AIEvaluationFailure cannot be constructed with an empty reason.');
        }
    }
}
