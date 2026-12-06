<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvaluator;

use Qoyn\RubricEngine\AIEvaluator\Exception\AIEvaluatorUnavailableException;

/**
 * Sprint 5 Phase 3, responsibility 8 (evaluator factory): the
 * construction-time counterpart to `AIEvaluatorRegistryInterface`'s
 * lookup-time contract, mirroring the Registry/Factory separation
 * `AIProvider\AIProviderFactoryInterface` already established one layer
 * below (Sprint 5 Phase 2).
 *
 * Keyed by a plain, provider-agnostic `evaluatorIdentifier` string -
 * never a criterionId (that is the Registry's own key), never a
 * provider- or model-specific value.
 */
interface AIEvaluatorFactoryInterface
{
    /**
     * @throws AIEvaluatorUnavailableException if no builder is registered for $evaluatorIdentifier
     */
    public function create(string $evaluatorIdentifier): AIEvaluatorInterface;

    public function hasBuilder(string $evaluatorIdentifier): bool;
}
