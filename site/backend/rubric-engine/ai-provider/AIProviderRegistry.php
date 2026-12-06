<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIProvider;

use Qoyn\RubricEngine\AIProvider\Exception\AIProviderUnavailableException;

/**
 * Concrete implementation of the AI Provider Registry (Sprint 5 Phase 2),
 * per the approved
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §2 and §12(a)
 * Extension Point: "Provider Registry population... a future phase only
 * ever needs to populate bindings, never change how §3–§4 consume them."
 *
 * Holds already-constructed `AIProviderInterface` instances, keyed by
 * `criterionId`, eagerly, at construction - mirroring
 * `WeightingProfileRegistry`'s established eager-load pattern. Per this
 * phase's explicit "do not connect to any real AI provider" constraint,
 * no binding is populated by this phase itself: a registry constructed
 * with no argument is empty by design, exactly as
 * `WeightingProfileLoadingPipeline`'s Bonus Weight Placeholders were
 * empty by design in Sprint 4 Phase 2 pending a source that could
 * populate them.
 *
 * Contains no provider selection logic, no fallback provider, and no
 * network call of any kind - lookup only. Deterministic: the same
 * constructor argument always produces the same lookup results, since
 * this class holds no mutable state.
 *
 * Read-only after construction.
 */
final class AIProviderRegistry implements AIProviderRegistryInterface
{
    /**
     * @param array<string, AIProviderInterface> $providersByCriterionId
     */
    public function __construct(
        private readonly array $providersByCriterionId = [],
    ) {
    }

    public function getProvider(string $criterionId): AIProviderInterface
    {
        return $this->providersByCriterionId[$criterionId]
            ?? throw new AIProviderUnavailableException(
                "No AIProviderInterface implementation is registered for criterionId \"{$criterionId}\"."
            );
    }

    public function hasProvider(string $criterionId): bool
    {
        return isset($this->providersByCriterionId[$criterionId]);
    }

    public function getRegisteredCriterionCount(): int
    {
        return count($this->providersByCriterionId);
    }
}
