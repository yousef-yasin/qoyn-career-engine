<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIProvider;

use Qoyn\RubricEngine\AIProvider\Exception\AIProviderUnavailableException;

/**
 * Sprint 5 Phase 2, responsibility 6: the construction-time counterpart
 * to `AIProviderRegistryInterface`'s lookup-time contract.
 *
 * Where the Provider Registry (§2) answers "which already-built provider
 * serves this criterion," the Provider Factory answers a distinct
 * question: "how is a provider instance itself built, given an
 * identifier" - e.g., during a future bootstrap process that constructs
 * provider instances from configuration before handing them to a
 * Registry. Keeping construction and lookup separate mirrors this
 * engagement's established separation-of-concerns discipline (e.g.
 * `RubricLoader` vs. `RubricValidator` vs. `RubricBootstrap`, each with
 * one responsibility).
 *
 * Keyed by a plain, provider-agnostic `providerIdentifier` string - never
 * a model name, endpoint, or provider-specific configuration shape, per
 * this phase's own constraints.
 */
interface AIProviderFactoryInterface
{
    /**
     * @throws AIProviderUnavailableException if no builder is registered for $providerIdentifier
     */
    public function create(string $providerIdentifier): AIProviderInterface;

    public function hasBuilder(string $providerIdentifier): bool;
}
