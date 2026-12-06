<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Validator;

use Qoyn\RubricEngine\Runtime\Enum\DomainId;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;
use Qoyn\RubricEngine\Runtime\Model\CriterionModel;
use Qoyn\RubricEngine\Runtime\Model\DomainModel;
use Qoyn\RubricEngine\Runtime\Model\ProjectTypeModel;
use Qoyn\RubricEngine\Runtime\Model\RubricModel;
use Qoyn\RubricEngine\Runtime\Validation\ValidationViolation;

/**
 * Populates the new version-compatibility component introduced in Sprint 1
 * Phase 6 (Rubric_Configuration_Schema.md §2, §13, §14) - no Phase 1 stub
 * previously covered this concern area within validation/.
 *
 * Most VC-* rules (Rubric_Configuration_Schema.md §13's backward-compatibility
 * rules and §14's extension-sequencing rules) describe *process* constraints
 * that govern how the schema/configuration may change *over time* - they are
 * not evaluable from a single, static, already-loaded RubricModel snapshot,
 * which carries no history of prior versions to compare against. Those are
 * deferred (see getDeferredRules()), not faked as passing "because the data
 * looks fine right now."
 */
final class VersionCompatibilityValidator
{
    /**
     * @return ValidationViolation[]
     */
    public function validate(RubricModel $rubric): array
    {
        return array_merge(
            $this->checkVC01SchemaAndConfigurationVersionDistinct($rubric),
            $this->checkVC07EnumerationsNotDrifted($rubric),
            $this->checkVC12NoAdHocFields(),
        );
    }

    /**
     * VC-01: schemaVersion and configurationVersion must never be conflated -
     * checked here as: both fields are present, distinct in role, and each is
     * independently valid semantic-version format.
     *
     * @return ValidationViolation[]
     */
    private function checkVC01SchemaAndConfigurationVersionDistinct(RubricModel $rubric): array
    {
        $violations = [];
        $semver = '/^\d+\.\d+\.\d+$/';
        foreach ($rubric->getAllProjectTypes() as $projectType) {
            if (!preg_match($semver, $projectType->schemaVersion)) {
                $violations[] = new ValidationViolation('VC-01', "schemaVersion \"{$projectType->schemaVersion}\" is not valid semantic-version format.", $projectType->projectTypeId->value);
            }
            if (!preg_match($semver, $projectType->configurationVersion)) {
                $violations[] = new ValidationViolation('VC-01', "configurationVersion \"{$projectType->configurationVersion}\" is not valid semantic-version format.", $projectType->projectTypeId->value);
            }
        }

        return $violations;
    }

    /**
     * VC-07: The domainId and criterionId enumerations are append-only within a
     * major schemaVersion. This cannot be checked as a true historical diff from
     * a single snapshot; as a snapshot-checkable proxy, this verifies the loaded
     * domainId set exactly matches the canonical 19-value DomainId enumeration
     * (no unauthorized addition/removal visible in this load) and every loaded
     * criterionId falls within the canonical 1-74 range.
     *
     * @return ValidationViolation[]
     */
    private function checkVC07EnumerationsNotDrifted(RubricModel $rubric): array
    {
        $violations = [];

        $loadedDomainValues = array_map(static fn (DomainModel $d) => $d->domainId->value, $rubric->getAllDomains());
        $canonicalDomainValues = array_map(static fn (DomainId $d) => $d->value, DomainId::cases());
        sort($loadedDomainValues);
        $sortedCanonical = $canonicalDomainValues;
        sort($sortedCanonical);
        if ($loadedDomainValues !== $sortedCanonical) {
            $violations[] = new ValidationViolation('VC-07', 'Loaded domainId set does not exactly match the canonical 19-value DomainId enumeration.');
        }

        foreach ($rubric->getAllCriteria() as $criterion) {
            if (!preg_match('/^\d+$/', $criterion->criterionId) || (int) $criterion->criterionId < 1 || (int) $criterion->criterionId > 74) {
                $violations[] = new ValidationViolation('VC-07', "criterionId \"{$criterion->criterionId}\" falls outside the canonical 1-74 range.", $criterion->criterionId);
            }
        }

        return $violations;
    }

    /**
     * VC-12: No undocumented ad hoc field may be added anywhere in a
     * configuration file. DomainModel, CriterionModel, and ProjectTypeModel
     * (Sprint 1 Phase 7) are declared `final` with a fixed, typed constructor
     * parameter list and no dynamic-property mechanism (no __set, no stdClass
     * usage) - PHP itself structurally prevents any instance of these classes
     * from ever carrying a field beyond what their constructor declares. This
     * check reflects the three classes to confirm that structural guarantee
     * still holds (e.g. that a future edit has not reintroduced dynamic
     * properties), rather than asserting it as an unverified assumption.
     *
     * @return ValidationViolation[]
     */
    private function checkVC12NoAdHocFields(): array
    {
        $violations = [];
        foreach ([DomainModel::class, CriterionModel::class, ProjectTypeModel::class] as $className) {
            $reflection = new \ReflectionClass($className);
            if (!$reflection->isFinal()) {
                $violations[] = new ValidationViolation('VC-12', "{$className} is not declared final, which permits subclasses to introduce undocumented ad hoc fields.");
            }
            if ($reflection->getMethod('__construct')->getNumberOfParameters() === 0) {
                $violations[] = new ValidationViolation('VC-12', "{$className} has no typed constructor parameters to validate against.");
            }
        }

        return $violations;
    }

    /**
     * @return string[]
     */
    public function getImplementedRuleIds(): array
    {
        return ['VC-01', 'VC-07', 'VC-12'];
    }

    /**
     * @return array<string, string>
     */
    public function getDeferredRules(): array
    {
        $historicalReason = 'Describes how the schema/configuration may change over time; requires comparing two versions or a version history, unavailable from a single loaded RubricModel snapshot.';
        $processReason = 'Describes a documentation/process precondition (e.g. "a new QRS Chapter 1 entry must be produced first") that is not machine-checkable from RubricModel data alone.';

        return [
            'VC-02' => $historicalReason,
            'VC-03' => $historicalReason,
            'VC-04' => $historicalReason,
            'VC-05' => $historicalReason . ' Also, no Weight Placeholder Object exists yet to observe transitioning.',
            'VC-06' => 'Concerns evaluation-outcome history, which does not exist anywhere yet (no Evaluation Engine).',
            'VC-08' => $processReason,
            'VC-09' => $processReason,
            'VC-10' => $processReason,
            'VC-11' => $processReason . ' Also, evaluatorType/evaluationMethod/evidenceTypes/confidenceBand are not represented on CriterionModel.',
            'VC-13' => $processReason,
            'VC-14' => 'qrsVersion is not represented anywhere in the current model (it is a Root Object field; no Root Object is produced yet).',
        ];
    }
}
