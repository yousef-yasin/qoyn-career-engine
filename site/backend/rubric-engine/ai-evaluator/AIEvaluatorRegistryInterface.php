<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvaluator;

use Qoyn\RubricEngine\AIEvaluator\Exception\AIEvaluatorUnavailableException;

/**
 * Sprint 5 Phase 3, responsibility 7 (evaluator registration): the read
 * contract for "which `AIEvaluatorInterface` implementation serves which
 * criterion" - the same criterionId-keyed lookup pattern
 * `AIProvider\AIProviderRegistryInterface` already established one layer
 * below (Sprint 5 Phase 2), now applied to whole evaluator
 * implementations rather than individual providers.
 *
 * This distinction matters because a criterion's *evaluator* (how a
 * judgment is orchestrated - validation, provider selection, retry
 * behavior) is a separate concern from its *provider* (who actually
 * renders the judgment): two criteria could share one provider but need
 * different orchestration behavior, or vice versa. This registry governs
 * only the former.
 *
 * Mirrors `AIProviderRegistryInterface`'s own failure posture exactly: a
 * missing entry throws, never silently defaults to any evaluator.
 */
interface AIEvaluatorRegistryInterface
{
    /**
     * @throws AIEvaluatorUnavailableException if no evaluator is registered for $criterionId
     */
    public function getEvaluator(string $criterionId): AIEvaluatorInterface;

    public function hasEvaluator(string $criterionId): bool;

    public function getRegisteredCriterionCount(): int;
}
