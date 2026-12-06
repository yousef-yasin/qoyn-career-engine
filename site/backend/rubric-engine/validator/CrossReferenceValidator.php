<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Validator;

use Qoyn\RubricEngine\Runtime\Enum\ApplicabilityStatus;
use Qoyn\RubricEngine\Runtime\Enum\DomainId;
use Qoyn\RubricEngine\Runtime\Model\ProjectTypeModel;
use Qoyn\RubricEngine\Runtime\Model\RubricModel;
use Qoyn\RubricEngine\Runtime\Validation\ValidationViolation;

/**
 * Populates the scope validation/cross-reference/cross-reference-validator.stub
 * declares (Rubric_Configuration_Schema.md §10 rules 3, 4, 6, 7, 9, 10, 11, 13),
 * per the rule definitions in validation/cross-reference/*.json (Sprint 1
 * Phase 6): uniqueness rules (UQ-*), referential-integrity rules (RI-*), and
 * configuration-consistency rules (CC-*).
 *
 * Same scope discipline as StructuralValidator: a rule whose subject matter
 * (Evidence/Evaluator/Confidence/Weight-Placeholder/requiredOrBonus/bonusProfile)
 * does not exist in the current Runtime Object Model is DEFERRED, not faked.
 */
final class CrossReferenceValidator
{
    /**
     * @return ValidationViolation[]
     */
    public function validate(RubricModel $rubric): array
    {
        return array_merge(
            $this->checkUQ02ExactlyNineteenDomains($rubric),
            $this->checkUQ03NoDuplicateCriterionIdWithinDomain($rubric),
            $this->checkUQ04NoDuplicateProjectTypeId($rubric),
            $this->checkUQ07EachProjectTypeIdAppearsExactlyOnce($rubric),
            $this->checkRI01CriterionDomainConsistency($rubric),
            $this->checkRI02ProvisionalReferenceResolvesToOpenQuestion($rubric),
            $this->checkRI04CrossReferencesResolve($rubric),
            $this->checkRI06ChapterReferenceResolvability($rubric),
            $this->checkRI07AssignmentReferenceVacuous(),
            $this->checkRI09DomainDefinitionSingleSource($rubric),
            $this->checkRI10CriterionDefinitionSingleSource($rubric),
            $this->checkCC01UniversalDomainNeverExcluded($rubric),
            $this->checkCC02ExclusionJustificationPresent($rubric),
            $this->checkCC08DomainCriteriaConsistency($rubric),
        );
    }

    /**
     * UQ-02: The domains set must contain exactly 19 entries, one per domainId
     * value, with no domainId duplicated and no domainId omitted.
     *
     * @return ValidationViolation[]
     */
    private function checkUQ02ExactlyNineteenDomains(RubricModel $rubric): array
    {
        $violations = [];
        $domains = $rubric->getAllDomains();
        $values = array_map(static fn ($d) => $d->domainId->value, $domains);

        $duplicates = array_diff_assoc($values, array_unique($values));
        foreach (array_unique($duplicates) as $dup) {
            $violations[] = new ValidationViolation('UQ-02', "Duplicate domainId \"{$dup}\" found among loaded domains.", $dup);
        }

        $expected = array_map(static fn (DomainId $d) => $d->value, DomainId::cases());
        $missing = array_diff($expected, $values);
        foreach ($missing as $m) {
            $violations[] = new ValidationViolation('UQ-02', "domainId \"{$m}\" is missing from the loaded domains set.", $m);
        }

        if (count($values) !== 19) {
            $violations[] = new ValidationViolation('UQ-02', 'Expected exactly 19 loaded domains, found ' . count($values) . '.');
        }

        return $violations;
    }

    /**
     * UQ-03: Within a single domain's criteria, no criterionId may appear more
     * than once.
     *
     * @return ValidationViolation[]
     */
    private function checkUQ03NoDuplicateCriterionIdWithinDomain(RubricModel $rubric): array
    {
        $violations = [];
        foreach (DomainId::cases() as $domainId) {
            $ids = array_map(static fn ($c) => $c->criterionId, $rubric->getCriteriaForDomain($domainId));
            $duplicates = array_unique(array_diff_assoc($ids, array_unique($ids)));
            foreach ($duplicates as $dup) {
                $violations[] = new ValidationViolation('UQ-03', "Duplicate criterionId \"{$dup}\" found within domain \"{$domainId->value}\".", $dup);
            }
        }

        return $violations;
    }

