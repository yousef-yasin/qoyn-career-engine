<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Loader\Discovery;

use Qoyn\RubricEngine\Runtime\Exception\RubricLoadException;

/**
 * Step 2 of the Loader pipeline (Sprint 2 Phase 2, per
 * design/Sprint2_Phase1_Core_Engine_Architecture.md §1): discovers which
 * reference-data files are load-eligible by reading Sprint 1 Phase 8's own
 * registries - assembly/registry/reference-data-registration.json and
 * assembly/registry/component-registry.json - rather than hardcoding any
 * file list into Loader source.
 *
 * This is precisely what makes the 9 stale, unpopulated Phase-1 project-type
 * placeholder files (e.g. web-applications.json) invisible to the Loader:
 * reference-data-registration.json's "projectTypes.active.files" list names
 * only the 9 real Phase-5 profiles (e.g. web-application.json), and this
 * class reads nothing else.
 *
 * Pure I/O + parsing. Performs no validation of the discovered files'
 * *content* - only of the registry's own shape.
 */
final class ReferenceDataDiscovery
{
    /**
     * @throws RubricLoadException
     */
    public function discoverDomainsFile(string $referenceDataRegistrationPath): string
    {
        $registration = $this->readJson($referenceDataRegistrationPath, 'reference-data registration');

        $file = $registration['domains']['file'] ?? null;
        if (!is_string($file) || $file === '') {
            throw new RubricLoadException(
                "reference-data registration at \"{$referenceDataRegistrationPath}\" does not declare domains.file."
            );
        }

        return $file;
    }

    /**
     * @return string[]
     * @throws RubricLoadException
     */
    public function discoverCriteriaFiles(string $referenceDataRegistrationPath): array
    {
        $registration = $this->readJson($referenceDataRegistrationPath, 'reference-data registration');

        $entries = $registration['criteria']['files'] ?? null;
        if (!is_array($entries)) {
            throw new RubricLoadException(
                "reference-data registration at \"{$referenceDataRegistrationPath}\" does not declare criteria.files."
            );
        }

        return $this->extractFileList($entries, 'criteria.files', $referenceDataRegistrationPath);
    }

    /**
     * @return string[]
     * @throws RubricLoadException
     */
    public function discoverActiveProjectTypeFiles(string $referenceDataRegistrationPath): array
    {
        $registration = $this->readJson($referenceDataRegistrationPath, 'reference-data registration');

        $entries = $registration['projectTypes']['active']['files'] ?? null;
        if (!is_array($entries)) {
            throw new RubricLoadException(
                "reference-data registration at \"{$referenceDataRegistrationPath}\" does not declare projectTypes.active.files."
            );
        }

        return $this->extractFileList($entries, 'projectTypes.active.files', $referenceDataRegistrationPath);
    }

    /**
     * @return string[]
     * @throws RubricLoadException
     */
    public function discoverTaxonomyFiles(string $componentRegistryPath): array
    {
        $registry = $this->readJson($componentRegistryPath, 'component registry');

        $entries = $registry['taxonomy']['components'] ?? null;
        if (!is_array($entries)) {
            throw new RubricLoadException(
                "component registry at \"{$componentRegistryPath}\" does not declare taxonomy.components."
            );
        }

        return $this->extractFileList($entries, 'taxonomy.components', $componentRegistryPath);
    }

    /**
     * @param array<int, mixed> $entries
     * @return string[]
     * @throws RubricLoadException
     */
    private function extractFileList(array $entries, string $fieldPath, string $sourceFile): array
    {
        $files = [];
        foreach ($entries as $index => $entry) {
            $file = is_array($entry) ? ($entry['file'] ?? null) : null;
            if (!is_string($file) || $file === '') {
                throw new RubricLoadException(
                    "{$fieldPath}[{$index}] in \"{$sourceFile}\" does not declare a valid \"file\" value."
                );
            }
            $files[] = $file;
        }

        return $files;
    }

    /**
     * @return array<string, mixed>
     * @throws RubricLoadException
     */
    private function readJson(string $path, string $label): array
    {
        if (!is_file($path)) {
            throw new RubricLoadException("Cannot read {$label}: file not found at \"{$path}\".");
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RubricLoadException("Cannot read {$label}: failed to read file contents at \"{$path}\".");
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new RubricLoadException("Cannot parse {$label} at \"{$path}\": {$e->getMessage()}", 0, $e);
        }

        if (!is_array($decoded)) {
            throw new RubricLoadException("Malformed {$label} at \"{$path}\": expected a JSON object at the top level.");
        }

        return $decoded;
    }
}
