<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Loader\Parsing;

use Qoyn\RubricEngine\Runtime\Enum\ApplicabilityStatus;
use Qoyn\RubricEngine\Runtime\Enum\DomainId;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;
use Qoyn\RubricEngine\Runtime\Exception\RubricLoadException;
use Qoyn\RubricEngine\Runtime\Model\ProjectTypeModel;

/**
 * Step 6 of the Loader pipeline (Sprint 2 Phase 2, per
 * design/Sprint2_Phase1_Core_Engine_Architecture.md §1): parses one
 * reference-data/project-types/*.json (active) file into a ProjectTypeModel
 * (Sprint 1 Phase 7).
 *
 * Requires the caller to supply the set of domainId and criterionId values
 * that were actually loaded in Steps 4-5, so that every domain/criterion
 * reference this profile declares can be checked for orphans (a reference
 * to an identifier that is structurally valid per the enum, but that was
 * never actually loaded) at parse time - a structural integrity check, not
 * a business-rule judgment about applicability.
 *
 * Performs only faithful parsing and enum resolution - never infers a
 * missing field and never applies a default.
 */
final class ProjectTypeDataParser
{
    /**
     * @param string[] $loadedDomainIdValues DomainId::value strings actually loaded in Step 4
     * @param string[] $loadedCriterionIds criterionId strings actually loaded in Step 5
     * @throws RubricLoadException
     */
    public function parse(string $projectTypeFilePath, array $loadedDomainIdValues, array $loadedCriterionIds): ProjectTypeModel
    {
        $entry = $this->readJson($projectTypeFilePath);

        $projectTypeIdValue = $this->requireString($entry, 'projectTypeId', $projectTypeFilePath);
        $projectTypeId = ProjectTypeId::tryFrom($projectTypeIdValue);
        if ($projectTypeId === null) {
            throw new RubricLoadException(
                "Unresolvable projectTypeId \"{$projectTypeIdValue}\" in \"{$projectTypeFilePath}\": "
                . 'not a member of the ProjectTypeId enum.'
            );
        }

        $displayName = $this->requireString($entry, 'displayName', $projectTypeFilePath);
        $schemaVersion = $this->requireString($entry, 'schemaVersion', $projectTypeFilePath);
        $configurationVersion = $this->requireString($entry, 'configurationVersion', $projectTypeFilePath);

        $supportedDomains = $this->resolveDomainIdList($entry, 'supportedDomains', $projectTypeFilePath, $loadedDomainIdValues);
        $excludedDomains = $this->resolveDomainIdList($entry, 'excludedDomains', $projectTypeFilePath, $loadedDomainIdValues);

        $applicabilityStatusRaw = $entry['applicabilityStatus'] ?? null;
        if (!is_array($applicabilityStatusRaw)) {
            throw new RubricLoadException(
                "Missing or invalid \"applicabilityStatus\" in \"{$projectTypeFilePath}\"."
            );
        }
        $applicabilityStatus = [];
        foreach ($applicabilityStatusRaw as $domainIdKey => $statusValue) {
            if (!is_string($domainIdKey) || DomainId::tryFrom($domainIdKey) === null) {
                throw new RubricLoadException(
                    "applicabilityStatus key \"{$domainIdKey}\" in \"{$projectTypeFilePath}\" is not a valid DomainId."
                );
            }
            if (!in_array($domainIdKey, $loadedDomainIdValues, true)) {
                throw new RubricLoadException(
                    "applicabilityStatus references domain \"{$domainIdKey}\" in \"{$projectTypeFilePath}\", "
                    . 'but that domain was not loaded (orphan reference).'
                );
            }
            if (!is_string($statusValue)) {
                throw new RubricLoadException(
                    "applicabilityStatus value for \"{$domainIdKey}\" in \"{$projectTypeFilePath}\" is not a string."
                );
            }
            $status = ApplicabilityStatus::tryFrom($statusValue);
            if ($status === null) {
                throw new RubricLoadException(
                    "Unresolvable applicabilityStatus value \"{$statusValue}\" for \"{$domainIdKey}\" in \"{$projectTypeFilePath}\": "
                    . 'not a member of the ApplicabilityStatus enum.'
                );
            }
            $applicabilityStatus[$domainIdKey] = $status;
        }

        $applicabilityJustificationRaw = $entry['applicabilityJustification'] ?? null;
        if (!is_array($applicabilityJustificationRaw)) {
            throw new RubricLoadException(
                "Missing or invalid \"applicabilityJustification\" in \"{$projectTypeFilePath}\"."
            );
        }
        $applicabilityJustification = [];
        foreach ($applicabilityJustificationRaw as $domainIdKey => $justification) {
            if (!is_string($domainIdKey) || !in_array($domainIdKey, $loadedDomainIdValues, true)) {
                throw new RubricLoadException(
                    "applicabilityJustification references domain \"{$domainIdKey}\" in \"{$projectTypeFilePath}\", "
                    . 'but that domain was not loaded (orphan reference).'
                );
            }
            if (!is_string($justification)) {
                throw new RubricLoadException(
                    "applicabilityJustification value for \"{$domainIdKey}\" in \"{$projectTypeFilePath}\" is not a string."
                );
            }
            $applicabilityJustification[$domainIdKey] = $justification;
        }

        $supportedCriteria = $this->resolveCriterionIdList($entry, 'supportedCriteria', $projectTypeFilePath, $loadedCriterionIds);
        $excludedCriteria = $this->resolveCriterionIdList($entry, 'excludedCriteria', $projectTypeFilePath, $loadedCriterionIds);

        return new ProjectTypeModel(
            projectTypeId: $projectTypeId,
            displayName: $displayName,
            schemaVersion: $schemaVersion,
            configurationVersion: $configurationVersion,
            supportedDomains: $supportedDomains,
            excludedDomains: $excludedDomains,
            applicabilityStatus: $applicabilityStatus,
            applicabilityJustification: $applicabilityJustification,
            supportedCriteria: $supportedCriteria,
            excludedCriteria: $excludedCriteria,
        );
    }

