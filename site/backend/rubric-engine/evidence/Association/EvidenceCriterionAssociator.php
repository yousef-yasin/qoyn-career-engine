<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Evidence\Association;

use Qoyn\RubricEngine\Evidence\Enum\EvidenceType;
use Qoyn\RubricEngine\Evidence\Requirements\CriterionEvidenceRequirements;

/**
 * Sprint 3 Phase 2, responsibility 4: given a classified Evidence Type and
 * the set of criteria actually relevant to this Submission's Project Type
 * (per RubricRepositoryInterface, Sprint 1/2 - read-only), determine which
 * criterionIds this evidence is potentially relevant to.
 *
 * This is a purely structural, type-membership association - "this
 * evidence's type matches what this criterion's QRS Chapter 4 methodology
 * names as Required Evidence" - never a judgment that the evidence
 * actually satisfies the criterion. That judgment (sufficiency, adequacy,
 * pass/fail) belongs entirely to Criterion Evaluation, explicitly out of
 * scope for this phase.
 */
final class EvidenceCriterionAssociator
{
    public function __construct(private readonly CriterionEvidenceRequirements $requirements)
    {
    }

    /**
     * @param string[] $candidateCriterionIds criterionIds the governing
     *        ProjectTypeModel actually supports (via
     *        RubricRepositoryInterface::getSupportedCriteriaForProjectType())
     * @return string[] the subset of $candidateCriterionIds whose declared
     *         Required Evidence Types include $evidenceType
     */
    public function associate(EvidenceType $evidenceType, array $candidateCriterionIds): array
    {
        $related = [];
        foreach ($candidateCriterionIds as $criterionId) {
            $requiredTypes = $this->requirements->getRequiredEvidenceTypes($criterionId);
            if (in_array($evidenceType, $requiredTypes, true)) {
                $related[] = $criterionId;
            }
        }

        return $related;
    }
}
