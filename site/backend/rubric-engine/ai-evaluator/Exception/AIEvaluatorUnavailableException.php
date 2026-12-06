<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvaluator\Exception;

/**
 * Thrown when no `AIEvaluatorInterface` implementation is registered
 * (via `AIEvaluatorRegistry`) or buildable (via `AIEvaluatorFactory`) for
 * a requested criterion or evaluator identifier.
 *
 * Mirrors `AIProvider\Exception\AIProviderUnavailableException`'s own
 * posture one layer up: always an engine-level configuration defect,
 * never a per-session finding, never silently defaulted to any
 * evaluator.
 */
final class AIEvaluatorUnavailableException extends \RuntimeException
{
}
