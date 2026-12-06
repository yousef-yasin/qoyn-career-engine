<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvidenceTransform\Transformer;

use Qoyn\RubricEngine\AIEvidenceTransform\EvidenceTransformerInterface;
use Qoyn\RubricEngine\AIProvider\AITransformedEvidenceItem;
use Qoyn\RubricEngine\Evidence\EvidenceObject;

/**
 * The `HumanObservedEvidence` (QRS v1.0 Chapter 4 §4.0.2 category 5)
 * transformer - a reviewer's or panel's direct observation (interview,
 * live demonstration, physical inspection).
 *
 * Deliberately does NOT extend `AbstractFileContentEvidenceTransformer`
 * and never attempts a file read: per Sprint 3 Phase 2's own
 * `ExtensionBasedEvidenceClassifier` docblock, Human-Observed Evidence
 * "has no discoverable file signature by nature... that Evidence Type
 * can only ever be supplied through a future, non-file-discovery
 * collection mechanism." `ExtensionBasedEvidenceClassifier` (frozen)
 * never actually produces this type today, so this transformer is
 * currently unreachable in practice from the real Evidence Processing
 * Pipeline - registered now regardless, per §6's own rule that every
 * Evidence Type must have a registered transformer, the same "declare
 * now, unused" discipline already applied throughout this engagement.
 *
 * Renders only the Evidence Object's own description and source-artifact
 * identity (never attempting content that could not exist for this
 * type) - no prompt text, instruction, or persona anywhere.
 */
final class HumanObservedEvidenceTransformer implements EvidenceTransformerInterface
{
    public function transform(EvidenceObject $evidence): AITransformedEvidenceItem
    {
        $content = "[HumanObservedEvidence] {$evidence->description} "
            . "(source: {$evidence->sourceArtifact->relativePath}; Human-Observed Evidence has no discoverable "
            . 'file content by nature - only description/metadata are transformable.)';

        return new AITransformedEvidenceItem($evidence->evidenceId, $content);
    }
}
