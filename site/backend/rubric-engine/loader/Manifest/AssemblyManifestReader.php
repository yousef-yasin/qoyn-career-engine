<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Loader\Manifest;

use Qoyn\RubricEngine\Runtime\Exception\RubricLoadException;

/**
 * Step 1 of the Loader pipeline (Sprint 2 Phase 2, per
 * design/Sprint2_Phase1_Core_Engine_Architecture.md §1): reads the Assembly
 * Manifest produced in Sprint 1 Phase 8 - package-manifest.json and
 * package-version-metadata.json - and returns their decoded content.
 *
 * Pure I/O + parsing. Performs no semantic version-compatibility judgment
 * (that is the future Validator Engine's VersionCompatibilityValidator
 * responsibility, explicitly out of scope for this phase) and infers
 * nothing about missing fields - it returns exactly what the manifest
 * files contain.
 */
final class AssemblyManifestReader
{
    /**
     * @return array<string, mixed>
     * @throws RubricLoadException if the file cannot be read or parsed
     */
    public function readManifest(string $packageManifestPath): array
    {
        return $this->readJsonObject($packageManifestPath, 'package manifest');
    }

    /**
     * @return array<string, mixed>
     * @throws RubricLoadException if the file cannot be read or parsed
     */
    public function readVersionMetadata(string $packageVersionMetadataPath): array
    {
        return $this->readJsonObject($packageVersionMetadataPath, 'package version metadata');
    }

    /**
     * @return array<string, mixed>
     * @throws RubricLoadException
     */
    private function readJsonObject(string $path, string $label): array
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
