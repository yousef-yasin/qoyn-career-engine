<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvidenceTransform\Transformer;

use Qoyn\RubricEngine\AIEvidenceTransform\Exception\AIEvidenceTransformationException;
use Qoyn\RubricEngine\Evidence\SubmissionArtifact;

/**
 * Sprint 5 Phase 4: shared rendering logic for every
 * `EvidenceTransformerInterface` implementation whose Evidence Type is
 * meaningfully backed by a real, readable file
 * (`StructuralEvidenceTransformer`, `BehavioralExecutionEvidenceTransformer`,
 * `DocumentaryEvidenceTransformer`, `ProcessProvenanceEvidenceTransformer`,
 * `ComparativeBenchmarkEvidenceTransformer`) - not itself a conforming
 * `EvidenceTransformerInterface` implementation (it declares no
 * `transform()` method), only a code-reuse base class.
 *
 * `HumanObservedEvidenceTransformer` deliberately does NOT extend this
 * class: per Sprint 3 Phase 2's own `ExtensionBasedEvidenceClassifier`
 * docblock, Human-Observed Evidence "has no discoverable file signature
 * by nature," so attempting a file read for it would be meaningless.
 *
 * Three cases, per
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §6's Failure
 * Conditions:
 * - The artifact is a real, readable file: its content is read and
 *   included in full. No truncation, abridgment, or redaction is applied -
 *   both are explicitly named "reserved for future implementation" by §6
 *   and §11 of the design document, never invented here.
 * - The artifact is a real file but is not readable (a permissions or
 *   filesystem-level fault): this is the genuinely unexpected case, and
 *   this method fails loudly (`AIEvidenceTransformationException`) rather
 *   than silently omitting the Evidence, per §6's own rule.
 * - The artifact is not a real file at all (e.g. the synthetic `.git`-
 *   presence marker `SubmissionEvidenceDiscoverer`, Sprint 3 Phase 2,
 *   frozen, produces, which points at a directory, not a file): this is
 *   an expected, structural shape for certain Evidence, not a failure -
 *   a presence marker is rendered instead.
 *
 * Deterministic: the same `SubmissionArtifact`, pointing at unchanged
 * filesystem content, always produces the same rendered string.
 */
abstract class AbstractFileContentEvidenceTransformer
{
    protected function renderArtifactSection(SubmissionArtifact $artifact): string
    {
        if (is_file($artifact->absolutePath)) {
            if (!is_readable($artifact->absolutePath)) {
                throw new AIEvidenceTransformationException(
                    "Artifact at \"{$artifact->absolutePath}\" (relativePath \"{$artifact->relativePath}\") "
                    . 'exists as a file but is not readable.'
                );
            }

            $content = file_get_contents($artifact->absolutePath);
            if ($content === false) {
                throw new AIEvidenceTransformationException(
                    "Failed to read artifact content at \"{$artifact->absolutePath}\" (relativePath "
                    . "\"{$artifact->relativePath}\") despite it being reported readable."
                );
            }

            return "Source: {$artifact->relativePath} ({$artifact->sizeBytes} bytes)\n---\n{$content}";
        }

        return "Source: {$artifact->relativePath} (no readable file content at this path - structural presence only).";
    }
}
