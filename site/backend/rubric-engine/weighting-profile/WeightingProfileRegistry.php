<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\WeightingProfile;

use Qoyn\RubricEngine\Runtime\Contract\RubricRepositoryInterface;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;
use Qoyn\RubricEngine\WeightingProfile\Exception\ProjectTypeWeightingProfileNotFoundException;
use Qoyn\RubricEngine\WeightingProfile\Loading\WeightingProfileLoadingPipeline;

/**
 * Concrete implementation of the Weighting Profile Registry (Sprint 4
 * Phase 2), per the approved
 * design/Sprint4_Phase1_Weighting_Architecture.md §0.1: "a new, additive
 * Weighting Profile Registry, keyed by (projectTypeId, domainId) for
 * Domain-level entries and (projectTypeId, criterionId[, subPartId]) for
 * Criterion/Sub-Part/Bonus-level entries... populated entirely with Weight
 * Placeholder Objects... in Unresolved state."
 *
 * Loads a WeightingProfile for every Project Type
 * RubricRepositoryInterface::getAllProjectTypes() declares, once, eagerly,
 * at construction - the same eager-load-and-cache pattern Sprint 3 Phase
 * 3's EvaluationMethodologyRegistry already established. Read-only after
 * construction.
 *
 * Contains no weight assignment, no score calculation, no aggregation, and
 * no formula of any kind - loading and exposure only. Deterministic: given
 * the same Ready RubricRepositoryInterface, every WeightingProfile this
 * registry exposes is byte-identical across instances and across repeated
 * calls.
 */
final class WeightingProfileRegistry
{
    /** @var array<string, WeightingProfile> keyed by ProjectTypeId::value */
    private readonly array $profilesByProjectType;

    public function __construct(
        RubricRepositoryInterface $rubric,
        WeightingProfileLoadingPipeline $pipeline = new WeightingProfileLoadingPipeline(),
    ) {
        $profiles = [];
        foreach ($rubric->getAllProjectTypes() as $projectType) {
            $profiles[$projectType->projectTypeId->value] = $pipeline->load($projectType, $rubric);
        }

        $this->profilesByProjectType = $profiles;
    }

    /**
     * @throws ProjectTypeWeightingProfileNotFoundException if no WeightingProfile was loaded for $projectTypeId
     */
    public function getWeightingProfile(ProjectTypeId $projectTypeId): WeightingProfile
    {
        return $this->profilesByProjectType[$projectTypeId->value]
            ?? throw new ProjectTypeWeightingProfileNotFoundException(
                "No WeightingProfile is registered for projectTypeId \"{$projectTypeId->value}\"."
            );
    }

    public function hasWeightingProfile(ProjectTypeId $projectTypeId): bool
    {
        return isset($this->profilesByProjectType[$projectTypeId->value]);
    }

    public function getProjectTypeCount(): int
    {
        return count($this->profilesByProjectType);
    }
}
