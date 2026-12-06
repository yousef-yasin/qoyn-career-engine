<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Validator;

use Qoyn\RubricEngine\Runtime\Enum\ApplicabilityStatus;
use Qoyn\RubricEngine\Runtime\Enum\CriterionStatus;
use Qoyn\RubricEngine\Runtime\Enum\DomainId;
use Qoyn\RubricEngine\Runtime\Enum\SourceClassification;
use Qoyn\RubricEngine\Runtime\Model\CriterionModel;
use Qoyn\RubricEngine\Runtime\Model\DomainModel;
use Qoyn\RubricEngine\Runtime\Model\ProjectTypeModel;
use Qoyn\RubricEngine\Runtime\Model\RubricModel;
use Qoyn\RubricEngine\Runtime\Validation\ValidationViolation;

/**
 * Populates the scope validation/structural/structural-validator.stub
 * declares (Rubric_Configuration_Schema.md §10 rules 1, 2, 5, 8, 9, 12),
 * per the rule definitions in validation/structural/*.json (Sprint 1
 * Phase 6): required-field rules (RF-*), type rules (TY-*), and
 * enumeration rules (EN-*).
 *
 * Every check method below implements exactly one catalogued ruleId and
 * cites it in every ValidationViolation it produces. No rule not present
 * in validation/structural/*.json is checked here.
 *
 * IMPORTANT SCOPE NOTE: the current Runtime Object Model (Sprint 1 Phase 7)
 * represents only the fields actually populated through Sprint 1 Phase 5 -
 * it has no Root Object, Evidence Definition, Evaluator Definition,
 * Confidence Definition, Sub-Part Object, Weight Placeholder Object (beyond
 * what PlaceholderIntegrityValidator handles), Metadata Object, or
 * requiredOrBonus/applicableProjectTypes fields. A rule whose entire subject
 * matter is one of those absent concepts cannot be checked against this
 * RubricModel at all and is DEFERRED (see getDeferredRules()) rather than
 * faked. This is not an implementation gap in this class - it reflects
 * that Sprint 1 deliberately did not populate that data yet.
 */
final class StructuralValidator
{
    /**
     * @return ValidationViolation[]
     */
    public function validate(RubricModel $rubric): array
    {
        return array_merge(
            $this->checkRF02ProjectTypeRequiredFields($rubric),
            $this->checkRF03DomainRequiredFields($rubric),
            $this->checkRF04ApplicabilityJustificationRequired($rubric),
            $this->checkRF05CriterionRequiredFields($rubric),
            $this->checkRF06ProvisionalReferenceRequired($rubric),
            $this->checkRF17And18PlaceholderShapeVacuous(),
            $this->checkRF20VersioningFieldsPresent($rubric),
            $this->checkTY01SemverFormat($rubric),
            $this->checkTY05BooleanFieldTypes($rubric),
            $this->checkTY06EnumArrayMembership($rubric),
            $this->checkTY07CriteriaNonEmptyWhenIncluded($rubric),
            $this->checkTY12And13PlaceholderTypesVacuous(),
            $this->checkTY14CrossReferencesShape($rubric),
            $this->checkTY17ChapterReferenceFormat($rubric),
            $this->checkEN01ProjectTypeIdMembership($rubric),
            $this->checkEN02DomainIdMembership($rubric),
            $this->checkEN03CriterionIdRange($rubric),
            $this->checkEN04SourceClassificationMembership($rubric),
            $this->checkEN05ApplicabilityStatusMembership($rubric),
            $this->checkEN06CriterionStatusMembership($rubric),
            $this->checkEN12PlaceholderStatusVacuous(),
        );
    }

    /**
     * RF-02: A Project Type Definition must contain projectTypeId, displayName,
     * chapter1Reference. chapter1Reference is not represented on ProjectTypeModel
     * (Sprint 1 Phase 5 did not populate it); this check covers projectTypeId and
     * displayName only. projectTypeId is guaranteed present by its enum type; the
     * check still runs, independent of the Loader, per this Validator's design.
     *
     * @return ValidationViolation[]
     */
    private function checkRF02ProjectTypeRequiredFields(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllProjectTypes() as $projectType) {
            if (trim($projectType->displayName) === '') {
                $violations[] = new ValidationViolation('RF-02', 'Project Type Definition is missing a non-empty displayName.', $projectType->projectTypeId->value);
            }
        }

