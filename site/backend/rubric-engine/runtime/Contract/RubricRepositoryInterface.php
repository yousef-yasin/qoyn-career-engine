<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Runtime\Contract;

use Qoyn\RubricEngine\Runtime\Enum\DomainId;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;
use Qoyn\RubricEngine\Runtime\Model\CriterionModel;
use Qoyn\RubricEngine\Runtime\Model\DomainModel;
use Qoyn\RubricEngine\Runtime\Model\ProjectTypeModel;

/**
 * Read-only, in-memory access to an already-loaded Rubric object graph.
 *
 * This is NOT a persistence-layer repository: there is no database, no
 * cache, and no network call behind any conforming implementation. It
 * exists so that consumers of a loaded rubric (see Model\RubricModel)
 * depend on a narrow contract rather than the concrete aggregate class
 * directly.
 *
 * Every method here loads nothing and evaluates nothing: it only resolves
 * an already-known identifier to the already-loaded object(s) it refers to.
 * Population of the underlying data is the responsibility of a
 * RubricLoaderInterface implementation, not of this interface.
 *
 * Sprint 1 Phase 7 (Runtime Foundation): implemented by Model\RubricModel.
 */
interface RubricRepositoryInterface
{
    public function findDomain(DomainId $domainId): ?DomainModel;

    /**
     * @return DomainModel[] all loaded Evaluation Domains, keyed by DomainId::value
     */
    public function getAllDomains(): array;

    public function findCriterion(string $criterionId): ?CriterionModel;

    /**
     * @return CriterionModel[] every loaded criterion, keyed by criterionId
     */
    public function getAllCriteria(): array;

    /**
     * @return CriterionModel[] every loaded criterion belonging to the given Domain
     */
    public function getCriteriaForDomain(DomainId $domainId): array;

    public function findProjectType(ProjectTypeId $projectTypeId): ?ProjectTypeModel;

    /**
     * @return ProjectTypeModel[] all loaded Project Type profiles, keyed by ProjectTypeId::value
     */
    public function getAllProjectTypes(): array;

    /**
     * Resolves the given Project Type's own supportedCriteria declaration
     * (Rubric_Configuration_Schema.md §5.2 rules, as recorded in
     * reference-data/project-types/*.json) to the corresponding, already-
     * loaded CriterionModel instances. Performs no re-derivation of
     * applicability - it only dereferences identifiers the Project Type
     * profile already declares.
     *
     * @return CriterionModel[]
     */
    public function getSupportedCriteriaForProjectType(ProjectTypeId $projectTypeId): array;

    /**
     * Resolves the given Project Type's own supportedDomains declaration to
     * the corresponding, already-loaded DomainModel instances.
     *
     * @return DomainModel[]
     */
    public function getSupportedDomainsForProjectType(ProjectTypeId $projectTypeId): array;
}
