<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Loader\Parsing;

use Qoyn\RubricEngine\Runtime\Enum\CriterionStatus;
use Qoyn\RubricEngine\Runtime\Enum\DomainId;
use Qoyn\RubricEngine\Runtime\Enum\SourceClassification;
use Qoyn\RubricEngine\Runtime\Exception\RubricLoadException;
use Qoyn\RubricEngine\Runtime\Model\CriterionModel;

/**
 * Step 5 of the Loader pipeline (Sprint 2 Phase 2, per
 * design/Sprint2_Phase1_Core_Engine_Architecture.md §1): parses one
 * reference-data/criteria/*.json file into CriterionModel instances
 * (Sprint 1 Phase 7). The Loader calls this once per discovered criteria
 * file and is responsible for merging the results and checking for
 * duplicate criterionId values *across* files.
 *
 * Performs only faithful parsing and enum resolution - never infers a
 * missing field, never applies a default, and never evaluates whether a
 * criterion's content is "correct". Fails fast (RubricLoadException) on
 * any unresolvable enum value, missing required field, or duplicate
 * criterionId *within* the same file.
 */
final class CriterionDataParser
{
    /**
     * @return CriterionModel[]
     * @throws RubricLoadException
     */
    public function parse(string $criteriaFilePath): array
    {
        $decoded = $this->readJson($criteriaFilePath);

        $domainIdValue = $decoded['_meta']['domainId'] ?? null;
        if (!is_string($domainIdValue) || $domainIdValue === '') {
            throw new RubricLoadException(
                "Malformed criteria file at \"{$criteriaFilePath}\": missing \"_meta.domainId\"."
            );
        }
        $domainId = DomainId::tryFrom($domainIdValue);
        if ($domainId === null) {
            throw new RubricLoadException(
                "Unresolvable _meta.domainId \"{$domainIdValue}\" in \"{$criteriaFilePath}\": not a member of the DomainId enum."
            );
        }

        $entries = $decoded['criteria'] ?? null;
        if (!is_array($entries)) {
            throw new RubricLoadException(
                "Malformed criteria file at \"{$criteriaFilePath}\": missing a \"criteria\" array."
            );
        }

        $criteria = [];
        $seenCriterionIds = [];

        foreach ($entries as $index => $entry) {
            if (!is_array($entry)) {
                throw new RubricLoadException(
                    "Malformed criterion entry at index {$index} in \"{$criteriaFilePath}\": expected an object."
                );
            }

            $criterionId = $this->requireString($entry, 'criterionId', $index, $criteriaFilePath);

            if (isset($seenCriterionIds[$criterionId])) {
                throw new RubricLoadException(
                    "Duplicate criterionId \"{$criterionId}\" found in \"{$criteriaFilePath}\" "
                    . "(first seen at index {$seenCriterionIds[$criterionId]}, again at index {$index})."
                );
            }
            $seenCriterionIds[$criterionId] = $index;

            $displayName = $this->requireString($entry, 'displayName', $index, $criteriaFilePath);
            $description = $this->requireString($entry, 'description', $index, $criteriaFilePath);
            $chapter3Reference = $this->requireString($entry, 'chapter3Reference', $index, $criteriaFilePath);
            $chapter4Reference = $this->requireString($entry, 'chapter4Reference', $index, $criteriaFilePath);

            $sourceClassificationRaw = $entry['sourceClassification'] ?? null;
            if (!is_array($sourceClassificationRaw)) {
                throw new RubricLoadException(
                    "Missing or invalid \"sourceClassification\" at index {$index} in \"{$criteriaFilePath}\"."
                );
            }
            $sourceClassification = [];
            foreach ($sourceClassificationRaw as $sourceValue) {
                if (!is_string($sourceValue)) {
                    throw new RubricLoadException(
                        "Non-string sourceClassification entry at index {$index} in \"{$criteriaFilePath}\"."
                    );
                }
                $source = SourceClassification::tryFrom($sourceValue);
                if ($source === null) {
                    throw new RubricLoadException(
                        "Unresolvable sourceClassification value \"{$sourceValue}\" at index {$index} in \"{$criteriaFilePath}\": "
                        . 'not a member of the SourceClassification enum.'
                    );
                }
                $sourceClassification[] = $source;
            }

            $statusValue = $this->requireString($entry, 'status', $index, $criteriaFilePath);
            $status = CriterionStatus::tryFrom($statusValue);
            if ($status === null) {
                throw new RubricLoadException(
                    "Unresolvable status \"{$statusValue}\" at index {$index} in \"{$criteriaFilePath}\": "
                    . 'not a member of the CriterionStatus enum.'
                );
            }

            $gateCriterion = $entry['gateCriterion'] ?? null;
            if (!is_bool($gateCriterion)) {
                throw new RubricLoadException(
                    "Missing or non-boolean \"gateCriterion\" at index {$index} in \"{$criteriaFilePath}\"."
                );
            }

            $criticalFailureEligible = $entry['criticalFailureEligible'] ?? null;
            if (!is_bool($criticalFailureEligible)) {
                throw new RubricLoadException(
                    "Missing or non-boolean \"criticalFailureEligible\" at index {$index} in \"{$criteriaFilePath}\"."
                );
            }

            $provisionalReference = $entry['provisionalReference'] ?? null;
            if ($provisionalReference !== null && !is_string($provisionalReference)) {
                throw new RubricLoadException(
                    "Non-string \"provisionalReference\" at index {$index} in \"{$criteriaFilePath}\"."
                );
            }

            $crossReferences = null;
            if (array_key_exists('crossReferences', $entry) && $entry['crossReferences'] !== null) {
                if (!is_array($entry['crossReferences'])) {
                    throw new RubricLoadException(
                        "Non-array \"crossReferences\" at index {$index} in \"{$criteriaFilePath}\"."
                    );
                }
                $crossReferences = [];
                foreach ($entry['crossReferences'] as $ref) {
                    if (!is_string($ref)) {
                        throw new RubricLoadException(
                            "Non-string crossReferences entry at index {$index} in \"{$criteriaFilePath}\"."
                        );
                    }
                    $crossReferences[] = $ref;
                }
            }

            $criteria[] = new CriterionModel(
                criterionId: $criterionId,
                domainId: $domainId,
                displayName: $displayName,
                description: $description,
                chapter3Reference: $chapter3Reference,
                chapter4Reference: $chapter4Reference,
                sourceClassification: $sourceClassification,
                status: $status,
                gateCriterion: $gateCriterion,
                criticalFailureEligible: $criticalFailureEligible,
                provisionalReference: $provisionalReference,
                crossReferences: $crossReferences,
            );
        }

        return $criteria;
    }

    /**
     * @param array<string, mixed> $entry
     * @throws RubricLoadException
     */
    private function requireString(array $entry, string $field, int $index, string $path): string
    {
        $value = $entry[$field] ?? null;
        if (!is_string($value) || $value === '') {
            throw new RubricLoadException(
                "Missing or invalid \"{$field}\" at index {$index} in \"{$path}\"."
            );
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
            throw new RubricLoadException("Cannot read criteria file: not found at \"{$path}\".");
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RubricLoadException("Cannot read criteria file contents at \"{$path}\".");
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new RubricLoadException("Cannot parse criteria file at \"{$path}\": {$e->getMessage()}", 0, $e);
        }

        if (!is_array($decoded)) {
            throw new RubricLoadException("Malformed criteria file at \"{$path}\": expected a JSON object at the top level.");
        }

        return $decoded;
    }
}
