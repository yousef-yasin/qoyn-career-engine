<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Loader\Taxonomy;

use Qoyn\RubricEngine\Runtime\Enum\DomainId;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;
use Qoyn\RubricEngine\Runtime\Exception\RubricLoadException;

/**
 * Step 3 of the Loader pipeline (Sprint 2 Phase 2, per
 * design/Sprint2_Phase1_Core_Engine_Architecture.md §1): loads all six
 * taxonomy/*.json files and holds their content in memory for the
 * remainder of one load.
 *
 * Sprint 1 Phase 7 already compiled two of these six taxonomies
 * (domain-ids.json, project-type-ids.json) into the native PHP enums
 * DomainId and ProjectTypeId. This class does not re-derive those enums or
 * replace them: it independently loads the same source JSON and asserts
 * the two stay in agreement (assertConsistentWithEnums()), so that any
 * future drift between the JSON source-of-truth and the compiled enum is
 * caught at load time rather than silently ignored. The remaining four
 * taxonomies (evaluator-types.json, evaluation-methods.json,
 * evidence-types.json, confidence-bands.json) are loaded for completeness -
 * no reference-data populated through Sprint 1 Phase 5 yet uses them, so
 * there is no corresponding enum to cross-check them against.
 *
 * Performs no validation of reference-data content and no inference of
 * missing taxonomy entries - only faithful loading of what the six files
 * declare.
 */
final class TaxonomyRegistry
{
    /** @var string[] */
    private array $projectTypeIdValues = [];

    /** @var string[] */
    private array $domainIdValues = [];

    private int $evaluatorTypeCount = 0;
    private int $evaluationMethodCount = 0;
    private int $evidenceTypeCount = 0;
    private int $confidenceBandCount = 0;
    private int $loadedFileCount = 0;

    /**
     * @param string[] $absoluteTaxonomyFilePaths
     * @throws RubricLoadException
     */
    public function loadFrom(array $absoluteTaxonomyFilePaths): void
    {
        $this->projectTypeIdValues = [];
        $this->domainIdValues = [];
        $this->evaluatorTypeCount = 0;
        $this->evaluationMethodCount = 0;
        $this->evidenceTypeCount = 0;
        $this->confidenceBandCount = 0;
        $this->loadedFileCount = 0;

        foreach ($absoluteTaxonomyFilePaths as $path) {
            $decoded = $this->readJson($path);
            $this->loadedFileCount++;

            if (isset($decoded['projectTypes']) && is_array($decoded['projectTypes'])) {
                foreach ($decoded['projectTypes'] as $entry) {
                    $this->projectTypeIdValues[] = $this->requireStringField($entry, 'projectTypeId', $path);
                }
                continue;
            }

            if (isset($decoded['domains']) && is_array($decoded['domains'])) {
                foreach ($decoded['domains'] as $entry) {
                    $this->domainIdValues[] = $this->requireStringField($entry, 'domainId', $path);
                }
                continue;
            }

            if (isset($decoded['evaluatorTypes']) && is_array($decoded['evaluatorTypes'])) {
                $this->evaluatorTypeCount = count($decoded['evaluatorTypes']);
                continue;
            }

            if (isset($decoded['evaluationMethods']) && is_array($decoded['evaluationMethods'])) {
                $this->evaluationMethodCount = count($decoded['evaluationMethods']);
                continue;
            }

            if (isset($decoded['evidenceTypes']) && is_array($decoded['evidenceTypes'])) {
                $this->evidenceTypeCount = count($decoded['evidenceTypes']);
                continue;
            }

            if (isset($decoded['confidenceBands']) && is_array($decoded['confidenceBands'])) {
                $this->confidenceBandCount = count($decoded['confidenceBands']);
                continue;
            }

            throw new RubricLoadException(
                "Taxonomy file at \"{$path}\" does not match any recognized taxonomy shape "
                . "(expected one of: projectTypes, domains, evaluatorTypes, evaluationMethods, evidenceTypes, confidenceBands)."
            );
        }
    }

    /**
     * Asserts that the projectTypeId and domainId values declared in the
     * loaded taxonomy JSON exactly match the compiled ProjectTypeId and
     * DomainId PHP enums (Sprint 1 Phase 7) - as sets, order-independent.
     *
     * @throws RubricLoadException if the JSON source and the compiled enum have drifted apart
     */
    public function assertConsistentWithEnums(): void
    {
        $enumProjectTypeValues = array_map(static fn (ProjectTypeId $c): string => $c->value, ProjectTypeId::cases());
        $this->assertSameSet($enumProjectTypeValues, $this->projectTypeIdValues, 'ProjectTypeId');

        $enumDomainValues = array_map(static fn (DomainId $c): string => $c->value, DomainId::cases());
        $this->assertSameSet($enumDomainValues, $this->domainIdValues, 'DomainId');
    }

    /**
     * @param string[] $expected
     * @param string[] $actual
     * @throws RubricLoadException
     */
    private function assertSameSet(array $expected, array $actual, string $label): void
    {
        $expectedSorted = $expected;
        $actualSorted = $actual;
        sort($expectedSorted);
        sort($actualSorted);

        if ($expectedSorted !== $actualSorted) {
            $missingFromTaxonomy = array_values(array_diff($expected, $actual));
            $missingFromEnum = array_values(array_diff($actual, $expected));
            throw new RubricLoadException(
                "Taxonomy/enum drift detected for {$label}: "
                . 'declared in taxonomy JSON but not in the compiled enum: [' . implode(', ', $missingFromEnum) . ']; '
                . 'declared in the compiled enum but not in taxonomy JSON: [' . implode(', ', $missingFromTaxonomy) . '].'
            );
        }
    }

    public function getLoadedFileCount(): int
    {
        return $this->loadedFileCount;
    }

    public function getProjectTypeIdCount(): int
    {
        return count($this->projectTypeIdValues);
    }

    public function getDomainIdCount(): int
    {
        return count($this->domainIdValues);
    }

    public function getEvaluatorTypeCount(): int
    {
        return $this->evaluatorTypeCount;
    }

    public function getEvaluationMethodCount(): int
    {
        return $this->evaluationMethodCount;
    }

    public function getEvidenceTypeCount(): int
    {
        return $this->evidenceTypeCount;
    }

    public function getConfidenceBandCount(): int
    {
        return $this->confidenceBandCount;
    }

    /**
     * @return array<string, mixed>
     * @throws RubricLoadException
     */
    private function readJson(string $path): array
    {
        if (!is_file($path)) {
            throw new RubricLoadException("Cannot read taxonomy file: not found at \"{$path}\".");
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RubricLoadException("Cannot read taxonomy file contents at \"{$path}\".");
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new RubricLoadException("Cannot parse taxonomy file at \"{$path}\": {$e->getMessage()}", 0, $e);
        }

        if (!is_array($decoded)) {
            throw new RubricLoadException("Malformed taxonomy file at \"{$path}\": expected a JSON object at the top level.");
        }

        return $decoded;
    }

    /**
     * @param mixed $entry
     * @throws RubricLoadException
     */
    private function requireStringField(mixed $entry, string $field, string $path): string
    {
        $value = is_array($entry) ? ($entry[$field] ?? null) : null;
        if (!is_string($value) || $value === '') {
            throw new RubricLoadException("Taxonomy file at \"{$path}\" has an entry missing a valid \"{$field}\".");
        }

        return $value;
    }
}
