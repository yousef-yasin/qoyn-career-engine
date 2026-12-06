<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvaluator;

use Qoyn\RubricEngine\AIEvaluator\Exception\AIEvaluatorUnavailableException;

/**
 * Concrete implementation of the AI Evaluator Registry (Sprint 5 Phase
 * 3), per the approved
 * design/Sprint5_Phase1_AI_Integration_Architecture.md and this phase's
 * own "evaluator registration" scope item.
 *
 * Holds already-constructed `AIEvaluatorInterface` instances, keyed by
 * `criterionId`, eagerly, at construction - mirroring
 * `AIProvider\AIProviderRegistry`'s own established eager-load pattern
 * (Sprint 5 Phase 2) exactly. A registry constructed with no argument is
 * empty by design, consistent with this phase's "do not connect to any
 * real AI provider" constraint - no binding is populated by this phase
 * itself.
 *
 * Contains no evaluator-selection logic, no fallback evaluator, and no
 * provider communication of any kind - lookup only. Deterministic: the
 * same constructor argument always produces the same lookup results,
 * since this class holds no mutable state.
 *
 * Read-only after construction.
 */
final class AIEvaluatorRegistry implements AIEvaluatorRegistryInterface
{
    /**
     * @param array<string, AIEvaluatorInterface> $evaluatorsByCriterionId
     */
    public function __construct(
        private readonly array $evaluatorsByCriterionId = [],
    ) {
    }

    public function getEvaluator(string $criterionId): AIEvaluatorInterface
    {
        return $this->evaluatorsByCriterionId[$criterionId]
            ?? throw new AIEvaluatorUnavailableException(
                "No AIEvaluatorInterface implementation is registered for criterionId \"{$criterionId}\"."
            );
    }

    public function hasEvaluator(string $criterionId): bool
    {
        return isset($this->evaluatorsByCriterionId[$criterionId]);
    }

    public function getRegisteredCriterionCount(): int
    {
        return count($this->evaluatorsByCriterionId);
    }
}