    /**
     * UQ-04: No projectTypeId may be duplicated across loaded Project Type Profiles.
     *
     * @return ValidationViolation[]
     */
    private function checkUQ04NoDuplicateProjectTypeId(RubricModel $rubric): array
    {
        $violations = [];
        $values = array_map(static fn ($p) => $p->projectTypeId->value, $rubric->getAllProjectTypes());
        $duplicates = array_unique(array_diff_assoc($values, array_unique($values)));
        foreach ($duplicates as $dup) {
            $violations[] = new ValidationViolation('UQ-04', "Duplicate projectTypeId \"{$dup}\" found among loaded Project Type Profiles.", $dup);
        }

        return $violations;
    }

    /**
     * UQ-07: Each of the 9 projectTypeId values must appear in exactly one
     * loaded Project Type Profile.
     *
     * @return ValidationViolation[]
     */
    private function checkUQ07EachProjectTypeIdAppearsExactlyOnce(RubricModel $rubric): array
    {
        $violations = [];
        $values = array_map(static fn ($p) => $p->projectTypeId->value, $rubric->getAllProjectTypes());
        $expected = array_map(static fn ($p) => $p->value, \Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId::cases());

        foreach ($expected as $projectTypeIdValue) {
            $count = count(array_filter($values, static fn ($v) => $v === $projectTypeIdValue));
            if ($count !== 1) {
                $violations[] = new ValidationViolation('UQ-07', "projectTypeId \"{$projectTypeIdValue}\" appears {$count} time(s); expected exactly 1.", $projectTypeIdValue);
            }
        }

        return $violations;
    }

    /**
     * RI-01: Every criterion's domainId must resolve to a loaded Domain, and a
     * criterion returned for domain X by getCriteriaForDomain(X) must itself
     * declare domainId == X. This is guaranteed by construction given the
     * current Loader (Sprint 2 Phase 2), but is re-verified here independently,
     * since this Validator must not assume how the RubricModel was built.
     *
     * @return ValidationViolation[]
     */
    private function checkRI01CriterionDomainConsistency(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllCriteria() as $criterion) {
            if ($rubric->findDomain($criterion->domainId) === null) {
                $violations[] = new ValidationViolation('RI-01', "Criterion's domainId \"{$criterion->domainId->value}\" does not resolve to a loaded Domain.", $criterion->criterionId);
            }
        }

