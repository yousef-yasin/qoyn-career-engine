<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Evidence;

/**
 * One file discovered under a Submission's root during Evidence Discovery
 * (Sprint 3 Phase 2, responsibility 2). Pure, immutable description of
 * "what was found" - carries no judgment about whether it constitutes
 * usable evidence; that determination belongs to Classification (see
 * Classification/EvidenceClassifierInterface).
 */
final class SubmissionArtifact
{
    public function __construct(
        public readonly string $relativePath,
        public readonly string $absolutePath,
        public readonly int $sizeBytes,
        public readonly string $extension,
    ) {
    }
}
