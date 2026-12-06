<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIProvider;

use Qoyn\RubricEngine\AIProvider\Exception\AIProviderUnavailableException;

/**
 * Concrete implementation of the AI Provider Factory (Sprint 5 Phase 2),
 * per the approved design/Sprint5_Phase1_AI_Integration_Architecture.md
 * §2.
 *
 * Holds a map of `providerIdentifier => callable` "builder" functions,
 * each expected to return a conforming `AIProviderInterface` instance
 * when invoked. Construction is deferred until `create()` is actually
 * called (lazy), distinguishing this factory from `AIProviderRegistry`'s
 * own eager-construction pattern - the two are complementary, not
 * duplicates: a future bootstrap process may use this factory to build
 * provider instances, then hand the results to a Registry for lookup.
 *
 * Per this phase's explicit "do not connect to any real AI provider, do
 * not call any API" constraints, no builder is registered by this phase
 * itself - a factory constructed with no argument has zero buildable
 * providers, exactly mirroring `AIProviderRegistry`'s own empty-by-design
 * state.
 *
 * Contains no network call, no provider selection heuristic, and no
 * fallback provider. Deterministic: given the same builder map, `create()`
 * for the same identifier always dispatches to the same builder, though
 * the builder's own return value is only as deterministic as the builder
 * itself (out of this factory's control, since no real builder exists in
 * this phase).
 *
 * Read-only after construction (the builder map itself is never mutated
 * post-construction).
 */
final class AIProviderFactory implements AIProviderFactoryInterface
{
    /**
     * @param array<string, callable(): AIProviderInterface> $builders
     */
    public function __construct(
        private readonly array $builders = [],
    ) {
    }

    public function create(string $providerIdentifier): AIProviderInterface
    {
        $builder = $this->builders[$providerIdentifier]
            ?? throw new AIProviderUnavailableException(
                "No provider builder is registered for providerIdentifier \"{$providerIdentifier}\"."
            );

        $provider = $builder();

        if (!$provider instanceof AIProviderInterface) {
            throw new AIProviderUnavailableException(
                "The builder registered for providerIdentifier \"{$providerIdentifier}\" did not return an "
                . 'AIProviderInterface instance - this is a configuration defect in the builder itself, not a provider-level failure.'
            );
        }

        return $provider;
    }

    public function hasBuilder(string $providerIdentifier): bool
    {
        return isset($this->builders[$providerIdentifier]);
    }
}
