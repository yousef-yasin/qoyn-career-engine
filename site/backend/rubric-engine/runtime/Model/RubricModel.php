<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Runtime\Model;

use Qoyn\RubricEngine\Runtime\Contract\RubricRepositoryInterface;
use Qoyn\RubricEngine\Runtime\Enum\DomainId;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;

/**
 * Root aggregate of the Runtime Object Model: an in-memory, read-only
 * container for the full set of loaded DomainModel, CriterionModel, and
 * ProjectTypeModel instances, plus simple identifier-based lookups over
 * them.
 *
 * This class holds exactly what a RubricLoaderInterface implementation
 * hands it - it never reads a file, parses JSON, or references any path
 * under taxonomy/ or reference-data/ itself. It performs no filtering,
 * scoring, weighting, or aggregation of any kind: every method here either
 * returns an already-loaded collection unchanged or dereferences an
 * identifier to the already-loaded object it names. This is the "represent"
 * and "expose" behavior the Runtime Foundation is scoped to; assembling a
 * fully-resolved, per-Project-Type Root Object (Rubric_Configuration_Schema.md
 * §1) from this data is Loader/assembly logic reserved for a future Sprint
 * (see rubric-engine/assembly/project-type-profile-builder.stub).
 *
 * Implements RubricRepositoryInterface: for Sprint 1 Phase 7, this in-memory
 * aggregate is the only Repository implementation. There is no database,
 * cache, or network access anywhere in this class.
 */
final class RubricModel implements RubricRepositoryInterface
{
    /** @var array<string, DomainModel> keyed by DomainId::value */
    private readonly array $domainsById;

    /** @var array<string, CriterionModel> keyed by criterionId */
    private readonly array $criteriaById;

    /** @var array<string, ProjectTypeModel> keyed by ProjectTypeId::value */
    private readonly array $projectTypesById;

    /**
     * @param DomainModel[] $domains
     * @param CriterionModel[] $criteria
     * @param ProjectTypeModel[] $projectTypes
     */
    public function __construct(array $domains, array $criteria, array $projectTypes)
    {
        $domainsById = [];
        foreach ($domains as $domain) {
            $domainsById[$domain->domainId->value] = $domain;
        }
        $this->domainsById = $domainsById;

        $criteriaById = [];
        foreach ($criteria as $criterion) {
            $criteriaById[$criterion->criterionId] = $criterion;
        }
        $this->criteriaById = $criteriaById;

        $projectTypesById = [];
        foreach ($projectTypes as $projectType) {
            $projectTypesById[$projectType->projectTypeId->value] = $projectType;
        }
        $this->projectTypesById = $projectTypesById;
    }

    public function findDomain(DomainId $domainId): ?DomainModel
    {
        return $this->domainsById[$domainId->value] ?? null;
    }

    /** @return DomainModel[] */
    public function getAllDomains(): array
    {
        return $this->domainsById;
    }

    public function findCriterion(string $criterionId): ?CriterionModel
    {
        return $this->criteriaById[$criterionId] ?? null;
    }

    /** @return CriterionModel[] */
    public function getAllCriteria(): array
    {
        return $this->criteriaById;
    }

    /** @return CriterionModel[] */
    public function getCriteriaForDomain(DomainId $domainId): array
    {
        return array_values(array_filter(
            $this->criteriaById,
            static fn (CriterionModel $criterion): bool => $criterion->domainId === $domainId
        ));
    }

    public function findProjectType(ProjectTypeId $projectTypeId): ?ProjectTypeModel
    {
        return $this->projectTypesById[$projectTypeId->value] ?? null;
    }

    /** @return ProjectTypeModel[] */
    public function getAllProjectTypes(): array
    {
        return $this->projectTypesById;
    }

    /** @return CriterionModel[] */
    public function getSupportedCriteriaForProjectType(ProjectTypeId $projectTypeId): array
    {
        $projectType = $this->findProjectType($projectTypeId);
        if ($projectType === null) {
            return [];
        }

        $resolved = [];
        foreach ($projectType->supportedCriteria as $criterionId) {
            $criterion = $this->findCriterion($criterionId);
            if ($criterion !== null) {
                $resolved[] = $criterion;
            }
        }

        return $resolved;
    }

    /** @return DomainModel[] */
    public function getSupportedDomainsForProjectType(ProjectTypeId $projectTypeId): array
    {
        $projectType = $this->findProjectType($projectTypeId);
        if ($projectType === null) {
            return [];
        }

        $resolved = [];
        foreach ($projectType->supportedDomains as $domainId) {
            $domain = $this->findDomain($domainId);
            if ($domain !== null) {
                $resolved[] = $domain;
            }
        }

        return $resolved;
    }
}