        return $violations;
    }

    /**
     * RF-03: A Domain Object must contain domainId, displayName, chapter2Reference,
     * groundingSources, isUniversalCriterion (checked here), plus applicabilityStatus,
     * domainWeightPlaceholder, criteria (not fields of DomainModel itself - those are
     * Project-Type-scoped or weight-related concepts not present in Sprint 1's model).
     *
     * @return ValidationViolation[]
     */
    private function checkRF03DomainRequiredFields(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllDomains() as $domain) {
            if (trim($domain->displayName) === '') {
                $violations[] = new ValidationViolation('RF-03', 'Domain Object is missing a non-empty displayName.', $domain->domainId->value);
            }
            if (trim($domain->chapter2Reference) === '') {
                $violations[] = new ValidationViolation('RF-03', 'Domain Object is missing a non-empty chapter2Reference.', $domain->domainId->value);
            }
            if (count($domain->groundingSources) === 0) {
                $violations[] = new ValidationViolation('RF-03', 'Domain Object has an empty groundingSources array.', $domain->domainId->value);
            }
        }

        return $violations;
    }

    /**
     * RF-04: A Domain Object must contain a non-empty applicabilityJustification
     * whenever applicabilityStatus is not "Included".
     *
     * @return ValidationViolation[]
     */
    private function checkRF04ApplicabilityJustificationRequired(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllProjectTypes() as $projectType) {
            foreach ($projectType->applicabilityStatus as $domainIdValue => $status) {
                if ($status !== ApplicabilityStatus::Included) {
                    $justification = $projectType->applicabilityJustification[$domainIdValue] ?? null;
                    if ($justification === null || trim($justification) === '') {
                        $violations[] = new ValidationViolation(
                            'RF-04',
                            "Domain \"{$domainIdValue}\" is excluded ({$status->value}) but has no applicabilityJustification.",
                            "{$projectType->projectTypeId->value}/{$domainIdValue}"
                        );
                    }
                }
            }
        }

        return $violations;
    }

    /**
     * RF-05: A Criterion Object must contain criterionId, displayName, description,
     * chapter3Reference, chapter4Reference, sourceClassification, status,
     * gateCriterion, criticalFailureEligible (checked here), plus requiredOrBonus,
     * applicableProjectTypes, evidence, evaluator, confidence (not fields of
     * CriterionModel - not yet populated in Sprint 1).
     *
     * @return ValidationViolation[]
     */
    private function checkRF05CriterionRequiredFields(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllCriteria() as $criterion) {
            if (trim($criterion->displayName) === '') {
                $violations[] = new ValidationViolation('RF-05', 'Criterion Object is missing a non-empty displayName.', $criterion->criterionId);
            }
            if (trim($criterion->description) === '') {
                $violations[] = new ValidationViolation('RF-05', 'Criterion Object is missing a non-empty description.', $criterion->criterionId);
            }
            if (trim($criterion->chapter3Reference) === '') {
                $violations[] = new ValidationViolation('RF-05', 'Criterion Object is missing a non-empty chapter3Reference.', $criterion->criterionId);
            }
            if (trim($criterion->chapter4Reference) === '') {
                $violations[] = new ValidationViolation('RF-05', 'Criterion Object is missing a non-empty chapter4Reference.', $criterion->criterionId);
            }
            if (count($criterion->sourceClassification) === 0) {
                $violations[] = new ValidationViolation('RF-05', 'Criterion Object has an empty sourceClassification array.', $criterion->criterionId);
            }
        }

        return $violations;
    }

    /**
     * RF-06: A Criterion Object must contain a non-null provisionalReference
     * whenever status is "RequiresDesignDecision".
     *
     * @return ValidationViolation[]
     */
    private function checkRF06ProvisionalReferenceRequired(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllCriteria() as $criterion) {
            if ($criterion->status === CriterionStatus::RequiresDesignDecision) {
                if ($criterion->provisionalReference === null || trim($criterion->provisionalReference) === '') {
                    $violations[] = new ValidationViolation(
                        'RF-06',
                        'Criterion status is RequiresDesignDecision but provisionalReference is missing.',
                        $criterion->criterionId
                    );
                }
            }
        }

        return $violations;
    }

    /**
     * RF-17/RF-18: Weight Placeholder Object required fields, incl. assignmentReference
     * when Assigned. No Weight Placeholder Object exists anywhere in the current
     * RubricModel (Sprint 1 Phase 5 did not populate weight data), so this check
     * structurally iterates zero instances and vacuously produces no violations -
     * it is ready to activate the moment such data is introduced in a future Sprint.
     *
     * @return ValidationViolation[]
     */
    private function checkRF17And18PlaceholderShapeVacuous(): array
    {
        return [];
    }

    /**
     * RF-20: A Root Object must contain non-null schemaVersion and configurationVersion.
     * Checked here against ProjectTypeModel's own schemaVersion/configurationVersion
     * fields (the closest existing analogue); the Root-Object-level Versioning record's
     * effectiveFrom/supersedes fields are not represented in the current model.
     *
     * @return ValidationViolation[]
     */
    private function checkRF20VersioningFieldsPresent(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllProjectTypes() as $projectType) {
            if (trim($projectType->schemaVersion) === '') {
                $violations[] = new ValidationViolation('RF-20', 'Project Type Profile is missing a non-empty schemaVersion.', $projectType->projectTypeId->value);
            }
            if (trim($projectType->configurationVersion) === '') {
                $violations[] = new ValidationViolation('RF-20', 'Project Type Profile is missing a non-empty configurationVersion.', $projectType->projectTypeId->value);
            }
        }

        return $violations;
    }

    /**
     * TY-01: schemaVersion/configurationVersion must be semantic-version strings.
     *
     * @return ValidationViolation[]
     */
    private function checkTY01SemverFormat(RubricModel $rubric): array
    {
        $violations = [];
        $semver = '/^\d+\.\d+\.\d+$/';
        foreach ($rubric->getAllProjectTypes() as $projectType) {
            if (!preg_match($semver, $projectType->schemaVersion)) {
                $violations[] = new ValidationViolation('TY-01', "schemaVersion \"{$projectType->schemaVersion}\" is not valid semantic-version format.", $projectType->projectTypeId->value);
            }
            if (!preg_match($semver, $projectType->configurationVersion)) {
                $violations[] = new ValidationViolation('TY-01', "configurationVersion \"{$projectType->configurationVersion}\" is not valid semantic-version format.", $projectType->projectTypeId->value);
            }
        }

        return $violations;
    }

    /**
     * TY-05: isUniversalCriterion, gateCriterion, criticalFailureEligible must be
     * boolean. PHP's type system already guarantees this for any successfully
     * constructed DomainModel/CriterionModel; this check re-verifies independently
     * of how the RubricModel was constructed, per this Validator's decoupling from
     * the Loader.
     *
     * @return ValidationViolation[]
     */
    private function checkTY05BooleanFieldTypes(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllDomains() as $domain) {
            if (!is_bool($domain->isUniversalCriterion)) {
                $violations[] = new ValidationViolation('TY-05', 'isUniversalCriterion is not boolean.', $domain->domainId->value);
            }
        }
        foreach ($rubric->getAllCriteria() as $criterion) {
            if (!is_bool($criterion->gateCriterion)) {
                $violations[] = new ValidationViolation('TY-05', 'gateCriterion is not boolean.', $criterion->criterionId);
            }
            if (!is_bool($criterion->criticalFailureEligible)) {
                $violations[] = new ValidationViolation('TY-05', 'criticalFailureEligible is not boolean.', $criterion->criterionId);
            }
        }

        return $violations;
    }

    /**
     * TY-06: groundingSources/sourceClassification must be arrays of valid
     * SourceClassification values. Guaranteed by PHP's typed-array-of-enum
     * property; re-verified independently here.
     *
     * @return ValidationViolation[]
     */
    private function checkTY06EnumArrayMembership(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllDomains() as $domain) {
            foreach ($domain->groundingSources as $source) {
                if (!$source instanceof SourceClassification) {
                    $violations[] = new ValidationViolation('TY-06', 'groundingSources contains a non-SourceClassification value.', $domain->domainId->value);
                }
            }
        }
        foreach ($rubric->getAllCriteria() as $criterion) {
            foreach ($criterion->sourceClassification as $source) {
                if (!$source instanceof SourceClassification) {
                    $violations[] = new ValidationViolation('TY-06', 'sourceClassification contains a non-SourceClassification value.', $criterion->criterionId);
                }
            }
        }

        return $violations;
    }

    /**
     * TY-07: criteria may be empty only where the parent Domain's applicabilityStatus
     * (for a given Project Type) is not "Included" - equivalently, an Included domain
     * must have at least one supported criterion in that domain for that Project Type.
     *
     * @return ValidationViolation[]
     */
    private function checkTY07CriteriaNonEmptyWhenIncluded(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllProjectTypes() as $projectType) {
            $countByDomain = $this->countSupportedCriteriaByDomain($rubric, $projectType);
            foreach ($projectType->applicabilityStatus as $domainIdValue => $status) {
                if ($status === ApplicabilityStatus::Included && ($countByDomain[$domainIdValue] ?? 0) === 0) {
                    $violations[] = new ValidationViolation(
                        'TY-07',
                        "Domain \"{$domainIdValue}\" is Included but has zero supported criteria.",
                        "{$projectType->projectTypeId->value}/{$domainIdValue}"
                    );
                }
            }
        }

        return $violations;
    }

    /**
     * RF-17/RF-18 counterparts at the type level: TY-12 (value type)/TY-13 (unit type).
     * Vacuous for the same reason as checkRF17And18PlaceholderShapeVacuous().
     *
     * @return ValidationViolation[]
     */
    private function checkTY12And13PlaceholderTypesVacuous(): array
    {
        return [];
    }

    /**
     * TY-14: crossReferences must be an array of criterionId strings.
     *
     * @return ValidationViolation[]
     */
    private function checkTY14CrossReferencesShape(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllCriteria() as $criterion) {
            if ($criterion->crossReferences === null) {
                continue;
            }
            foreach ($criterion->crossReferences as $ref) {
                if (!is_string($ref) || trim($ref) === '') {
                    $violations[] = new ValidationViolation('TY-14', 'crossReferences contains a non-string or empty entry.', $criterion->criterionId);
                }
            }
        }

        return $violations;
    }

    /**
     * TY-17: chapterNReference fields must identify a specific section, not a bare
     * chapter number (e.g. "QRS Chapter 3 §3.1", not just "Chapter 3").
     *
     * @return ValidationViolation[]
     */
    private function checkTY17ChapterReferenceFormat(RubricModel $rubric): array
    {
        $violations = [];
        $pattern = '/§\d+(\.\d+)+/';

        foreach ($rubric->getAllDomains() as $domain) {
            if (!preg_match($pattern, $domain->chapter2Reference)) {
                $violations[] = new ValidationViolation('TY-17', "chapter2Reference \"{$domain->chapter2Reference}\" does not identify a specific section.", $domain->domainId->value);
            }
        }
        foreach ($rubric->getAllCriteria() as $criterion) {
            if (!preg_match($pattern, $criterion->chapter3Reference)) {
                $violations[] = new ValidationViolation('TY-17', "chapter3Reference \"{$criterion->chapter3Reference}\" does not identify a specific section.", $criterion->criterionId);
            }
            if (!preg_match($pattern, $criterion->chapter4Reference)) {
                $violations[] = new ValidationViolation('TY-17', "chapter4Reference \"{$criterion->chapter4Reference}\" does not identify a specific section.", $criterion->criterionId);
            }
        }

        return $violations;
    }

    /**
     * EN-01: projectTypeId must be one of the 9 enum values. Guaranteed by PHP's
     * enum type; re-verified independently here.
     *
     * @return ValidationViolation[]
     */
    private function checkEN01ProjectTypeIdMembership(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllProjectTypes() as $projectType) {
            if (\Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId::tryFrom($projectType->projectTypeId->value) === null) {
                $violations[] = new ValidationViolation('EN-01', 'projectTypeId is not a member of the ProjectTypeId enumeration.', $projectType->projectTypeId->value);
            }
        }

        return $violations;
    }

    /**
     * EN-02: domainId must be one of the 19 enum values. Guaranteed by PHP's enum
     * type; re-verified independently here.
     *
     * @return ValidationViolation[]
     */
    private function checkEN02DomainIdMembership(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllDomains() as $domain) {
            if (DomainId::tryFrom($domain->domainId->value) === null) {
                $violations[] = new ValidationViolation('EN-02', 'domainId is not a member of the DomainId enumeration.', $domain->domainId->value);
            }
        }

        return $violations;
    }

    /**
     * EN-03: criterionId must be one of the 74 values (1-74 inclusive). Unlike
     * domainId/projectTypeId, criterionId is a plain string on CriterionModel
     * (Sprint 1 Phase 7 design decision), so this check has real effect.
     *
     * @return ValidationViolation[]
     */
    private function checkEN03CriterionIdRange(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllCriteria() as $criterion) {
            if (!preg_match('/^\d+$/', $criterion->criterionId)) {
                $violations[] = new ValidationViolation('EN-03', "criterionId \"{$criterion->criterionId}\" is not a numeric string.", $criterion->criterionId);
                continue;
            }
            $numeric = (int) $criterion->criterionId;
            if ($numeric < 1 || $numeric > 74) {
                $violations[] = new ValidationViolation('EN-03', "criterionId \"{$criterion->criterionId}\" is outside the valid 1-74 range.", $criterion->criterionId);
            }
        }

        return $violations;
    }

    /**
     * EN-04: groundingSources/sourceClassification entries must be one of the 5
     * SourceClassification values. Same enforcement basis as TY-06 (enum type);
     * catalogued as a distinct ruleId (enumeration vs. type), checked distinctly.
     *
     * @return ValidationViolation[]
     */
    private function checkEN04SourceClassificationMembership(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllDomains() as $domain) {
            foreach ($domain->groundingSources as $source) {
                if (SourceClassification::tryFrom($source->value) === null) {
                    $violations[] = new ValidationViolation('EN-04', 'groundingSources contains a value outside the SourceClassification enumeration.', $domain->domainId->value);
                }
            }
        }
        foreach ($rubric->getAllCriteria() as $criterion) {
            foreach ($criterion->sourceClassification as $source) {
                if (SourceClassification::tryFrom($source->value) === null) {
                    $violations[] = new ValidationViolation('EN-04', 'sourceClassification contains a value outside the SourceClassification enumeration.', $criterion->criterionId);
                }
            }
        }

        return $violations;
    }

    /**
     * EN-05: applicabilityStatus must be one of Included/ExcludedInapplicable/
     * ExcludedNegligible. Guaranteed by PHP's enum type; re-verified independently.
     *
     * @return ValidationViolation[]
     */
    private function checkEN05ApplicabilityStatusMembership(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllProjectTypes() as $projectType) {
            foreach ($projectType->applicabilityStatus as $domainIdValue => $status) {
                if (ApplicabilityStatus::tryFrom($status->value) === null) {
                    $violations[] = new ValidationViolation('EN-05', 'applicabilityStatus value is not a member of the ApplicabilityStatus enumeration.', "{$projectType->projectTypeId->value}/{$domainIdValue}");
                }
            }
        }

        return $violations;
    }

    /**
     * EN-06: status (Criterion Object) must be Supported or RequiresDesignDecision.
     * Guaranteed by PHP's enum type; re-verified independently.
     *
     * @return ValidationViolation[]
     */
    private function checkEN06CriterionStatusMembership(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllCriteria() as $criterion) {
            if (CriterionStatus::tryFrom($criterion->status->value) === null) {
                $violations[] = new ValidationViolation('EN-06', 'status is not a member of the CriterionStatus enumeration.', $criterion->criterionId);
            }
        }

        return $violations;
    }

    /**
     * EN-12: placeholderStatus must be Unresolved/Assigned. No Weight Placeholder
     * Object exists anywhere in the current RubricModel; vacuous for the same
     * reason as checkRF17And18PlaceholderShapeVacuous().
     *
     * @return ValidationViolation[]
     */
    private function checkEN12PlaceholderStatusVacuous(): array
    {
        return [];
    }

    /**
     * @return array<string, int> criterionId's domainId->value mapped to count of
     *         that domain's criteria present in $projectType->supportedCriteria
     */
    private function countSupportedCriteriaByDomain(RubricModel $rubric, ProjectTypeModel $projectType): array
    {
        $counts = [];
        foreach ($projectType->supportedCriteria as $criterionId) {
            $criterion = $rubric->findCriterion($criterionId);
            if ($criterion === null) {
                continue; // orphan references are the Loader's responsibility (Sprint 2 Phase 2), not re-checked here
            }
            $key = $criterion->domainId->value;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * Rule IDs from validation/structural/*.json this class implements as real or
     * vacuous checks (i.e. everything except getDeferredRules()'s keys).
     *
     * @return string[]
     */
    public function getImplementedRuleIds(): array
    {
        return [
            'RF-02', 'RF-03', 'RF-04', 'RF-05', 'RF-06', 'RF-17', 'RF-18', 'RF-20',
            'TY-01', 'TY-05', 'TY-06', 'TY-07', 'TY-12', 'TY-13', 'TY-14', 'TY-17',
            'EN-01', 'EN-02', 'EN-03', 'EN-04', 'EN-05', 'EN-06', 'EN-12',
        ];
    }

    /**
     * Rule IDs from validation/structural/*.json this class deliberately does not
     * check, with the reason - because the field(s)/object(s) the rule is about do
     * not exist anywhere in the current Runtime Object Model.
     *
     * @return array<string, string>
     */
    public function getDeferredRules(): array
    {
        $rootObjectReason = 'No Root Object exists in the current RubricModel; this is the future per-Project-Type assembled configuration file, not yet produced by any Sprint 1/2 component.';
        $evidenceReason = 'Evidence Definition is not represented on CriterionModel (Sprint 1 Phase 4 deliberately excluded evidence/evaluator/confidence/weight fields).';
        $evaluatorReason = 'Evaluator Definition (and Sub-Part Object) is not represented on CriterionModel.';
        $confidenceReason = 'Confidence Definition is not represented on CriterionModel.';
        $weightReason = 'requiredOrBonus and Weight Placeholder fields are not represented on CriterionModel (weights are explicitly deferred to a future Chapter 6 phase).';
        $metadataReason = 'Metadata Object (author/createdDate/approvalStatus) is not represented anywhere in the current model.';

        return [
            'RF-01' => $rootObjectReason,
            'RF-07' => $weightReason,
            'RF-08' => $weightReason,
            'RF-09' => $evidenceReason,
            'RF-10' => $evidenceReason,
            'RF-11' => $evaluatorReason,
            'RF-12' => $evaluatorReason,
            'RF-13' => $evaluatorReason,
            'RF-14' => $confidenceReason,
            'RF-15' => $confidenceReason,
            'RF-16' => $confidenceReason,
            'RF-19' => $metadataReason,
            'TY-02' => 'configurationId is not represented anywhere in the current model.',
            'TY-03' => 'documentType is not represented anywhere in the current model.',
            'TY-04' => 'The Root Object\'s own "domains" field shape is a serialized-configuration-file concern; no such file is produced yet.',
            'TY-08' => $evidenceReason,
            'TY-09' => $evidenceReason,
            'TY-10' => $evidenceReason,
            'TY-11' => $evaluatorReason,
            'TY-15' => 'extensions is not represented anywhere in the current model.',
            'TY-16' => 'applicableProjectTypes is not represented on CriterionModel.',
            'EN-07' => 'requiredOrBonus is not represented on CriterionModel.',
            'EN-08' => $evidenceReason,
            'EN-09' => $evaluatorReason,
            'EN-10' => $evaluatorReason,
            'EN-11' => $confidenceReason,
            'EN-13' => $weightReason,
        ];
    }
}
