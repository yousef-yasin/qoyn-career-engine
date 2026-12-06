<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Evidence\Discovery;

use Qoyn\RubricEngine\Evidence\Exception\SubmissionNotReadableException;
use Qoyn\RubricEngine\Evidence\Submission;
use Qoyn\RubricEngine\Evidence\SubmissionArtifact;

/**
 * Sprint 3 Phase 2, responsibilities 1-2: accept a Submission and discover
 * its evidence by recursively enumerating files under its root path.
 *
 * Discovery only *finds and describes* files - it never inspects file
 * content, never executes anything, and never judges relevance; that is
 * Classification's job (Classification/EvidenceClassifierInterface) and,
 * downstream, Association's job (Association/EvidenceCriterionAssociator).
 * This keeps "discovery" strictly within QPES v1.0 §9 layer 2's own
 * definition of Evidence Collection as deterministic, automated extraction
 * of factual observations - not evaluation.
 *
 * Deterministic: results are always sorted by relativePath, so discovering
 * the same Submission twice produces an identical, identically-ordered
 * SubmissionArtifact[] every time, regardless of filesystem iteration
 * order (which is not guaranteed stable by PHP or the OS).
 */
final class SubmissionEvidenceDiscoverer
{
    /**
     * @return SubmissionArtifact[] sorted by relativePath
     * @throws SubmissionNotReadableException if the Submission's root path
     *         does not exist or is not a readable directory
     */
    public function discover(Submission $submission): array
    {
        $root = rtrim($submission->rootPath, "/\\");

        if (!is_dir($root) || !is_readable($root)) {
            throw new SubmissionNotReadableException(
                "Submission \"{$submission->submissionId}\" root path is not a readable directory: \"{$root}\"."
            );
        }

        $artifacts = [];
        $this->scanDirectory($root, $root, $artifacts);

        usort($artifacts, static fn (SubmissionArtifact $a, SubmissionArtifact $b): int => strcmp($a->relativePath, $b->relativePath));

        return $artifacts;
    }

    /**
     * @param SubmissionArtifact[] $artifacts
     */
    private function scanDirectory(string $root, string $currentDir, array &$artifacts): void
    {
        $entries = scandir($currentDir);
        if ($entries === false) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $fullPath = $currentDir . '/' . $entry;

            if (is_dir($fullPath)) {
                if ($entry === '.git') {
                    // Represent version-control presence as a single synthetic
                    // artifact rather than recursing into git's internal object
                    // store, which contains no discoverable evidence of its own
                    // and would otherwise flood discovery with meaningless noise.
                    $relativePath = ltrim(substr($fullPath, strlen($root)), '/\\');
                    $artifacts[] = new SubmissionArtifact(
                        relativePath: str_replace('\\', '/', $relativePath),
                        absolutePath: $fullPath,
                        sizeBytes: 0,
                        extension: '',
                    );
                    continue;
                }

                $this->scanDirectory($root, $fullPath, $artifacts);
                continue;
            }

            if (!is_file($fullPath)) {
                continue;
            }

            $relativePath = ltrim(substr($fullPath, strlen($root)), '/\\');
            $extension = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
            $size = filesize($fullPath);

            $artifacts[] = new SubmissionArtifact(
                relativePath: str_replace('\\', '/', $relativePath),
                absolutePath: $fullPath,
                sizeBytes: $size !== false ? $size : 0,
                extension: $extension,
            );
        }
    }
}
