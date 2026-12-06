<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Evidence;

use Qoyn\RubricEngine\Evidence\Enum\EvidenceType;

/**
 * One immutable, classified piece of Evidence (Sprint 3 Phase 2,
 * responsibility 5), per QRS v1.0 Chapter 4 §4.0.2's six-category
 * taxonomy and QPES v1.0 §9 layer 2's own framing: "this layer produces
 * Evidence only; it does not itself render judgments."
 *
 * Structurally cannot represent an unsupported Evidence Type: evidenceType
 * is typed as the EvidenceType enum (Sprint 3 Phase 2), so no instance of
 * this class can ever exist with an evidence type outside the six
 * QRS-defined categories - PHP's type system enforces this at
 * construction, the same discipline Sprint 1 Phase 7 already applied to
 * DomainModel/CriterionModel/ProjectTypeModel.
 *
 * Immutable: readonly properties, no setters, `final`. Carries no score,
 * no pass/fail judgment, and no weight - only what was found, its type,
 * and which criteria it is potentially relevant to (a structural
 * association by Evidence Type match, per Association/
 * EvidenceCriterionAssociator - never a judgment that the evidence
 * actually satisfies any of those criteria).
 */
final class EvidenceObject
{
    /**
     * @param string[] $relatedCriterionIds criterionId values this evidence
     *        is potentially relevant to, by declared Evidence Type match -
     *        not a claim that any of them are satisfied
     */
    public function __construct(
        public readonly string $evidenceId,
        public readonly EvidenceType $evidenceType,
        public readonly SubmissionArtifact $sourceArtifact,
        public readonly string $description,
        public readonly array $relatedCriterionIds,
    ) {
    }
}
