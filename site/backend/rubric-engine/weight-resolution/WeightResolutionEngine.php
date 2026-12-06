<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\WeightResolution;

use Qoyn\RubricEngine\Runtime\Contract\RubricRepositoryInterface;
use Qoyn\RubricEngine\WeightingProfile\WeightingProfile;
use Qoyn\RubricEngine\WeightingProfile\WeightingProfileRegistry;
use Qoyn\RubricEngine\WeightResolution\ResolutionPipeline\PlaceholderResolutionPipeline;

/**
 * Concrete implementation of the Weight Resolution Engine (Sprint 4
 * Phase 3), per the approved
 * design/Sprint4_Phase1_Weighting_Architecture.md and this phase's own
 * instruction.
 *
 * Despite its name, this engine never resolves anything in the sense of
 * assigning a value: it consumes WeightingProfiles already loaded by
 * Sprint 4 Phase 2's WeightingProfileRegistry, inspects every Weight
 * Placeholder Object they hold via PlaceholderResolutionPipeline, and
 * reports which are resolved versus unresolved and why - "resolution" here
 * means "resolution status reporting," never "resolving a placeholder."
 *
 * Contains no weight assignment, no numeric invention, no score
 * calculation, no Domain Aggregation, and no overall evaluation of any
 * kind. Deterministic: the same WeightingProfile(s) always produce
 * byte-identical WeightResolutionResult(s), since this engine holds no
 * mutable state and PlaceholderResolutionPipeline is itself a pure function
 * of its input.
 */
final class WeightResolutionEngine
{
    public function __construct(
        private readonly PlaceholderResolutionPipeline $pipeline = new PlaceholderResolutionPipeline(),
    ) {
    }

    public function resolve(WeightingProfile $profile): WeightResolutionResult
    {
        return new WeightResolutionResult(
            projectTypeId: $profile->projectTypeId,
            entries: $this->pipeline->resolve($profile),
        );
    }

    /**
     * Consumes every Weighting Profile the given registry has loaded, one
     * per Project Type the given Rubric declares.
     *
     * @return array<string, WeightResolutionResult> keyed by ProjectTypeId::value
     */
    public function resolveAll(WeightingProfileRegistry $registry, RubricRepositoryInterface $rubric): array
    {
        $results = [];
        foreach ($rubric->getAllProjectTypes() as $projectType) {
            $profile = $registry->getWeightingProfile($projectType->projectTypeId);
            $results[$projectType->projectTypeId->value] = $this->resolve($profile);
        }

        return $results;
    }
}
