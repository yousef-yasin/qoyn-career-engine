<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIProvider;

use Qoyn\RubricEngine\AIProvider\Exception\AIProviderUnavailableException;

/**
 * Sprint 5 Phase 2, responsibility 5: the read contract for "which
 * `AIProviderInterface` implementation serves which criterion," per
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §2: "*which*
 * provider serves which criterion or Project Type is data the Provider
 * Registry holds, not logic the AI Evaluator hardcodes."
 *
 * Keyed by a plain `criterionId` string, deliberately not by
 * `Runtime\Enum\ProjectTypeId` or any other rubric-engine type - per §2's
 * isolation principle, this layer has no rubric-engine type awareness.
 * A future phase's caller (the not-yet-built AI Evaluator, §3) is
 * responsible for knowing which criterionId to ask for; this registry
 * only ever answers that one question.
 *
 * Mirrors `WeightingProfile\WeightingProfileRegistry` and
 * `CriterionEvaluation\Methodology\EvaluationMethodologyRegistry`'s own
 * established shape and failure posture exactly: a missing entry throws,
 * never silently defaults to any provider.
 */
interface AIProviderRegistryInterface
{
    /**
     * @throws AIProviderUnavailableException if no provider is registered for $criterionId
     */
    public function getProvider(string $criterionId): AIProviderInterface;

    public function hasProvider(string $criterionId): bool;

    public function getRegisteredCriterionCount(): int;
}
