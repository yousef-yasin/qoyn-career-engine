<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\WeightingProfile\Loading;

use Qoyn\RubricEngine\Runtime\Contract\RubricRepositoryInterface;
use Qoyn\RubricEngine\Runtime\Enum\ApplicabilityStatus;
use Qoyn\RubricEngine\Runtime\Model\ProjectTypeModel;
use Qoyn\RubricEngine\WeightingProfile\CriterionWeightPlaceholder;
use Qoyn\RubricEngine\WeightingProfile\DomainWeightPlaceholder;
use Qoyn\RubricEngine\WeightingProfile\Enum\PlaceholderStatus;
use Qoyn\RubricEngine\WeightingProfile\Enum\RequiredOrBonusDesignation;
use Qoyn\RubricEngine\WeightingProfile\Exception\WeightPlaceholderIntegrityException;
use Qoyn\RubricEngine\WeightingProfile\OverallWeightPlaceholder;
use Qoyn\RubricEngine\WeightingProfile\WeightingProfile;

/**
 * Sprint 4 Phase 2, responsibility 7 (Placeholder loading pipeline):
 * assembles one WeightingProfile for one Project Type, per the approved
 * design/Sprint4_Phase1_Weighting_Architecture.md §0.1/§2/§3.
 *
 * Every fact this pipeline uses to decide *which* Domains/criteria receive
 * a placeholder is already frozen, read-only Sprint 1 data
 * (ProjectTypeModel::$applicabilityStatus, ::$supportedCriteria,
 * CriterionModel::$gateCriterion/::$domainId) - this phase introduces no
 * new reference-data file of its own, since there is no substantive,
 * per-instance numeric or classificatory content to externalize yet: every
 * placeholder this pipeline constructs is Unresolved, with a null value and
 * unit, and the one categorical fact still open (Required vs. Bonus,
 * QRS v1.0 Chapter 5 §5.12 item 11) has no grounded source to populate from
 * (see CriterionWeightPlaceholder's own docblock). A future Sprint that
 * actually populates production values will need its own reference data at
 * that time; this pipeline's structure does not need to anticipate its
 * shape today.
 *
 * Contains no weight assignment, no score calculation, no aggregation, and
 * no formula of any kind - only structural loading and integrity
 * validation. Deterministic: the same ProjectTypeModel and
 * RubricRepositoryInterface always produce byte-identical output, since
 * both are read-only and this pipeline holds no mutable state.
 */
final class WeightingProfileLoadingPipeline
{
    private const DOMAIN_WEIGHT_DECISION_REFERENCE = 'QRS v1.0 Chapter 5 §5.12 item 2';
    private const CRITERION_WEIGHT_DECISION_REFERENCE = 'QRS v1.0 Chapter 5 §5.12 item 3';
    private const OVERALL_WEIGHT_DECISION_REFERENCE = 'QRS v1.0 Chapter 5 §5.12 items 8 and 17';

    public function load(ProjectTypeModel $projectType, RubricRepositoryInterface $rubric): WeightingProfile
    {
        return new WeightingProfile(
            projectTypeId: $projectType->projectTypeId,
            domainWeightPlaceholders: $this->loadDomainWeightPlaceholders($projectType, $rubric),
            criterionWeightPlaceholders: $this->loadCriterionWeightPlaceholders($projectType, $rubric),
            bonusWeightPlaceholders: [],
            overallWeightPlaceholder: new OverallWeightPlaceholder(
                projectTypeId: $projectType->projectTypeId,
                placeholderStatus: PlaceholderStatus::Unresolved,
                openNumericDecisionReference: self::OVERALL_WEIGHT_DECISION_REFERENCE,
            ),
        );
    }

    /**
     * @return DomainWeightPlaceholder[]
     */
    private function loadDomainWeightPlaceholders(ProjectTypeModel $projectType, RubricRepositoryInterface $rubric): array
    {
        $placeholders = [];

        foreach ($rubric->getAllDomains() as $domain) {
            $status = $projectType->applicabilityStatus[$domain->domainId->value] ?? null;

            if ($status === null) {
                throw new WeightPlaceholderIntegrityException(
                    "Project Type \"{$projectType->projectTypeId->value}\" has no applicabilityStatus entry for "
                    . "domainId \"{$domain->domainId->value}\" - every Domain must be represented (QRS v1.0 Chapter 5 §5.2 rule 1)."
                );
            }

            if ($status === ApplicabilityStatus::Included) {
                $placeholders[] = new DomainWeightPlaceholder(
                    domainId: $domain->domainId,
                    projectTypeId: $projectType->projectTypeId,
                    placeholderStatus: PlaceholderStatus::Unresolved,
                    openNumericDecisionReference: self::DOMAIN_WEIGHT_DECISION_REFERENCE,
                );
                continue;
            }

            // Excluded* (ExcludedInapplicable / ExcludedNegligible): no
            // DomainWeightPlaceholder is created (see DomainWeightPlaceholder's
            // own docblock) - only the two structural integrity checks below
            // are performed here.
            if ($domain->isUniversalCriterion) {
                throw new WeightPlaceholderIntegrityException(
                    "Domain \"{$domain->domainId->value}\" is a Universal Criterion domain but Project Type "
                    . "\"{$projectType->projectTypeId->value}\" marks it Excluded, violating QRS v1.0 Chapter 5 §5.2 rule 2."
                );
            }

            $justification = $projectType->applicabilityJustification[$domain->domainId->value] ?? null;
            if ($justification === null || $justification === '') {
                throw new WeightPlaceholderIntegrityException(
                    "Domain \"{$domain->domainId->value}\" is Excluded for Project Type "
                    . "\"{$projectType->projectTypeId->value}\" but has no applicabilityJustification, "
                    . 'violating Rubric_Configuration_Schema.md §10 Validation Rule 4.'
                );
            }
        }

        return $placeholders;
    }

    /**
     * @return CriterionWeightPlaceholder[]
     */
    private function loadCriterionWeightPlaceholders(ProjectTypeModel $projectType, RubricRepositoryInterface $rubric): array
    {
        $placeholders = [];

        foreach ($rubric->getSupportedCriteriaForProjectType($projectType->projectTypeId) as $criterion) {
            if ($criterion->gateCriterion) {
                // Structurally excluded from the entire Weight Hierarchy -
                // Rubric_Configuration_Schema.md §9's Gate Criterion rule.
                continue;
            }

            $placeholders[] = new CriterionWeightPlaceholder(
                criterionId: $criterion->criterionId,
                domainId: $criterion->domainId,
                projectTypeId: $projectType->projectTypeId,
                requiredOrBonusDesignation: RequiredOrBonusDesignation::Unresolved,
                placeholderStatus: PlaceholderStatus::Unresolved,
                openNumericDecisionReference: self::CRITERION_WEIGHT_DECISION_REFERENCE,
            );
        }

        return $placeholders;
    }
}
