<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Runtime\Model;

use Qoyn\RubricEngine\Runtime\Enum\CriterionStatus;
use Qoyn\RubricEngine\Runtime\Enum\DomainId;
use Qoyn\RubricEngine\Runtime\Enum\SourceClassification;

/**
 * In-memory representation of one QRS Chapter 3 candidate evaluation
 * criterion.
 *
 * Corresponds to the fields actually populated in reference-data/criteria/
 * *.json (Sprint 1 Phase 4): criterionId, displayName, description,
 * chapter3Reference, chapter4Reference, sourceClassification, status,
 * gateCriterion, criticalFailureEligible, and (where applicable)
 * provisionalReference and crossReferences.
 *
 * criterionId is intentionally a validated string, not a native enum: unlike
 * DomainId/ProjectTypeId (stable, taxonomy-level closed enumerations), the
 * 74 criterionId values are reference-data content that QRS v1.0 Chapter 5
 * §5.4.1-style extension (Rubric_Configuration_Schema.md §14 rule 3) allows
 * to grow over time. Membership-checking a given criterionId against the
 * authoritative set is Loader/Validator logic and is out of scope for this
 * Runtime Foundation phase.
 *
 * Deliberately does NOT model requiredOrBonus, evidence, evaluator,
 * confidence, or any Weight Placeholder - none of these fields are
 * populated by any prior Sprint 1 phase's reference data, so representing
 * them here would model data that does not yet exist rather than data that
 * does.
 *
 * Pure data holder: no evaluation, scoring, or weighting behavior.
 */
final class CriterionModel
{
    /**
     * @param SourceClassification[] $sourceClassification
     * @param string[]|null $crossReferences other criterionId values this
     *        criterion shares an underlying evidence-collection process or
     *        structural relationship with (Rubric_Configuration_Schema.md §5)
     */
    public function __construct(
        public readonly string $criterionId,
        public readonly DomainId $domainId,
        public readonly string $displayName,
        public readonly string $description,
        public readonly string $chapter3Reference,
        public readonly string $chapter4Reference,
        public readonly array $sourceClassification,
        public readonly CriterionStatus $status,
        public readonly bool $gateCriterion,
        public readonly bool $criticalFailureEligible,
        public readonly ?string $provisionalReference = null,
        public readonly ?array $crossReferences = null,
    ) {
    }
}
