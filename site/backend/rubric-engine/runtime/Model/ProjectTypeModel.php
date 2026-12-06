<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Runtime\Model;

use Qoyn\RubricEngine\Runtime\Enum\ApplicabilityStatus;
use Qoyn\RubricEngine\Runtime\Enum\DomainId;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;

/**
 * In-memory representation of one QRS Chapter 1 Project Type Profile.
 *
 * Corresponds exactly to the ten fields populated in
 * reference-data/project-types/*.json (Sprint 1 Phase 5): projectTypeId,
 * displayName, schemaVersion, configurationVersion, supportedDomains,
 * excludedDomains, applicabilityStatus, applicabilityJustification,
 * supportedCriteria, excludedCriteria.
 *
 * Deliberately does NOT model a Bonus Profile, Weight Placeholders, or a
 * resolved/assembled Root Object (Rubric_Configuration_Schema.md §1) - none
 * of these are populated by any prior Sprint 1 phase, and assembling a full
 * per-Project-Type configuration from this profile plus Model\DomainModel
 * and Model\CriterionModel is Loader/assembly logic, out of scope here.
 *
 * The two query methods below only test set membership against already-
 * loaded data; they perform no evaluation, scoring, or weighting.
 */
final class ProjectTypeModel
{
    /**
     * @param DomainId[] $supportedDomains
     * @param DomainId[] $excludedDomains
     * @param array<string, ApplicabilityStatus> $applicabilityStatus keyed by DomainId::value, all 19 domains present
     * @param array<string, string> $applicabilityJustification keyed by DomainId::value, present only for excluded domains
     * @param string[] $supportedCriteria criterionId values
     * @param string[] $excludedCriteria criterionId values
     */
    public function __construct(
        public readonly ProjectTypeId $projectTypeId,
        public readonly string $displayName,
        public readonly string $schemaVersion,
        public readonly string $configurationVersion,
        public readonly array $supportedDomains,
        public readonly array $excludedDomains,
        public readonly array $applicabilityStatus,
        public readonly array $applicabilityJustification,
        public readonly array $supportedCriteria,
        public readonly array $excludedCriteria,
    ) {
    }

    public function isDomainSupported(DomainId $domainId): bool
    {
        foreach ($this->supportedDomains as $supported) {
            if ($supported === $domainId) {
                return true;
            }
        }

        return false;
    }

    public function isCriterionSupported(string $criterionId): bool
    {
        return in_array($criterionId, $this->supportedCriteria, true);
    }
}
