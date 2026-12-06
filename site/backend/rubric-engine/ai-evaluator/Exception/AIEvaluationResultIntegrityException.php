<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvaluator\Exception;

/**
 * Thrown when an `AIEvaluationResult` is constructed in a state its own
 * invariants forbid - a non-terminal `$status` (`Pending`/`Submitted`),
 * a `Completed` status without a `$response`, a `Failed` status without
 * a `$failure`, either field present alongside the wrong status, or an
 * empty lifecycle-transition history.
 *
 * Always an engine-level defect in `AIEvaluationOrchestrator` (or any
 * other future `AIEvaluatorInterface` implementation) itself - never a
 * condition a caller of `AIEvaluatorInterface::evaluate()` should ever
 * observe from a conformant implementation.
 */
final class AIEvaluationResultIntegrityException extends \RuntimeException
{
}
