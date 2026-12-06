<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Bootstrap;

use Qoyn\RubricEngine\Runtime\Contract\RubricRepositoryInterface;
use Qoyn\RubricEngine\Runtime\Enum\DomainId;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;
use Qoyn\RubricEngine\Runtime\Model\CriterionModel;
use Qoyn\RubricEngine\Runtime\Model\DomainModel;
use Qoyn\RubricEngine\Runtime\Model\ProjectTypeModel;
use Qoyn\RubricEngine\Runtime\Model\RubricModel;
use Qoyn\RubricEngine\Runtime\Validation\ValidationResult;

/**
 * The Ready-state object (Sprint 2 Phase 4, per
 * design/Sprint2_Phase1_Core_Engine_Architecture.md §4): what RubricBootstrap
 * exposes once - and only once - Loading (and, if configured, Validating)
 * have both completed successfully.
 *
 * A RubricRuntime can only ever be constructed by RubricBootstrap, and only
 * after a RubricModel has been fully loaded and (if a Validator was
 * configured) checked, so its mere existence is itself the "Ready" signal -
 * there is no way to observe a RubricRuntime in a partially initialized
 * state. It carries the ValidationResult it was built from (or null if no
 * Validator was configured) for callers that want to inspect it even under
 * a Permissive failure policy.
 *
 * Implements RubricRepositoryInterface (Sprint 1 Phase 7/8) by delegating
 * every method to the wrapped RubricModel - identical query behavior,
 * wrapped only to attach lifecycle/validation provenance. Introduces no
 * new query logic, no evaluation, no scoring, and no weighting of its own.
 */
final class RubricRuntime implements RubricRepositoryInterface
{
    public function __construct(
        private readonly RubricModel $rubric,
        private readonly ?ValidationResult $validationResult,
    ) {
    }

    /**
     * The ValidationResult this runtime was built from, or null if it was
     * bootstrapped without a Validator configured (load-only mode).
     */
    public function getValidationResult(): ?ValidationResult
    {
        return $this->validationResult;
    }

    public function findDomain(DomainId $domainId): ?DomainModel
    {
        return $this->rubric->findDomain($domainId);
    }

    public function getAllDomains(): array
    {
        return $this->rubric->getAllDomains();
    }

    public function findCriterion(string $criterionId): ?CriterionModel
    {
        return $this->rubric->findCriterion($criterionId);
    }

    public function getAllCriteria(): array
    {
        return $this->rubric->getAllCriteria();
    }

    public function getCriteriaForDomain(DomainId $domainId): array
    {
        return $this->rubric->getCriteriaForDomain($domainId);
    }

    public function findProjectType(ProjectTypeId $projectTypeId): ?ProjectTypeModel
    {
        return $this->rubric->findProjectType($projectTypeId);
    }

    public function getAllProjectTypes(): array
    {
        return $this->rubric->getAllProjectTypes();
    }

    public function getSupportedCriteriaForProjectType(ProjectTypeId $projectTypeId): array
    {
        return $this->rubric->getSupportedCriteriaForProjectType($projectTypeId);
    }

    public function getSupportedDomainsForProjectType(ProjectTypeId $projectTypeId): array
    {
        return $this->rubric->getSupportedDomainsForProjectType($projectTypeId);
    }
}