    /**
     * @param array<string, mixed> $entry
     * @param string[] $loadedDomainIdValues
     * @return DomainId[]
     * @throws RubricLoadException
     */
    private function resolveDomainIdList(array $entry, string $field, string $path, array $loadedDomainIdValues): array
    {
        $raw = $entry[$field] ?? null;
        if (!is_array($raw)) {
            throw new RubricLoadException("Missing or invalid \"{$field}\" in \"{$path}\".");
        }

        $resolved = [];
        foreach ($raw as $value) {
            if (!is_string($value)) {
                throw new RubricLoadException("Non-string entry in \"{$field}\" in \"{$path}\".");
            }
            $domainId = DomainId::tryFrom($value);
            if ($domainId === null) {
                throw new RubricLoadException(
                    "Unresolvable {$field} value \"{$value}\" in \"{$path}\": not a member of the DomainId enum."
                );
            }
            if (!in_array($value, $loadedDomainIdValues, true)) {
                throw new RubricLoadException(
                    "{$field} in \"{$path}\" references domain \"{$value}\", but that domain was not loaded (orphan reference)."
                );
            }
            $resolved[] = $domainId;
        }

        return $resolved;
    }

    /**
     * @param array<string, mixed> $entry
     * @param string[] $loadedCriterionIds
     * @return string[]
     * @throws RubricLoadException
     */
    private function resolveCriterionIdList(array $entry, string $field, string $path, array $loadedCriterionIds): array
    {
        $raw = $entry[$field] ?? null;
        if (!is_array($raw)) {
            throw new RubricLoadException("Missing or invalid \"{$field}\" in \"{$path}\".");
        }

        $resolved = [];
        foreach ($raw as $value) {
            if (!is_string($value)) {
                throw new RubricLoadException("Non-string entry in \"{$field}\" in \"{$path}\".");
            }
            if (!in_array($value, $loadedCriterionIds, true)) {
                throw new RubricLoadException(
                    "{$field} in \"{$path}\" references criterionId \"{$value}\", but that criterion was not loaded (orphan reference)."
                );
            }
            $resolved[] = $value;
        }

        return $resolved;
    }

    /**
     * @param array<string, mixed> $entry
     * @throws RubricLoadException
     */
    private function requireString(array $entry, string $field, string $path): string
    {
        $value = $entry[$field] ?? null;
        if (!is_string($value) || $value === '') {
            throw new RubricLoadException("Missing or invalid \"{$field}\" in \"{$path}\".");
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     * @throws RubricLoadException
     */
    private function readJson(string $path): array
    {
        if (!is_file($path)) {
            throw new RubricLoadException("Cannot read project-type file: not found at \"{$path}\".");
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RubricLoadException("Cannot read project-type file contents at \"{$path}\".");
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new RubricLoadException("Cannot parse project-type file at \"{$path}\": {$e->getMessage()}", 0, $e);
        }

        if (!is_array($decoded)) {
            throw new RubricLoadException("Malformed project-type file at \"{$path}\": expected a JSON object at the top level.");
        }

        return $decoded;
    }
}