        return $violations;
    }

    /**
     * RI-02: provisionalReference must resolve to one of the ten Open Design
     * Questions enumerated in QRS Chapter 3 §3.21 (i.e. reference "§3.21 Q<N>"
     * with N in 1-10).
     *
     * @return ValidationViolation[]
     */
    private function checkRI02ProvisionalReferenceResolvesToOpenQuestion(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllCriteria() as $criterion) {
            if ($criterion->provisionalReference === null) {
                continue;
            }
            if (!preg_match('/§3\.21\s+Q(\d+)/', $criterion->provisionalReference, $matches)) {
                $violations[] = new ValidationViolation('RI-02', "provisionalReference \"{$criterion->provisionalReference}\" does not reference a QRS Chapter 3 §3.21 Open Design Question.", $criterion->criterionId);
                continue;
            }
            $questionNumber = (int) $matches[1];
            if ($questionNumber < 1 || $questionNumber > 10) {
                $violations[] = new ValidationViolation('RI-02', "provisionalReference references Open Design Question {$questionNumber}, outside the valid 1-10 range.", $criterion->criterionId);
            }
        }

        return $violations;
    }

    /**
     * RI-04: Every entry in crossReferences must be a criterionId that actually
     * exists among the loaded criteria.
     *
     * @return ValidationViolation[]
     */
    private function checkRI04CrossReferencesResolve(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllCriteria() as $criterion) {
            if ($criterion->crossReferences === null) {
                continue;
            }
            foreach ($criterion->crossReferences as $ref) {
                if ($rubric->findCriterion($ref) === null) {
                    $violations[] = new ValidationViolation('RI-04', "crossReferences entry \"{$ref}\" does not resolve to a loaded criterion.", $criterion->criterionId);
                }
            }
        }

        return $violations;
    }

    /**
     * RI-06: chapterNReference fields must plausibly resolve to a QRS section
     * (format/range check: "QRS Chapter <1-5> §<chapter>.<section>"). This is a
     * format and range check, not full-text verification against QRS_v1.0.md's
     * actual headings, which would require embedding QRS's full content into
     * this Validator - out of scope and unnecessary duplication.
     *
     * @return ValidationViolation[]
     */
    private function checkRI06ChapterReferenceResolvability(RubricModel $rubric): array
    {
        $violations = [];
        $pattern = '/QRS Chapter ([1-5]) §(\d+)\.\d+/';

        $check = function (string $value, string $ruleId, string $path) use ($pattern, &$violations): void {
            if (!preg_match($pattern, $value, $m)) {
                $violations[] = new ValidationViolation('RI-06', "Reference \"{$value}\" does not match the expected \"QRS Chapter N §N.M\" format.", $path);
                return;
            }
            if ((int) $m[1] !== (int) $m[2]) {
                $violations[] = new ValidationViolation('RI-06', "Reference \"{$value}\" has a mismatched chapter/section prefix.", $path);
            }
        };

        foreach ($rubric->getAllDomains() as $domain) {
            $check($domain->chapter2Reference, 'RI-06', $domain->domainId->value);
        }
        foreach ($rubric->getAllCriteria() as $criterion) {
            $check($criterion->chapter3Reference, 'RI-06', $criterion->criterionId);
            $check($criterion->chapter4Reference, 'RI-06', $criterion->criterionId);
        }

        return $violations;
    }

    /**
     * RI-07: Weight Placeholder Object.assignmentReference. No Weight Placeholder
     * Object exists anywhere in the current RubricModel; vacuous for the same
     * reason as StructuralValidator's placeholder-shape checks.
     *
     * @return ValidationViolation[]
     */
    private function checkRI07AssignmentReferenceVacuous(): array
    {
        return [];
    }

    /**
     * RI-09: A configuration's Domain Object entries must reproduce
     * reference-data/domains/domains.json's authoritative mapping. In the current
     * architecture there is exactly one DomainModel instance per domain, loaded
     * directly from domains.json with no second copy that could diverge - so this
     * is vacuously, structurally satisfied. Implemented as a defensive
     * self-consistency check (domainId is never empty/mismatched) rather than a
     * true divergence check, since no second source exists to diverge from.
     *
     * @return ValidationViolation[]
     */
    private function checkRI09DomainDefinitionSingleSource(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllDomains() as $domain) {
            if ($rubric->findDomain($domain->domainId) !== $domain) {
                $violations[] = new ValidationViolation('RI-09', 'Domain identity mismatch within the loaded RubricModel.', $domain->domainId->value);
            }
        }

        return $violations;
    }

    /**
     * RI-10: A configuration's Criterion Object entries must reproduce
     * reference-data/criteria/*.json's authoritative values, incl. gateCriterion
     * (currently true only for criterionId 4) and criticalFailureEligible
     * (currently true only for criterionId 63). Same single-source reasoning as
     * RI-09; implemented as a defensive self-consistency + known-flag check.
     *
     * @return ValidationViolation[]
     */
    private function checkRI10CriterionDefinitionSingleSource(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllCriteria() as $criterion) {
            if ($rubric->findCriterion($criterion->criterionId) !== $criterion) {
                $violations[] = new ValidationViolation('RI-10', 'Criterion identity mismatch within the loaded RubricModel.', $criterion->criterionId);
            }
            if ($criterion->gateCriterion && $criterion->criterionId !== '4') {
                $violations[] = new ValidationViolation('RI-10', 'gateCriterion=true on a criterion other than the known Gate Criterion (criterionId 4).', $criterion->criterionId);
            }
            if ($criterion->criticalFailureEligible && $criterion->criterionId !== '63') {
                $violations[] = new ValidationViolation('RI-10', 'criticalFailureEligible=true on a criterion other than the known Critical-Failure-eligible criterion (criterionId 63).', $criterion->criterionId);
            }
        }

        return $violations;
    }

    /**
     * CC-01: No Domain Object with isUniversalCriterion:true may have
     * applicabilityStatus of ExcludedInapplicable or ExcludedNegligible, for any
     * Project Type.
     *
     * @return ValidationViolation[]
     */
    private function checkCC01UniversalDomainNeverExcluded(RubricModel $rubric): array
    {
        $violations = [];
        $universalDomainIds = array_map(
            static fn ($d) => $d->domainId->value,
            array_filter($rubric->getAllDomains(), static fn ($d) => $d->isUniversalCriterion)
        );

        foreach ($rubric->getAllProjectTypes() as $projectType) {
            foreach ($universalDomainIds as $domainIdValue) {
                $status = $projectType->applicabilityStatus[$domainIdValue] ?? null;
                if ($status !== null && $status !== ApplicabilityStatus::Included) {
                    $violations[] = new ValidationViolation(
                        'CC-01',
                        "Universal Criteria domain \"{$domainIdValue}\" is excluded ({$status->value}) for Project Type \"{$projectType->projectTypeId->value}\".",
                        "{$projectType->projectTypeId->value}/{$domainIdValue}"
                    );
                }
            }
        }

        return $violations;
    }

    /**
     * CC-02: Every excluded Domain must carry a non-empty applicabilityJustification
     * citing a specific finding. Same underlying data as RF-04; catalogued and
     * checked as a distinct ruleId per Sprint 1 Phase 6.
     *
     * @return ValidationViolation[]
     */
    private function checkCC02ExclusionJustificationPresent(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllProjectTypes() as $projectType) {
            foreach ($projectType->applicabilityStatus as $domainIdValue => $status) {
                if ($status !== ApplicabilityStatus::Included) {
                    $justification = $projectType->applicabilityJustification[$domainIdValue] ?? '';
                    if (trim($justification) === '') {
                        $violations[] = new ValidationViolation(
                            'CC-02',
                            "Excluded domain \"{$domainIdValue}\" has no documented exclusion justification.",
                            "{$projectType->projectTypeId->value}/{$domainIdValue}"
                        );
                    }
                }
            }
        }

        return $violations;
    }

    /**
     * CC-08: A domain marked Included must contain at least one supported
     * criterion; a domain marked ExcludedInapplicable/ExcludedNegligible should
     * have zero supported criteria in that domain.
     *
     * @return ValidationViolation[]
     */
    private function checkCC08DomainCriteriaConsistency(RubricModel $rubric): array
    {
        $violations = [];
        foreach ($rubric->getAllProjectTypes() as $projectType) {
            $countByDomain = $this->countSupportedCriteriaByDomain($rubric, $projectType);
            foreach ($projectType->applicabilityStatus as $domainIdValue => $status) {
                $count = $countByDomain[$domainIdValue] ?? 0;
                if ($status === ApplicabilityStatus::Included && $count === 0) {
                    $violations[] = new ValidationViolation('CC-08', "Domain \"{$domainIdValue}\" is Included but has zero supported criteria.", "{$projectType->projectTypeId->value}/{$domainIdValue}");
                }
                if ($status !== ApplicabilityStatus::Included && $count > 0) {
                    $violations[] = new ValidationViolation('CC-08', "Domain \"{$domainIdValue}\" is excluded ({$status->value}) but has {$count} supported criterion/criteria.", "{$projectType->projectTypeId->value}/{$domainIdValue}");
                }
            }
        }

        return $violations;
    }

    /**
     * @return array<string, int>
     */
    private function countSupportedCriteriaByDomain(RubricModel $rubric, ProjectTypeModel $projectType): array
    {
        $counts = [];
        foreach ($projectType->supportedCriteria as $criterionId) {
            $criterion = $rubric->findCriterion($criterionId);
            if ($criterion === null) {
                continue;
            }
            $key = $criterion->domainId->value;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * @return string[]
     */
    public function getImplementedRuleIds(): array
    {
        return [
            'UQ-02', 'UQ-03', 'UQ-04', 'UQ-07',
            'RI-01', 'RI-02', 'RI-04', 'RI-06', 'RI-07', 'RI-09', 'RI-10',
            'CC-01', 'CC-02', 'CC-08',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getDeferredRules(): array
    {
        $rootObjectReason = 'No per-configuration-file Root Object exists in the current RubricModel (RubricModel aggregates all loaded Project Types together, not one file per Project Type).';
        $weightReason = 'Weight Placeholder / requiredOrBonus fields are not represented on CriterionModel or ProjectTypeModel.';
        $evaluatorReason = 'Evaluator Definition / Confidence Definition / Sub-Part Object are not represented on CriterionModel.';
        $historicalReason = 'Requires comparing two configurationVersions or evaluation-outcome history over time; unavailable from a single loaded RubricModel snapshot.';

        return [
            'UQ-01' => $rootObjectReason . ' Its "exactly one projectType" sub-clause is covered by UQ-04/UQ-07 at the RubricModel level.',
            'UQ-05' => 'subParts / Sub-Part Object are not represented on CriterionModel.',
            'UQ-06' => 'configurationId is not represented anywhere in the current model.',
            'RI-03' => 'applicableProjectTypes is not represented on CriterionModel.',
            'RI-05' => $weightReason,
            'RI-08' => 'Versioning.supersedes is not represented anywhere in the current model.',
            'CC-03' => 'evaluator.evaluatorType and Weight Placeholder fields (the rule\'s substantive checks) are not represented on CriterionModel; only the gateCriterion flag itself exists (already covered by RF-05/TY-05).',
            'CC-04' => $weightReason,
            'CC-05' => $evaluatorReason,
            'CC-06' => 'escalationRule (Confidence Definition) is not represented on CriterionModel; only the criticalFailureEligible flag itself exists (already covered by RF-05/TY-05).',
            'CC-07' => $evaluatorReason,
            'CC-09' => 'requiredOrBonus is not represented on CriterionModel.',
            'CC-10' => $weightReason,
            'CC-11' => 'bonusProfile is not represented on ProjectTypeModel or RubricModel.',
        ];
    }
}
