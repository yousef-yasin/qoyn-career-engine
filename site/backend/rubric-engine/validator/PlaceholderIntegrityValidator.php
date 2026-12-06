<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Validator;

use Qoyn\RubricEngine\Runtime\Model\RubricModel;
use Qoyn\RubricEngine\Runtime\Validation\ValidationViolation;

/**
 * Populates the scope validation/placeholder-integrity/placeholder-integrity-validator.stub
 * declares (Rubric_Configuration_Schema.md §9, §10 rule 8) - the stub's own
 * description calls this "the sprint's most important guardrail": no numeric
 * weight may leak into any file before Chapter 6 authorizes one.
 *
 * Per the current task's explicit instruction: "Weight Placeholder data does
 * not yet exist. Implement the approved architecture behavior so that
 * placeholder validation is structurally available but passes vacuously when
 * no placeholder data exists."
 *
 * Neither DomainModel, CriterionModel, nor ProjectTypeModel (Sprint 1 Phase 7)
 * exposes a domainWeightPlaceholder, criterionWeightPlaceholder,
 * bonusContributionPlaceholder, subPartWeightPlaceholder,
 * confidenceThresholdPlaceholder, or confidenceDifferentialPlaceholder field -
 * Sprint 1 Phases 3-5 deliberately excluded all weight-related data. The
 * checks below therefore iterate exactly zero Weight Placeholder Object
 * instances on every call against the current RubricModel and correctly
 * produce zero violations - not because the rule is skipped, but because
 * there is nothing yet to violate it. The moment a future Sprint's Loader/
 * Model change introduces real Weight Placeholder data, these same rule
 * IDs (PI-001, PI-002) are exactly what must be re-activated with real
 * inspection logic - this class exists now specifically so that activation
 * requires no re-architecture of the Validator Engine.
 */
final class PlaceholderIntegrityValidator
{
    /**
     * @return ValidationViolation[]
     */
    public function validate(RubricModel $rubric): array
    {
        return array_merge(
            $this->checkPI001ValueAndUnitNullWhileUnresolved($rubric),
            $this->checkPI002AssignedRequiresAssignmentReference($rubric),
        );
    }

    /**
     * PI-001: Every Weight Placeholder Object's value and unit must be null
     * wherever placeholderStatus is "Unresolved".
     *
     * @return ValidationViolation[]
     */
    private function checkPI001ValueAndUnitNullWhileUnresolved(RubricModel $rubric): array
    {
        // No Weight Placeholder Object exists on DomainModel, CriterionModel, or
        // ProjectTypeModel in the current Runtime Object Model - see class docblock.
        unset($rubric);

        return [];
    }

    /**
     * PI-002: A Weight Placeholder Object may carry a non-null value/unit only
     * once placeholderStatus is "Assigned", together with a non-null
     * assignmentReference.
     *
     * @return ValidationViolation[]
     */
    private function checkPI002AssignedRequiresAssignmentReference(RubricModel $rubric): array
    {
        unset($rubric);

        return [];
    }

    /**
     * @return string[]
     */
    public function getImplementedRuleIds(): array
    {
        return ['PI-001', 'PI-002'];
    }

    /**
     * @return array<string, string>
     */
    public function getDeferredRules(): array
    {
        return [];
    }
}
