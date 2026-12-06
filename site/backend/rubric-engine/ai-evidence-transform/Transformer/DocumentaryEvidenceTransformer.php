<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvidenceTransform\Transformer;

use Qoyn\RubricEngine\AIEvidenceTransform\EvidenceTransformerInterface;
use Qoyn\RubricEngine\AIProvider\AITransformedEvidenceItem;
use Qoyn\RubricEngine\Evidence\EvidenceObject;

/**
 * The `DocumentaryEvidence` (QRS v1.0 Chapter 4 §4.0.2 category 3)
 * transformer - presence and content of required written artifacts
 * (reports, documentation, disclosures).
 *
 * Renders the Evidence Object's own description alongside its source
 * artifact's content (or a structural presence marker, per
 * `AbstractFileContentEvidenceTransformer`). No prompt text, instruction,
 * or persona is included anywhere - a factual rendering only.
 */
final class DocumentaryEvidenceTransformer extends AbstractFileContentEvidenceTransformer implements EvidenceTransformerInterface
{
    public function transform(EvidenceObject $evidence): AITransformedEvidenceItem
    {
        $content = "[DocumentaryEvidence] {$evidence->description}\n" . $this->renderArtifactSection($evidence->sourceArtifact);

        return new AITransformedEvidenceItem($evidence->evidenceId, $content);
    }
}
