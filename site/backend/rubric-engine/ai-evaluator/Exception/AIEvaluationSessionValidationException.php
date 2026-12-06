<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvaluator\Exception;

/**
 * Thrown when an `AIEvaluationSession` is constructed with an invalid
 * field - currently, only an empty `sessionId`.
 *
 * Distinct from `AIProvider\Exception\AIRequestValidationException`:
 * that exception governs the *request* a session carries; this one
 * governs the *session* wrapper itself (its identity), a concern that
 * belongs to this module (Sprint 5 Phase 3), not Phase 2's.
 */
final class AIEvaluationSessionValidationException extends \InvalidArgumentException
{
}
