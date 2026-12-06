<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Loader\Parsing;

use Qoyn\RubricEngine\Runtime\Enum\DomainId;
use Qoyn\RubricEngine\Runtime\Enum\SourceClassification;
use Qoyn\RubricEngine\Runtime\Exception\RubricLoadException;
use Qoyn\RubricEngine\Runtime\Model\DomainModel;

/**
 * Step 4 of the Loader pipeline (Sprint 2 Phase 2, per
 * design/Sprint2_Phase1_Core_Engine_Architecture.md §1): parses
 * reference-data/domains/domains.json into DomainModel instances (Sprint 1
 * Phase 7).
 *
 * Performs only faithful parsing and enum resolution - never infers a
 * missing field, never applies a default, and never evaluates whether a
 * domain's content is "correct" (that is a Validator Engine concern,
 * explicitly out of scope here). Fails fast (RubricLoadException) on any
 * unresolvable enum value, missing required field, or duplicate domainId
 * within the parsed file, since these represent structural impossibility
 * to construct a valid, non-corrupt DomainModel[] - not a business-rule
 * judgment about the domain's content.
 */
final class DomainDataParser
{
    /**
     * @return DomainModel[]
     * @throws RubricLoadException
     */
    public function parse(string $domainsFilePath): array
    {
        $decoded = $this->readJson($domainsFilePath);

        $entries = $decoded['domains'] ?? null;
        if (!is_array($entries)) {
            throw new RubricLoadException(
                "Malformed domains file at \"{$domainsFilePath}\": missing a \"domains\" array."
            );
        }

        $domains = [];
        $seenDomainIds = [];

        foreach ($entries as $index => $entry) {
            if (!is_array($entry)) {
                throw new RubricLoadException(
                    "Malformed domain entry at index {$index} in \"{$domainsFilePath}\": expected an object."
                );
            }

            $domainIdValue = $this->requireString($entry, 'domainId', $index, $domainsFilePath);
            $domainId = DomainId::tryFrom($domainIdValue);
            if ($domainId === null) {
                throw new RubricLoadException(
                    "Unresolvable domainId \"{$domainIdValue}\" at index {$index} in \"{$domainsFilePath}\": "
                    . 'not a member of the DomainId enum.'
                );
            }

            if (isset($seenDomainIds[$domainId->value])) {
                throw new RubricLoadException(
                    "Duplicate domainId \"{$domainId->value}\" found in \"{$domainsFilePath}\" "
                    . "(first seen at index {$seenDomainIds[$domainId->value]}, again at index {$index})."
                );
            }
            $seenDomainIds[$domainId->value] = $index;

            $displayName = $this->requireString($entry, 'displayName', $index, $domainsFilePath);
            $chapter2Reference = $this->requireString($entry, 'chapter2Reference', $index, $domainsFilePath);

            $groundingSourcesRaw = $entry['groundingSources'] ?? null;
            if (!is_array($groundingSourcesRaw)) {
                throw new RubricLoadException(
                    "Missing or invalid \"groundingSources\" at index {$index} in \"{$domainsFilePath}\"."
                );
            }
            $groundingSources = [];
            foreach ($groundingSourcesRaw as $sourceValue) {
                if (!is_string($sourceValue)) {
                    throw new RubricLoadException(
                        "Non-string groundingSources entry at index {$index} in \"{$domainsFilePath}\"."
                    );
                }
                $source = SourceClassification::tryFrom($sourceValue);
                if ($source === null) {
                    throw new RubricLoadException(
                        "Unresolvable groundingSources value \"{$sourceValue}\" at index {$index} in \"{$domainsFilePath}\": "
                        . 'not a member of the SourceClassification enum.'
                    );
                }
                $groundingSources[] = $source;
            }

            if (!array_key_exists('isUniversalCriterion', $entry) || !is_bool($entry['isUniversalCriterion'])) {
                throw new RubricLoadException(
                    "Missing or non-boolean \"isUniversalCriterion\" at index {$index} in \"{$domainsFilePath}\"."
                );
            }

            $domains[] = new DomainModel(
                domainId: $domainId,
                displayName: $displayName,
                chapter2Reference: $chapter2Reference,
                groundingSources: $groundingSources,
                isUniversalCriterion: $entry['isUniversalCriterion'],
            );
        }

        return $domains;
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
            throw new RubricLoadException("Cannot read domains file: not found at \"{$path}\".");
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RubricLoadException("Cannot read domains file contents at \"{$path}\".");
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new RubricLoadException("Cannot parse domains file at \"{$path}\": {$e->getMessage()}", 0, $e);
        }

        if (!is_array($decoded)) {
            throw new RubricLoadException("Malformed domains file at \"{$path}\": expected a JSON object at the top level.");
        }

        return $decoded;
    }
}
