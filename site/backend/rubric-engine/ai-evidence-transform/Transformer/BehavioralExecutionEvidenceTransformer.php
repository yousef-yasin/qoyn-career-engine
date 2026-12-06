<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvidenceTransform\Transformer;

use Qoyn\RubricEngine\AIEvidenceTransform\EvidenceTransformerInterface;
use Qoyn\RubricEngine\AIProvider\AITransformedEvidenceItem;
use Qoyn\RubricEngine\Evidence\EvidenceObject;

/**
 * The `BehavioralExecutionEvidence` (QRS v1.0 Chapter 4 §4.0.2 category
 * 2) transformer - outcomes of running the submission or a defined
 * test/benchmark suite.
 *
 * Renders the Evidence Object's own description alongside its source
 * artifact's content (or a structural presence marker, per
 * `AbstractFileContentEvidenceTransformer`). No prompt text, instruction,
 * or persona is included anywhere - a factual rendering only.
 */
final class BehavioralExecutionEvidenceTransformer extends AbstractFileContentEvidenceTransformer implements EvidenceTransformerInterface
{
    public function transform(EvidenceObject $evidence): AITransformedEvidenceItem
    {
        $content = "[BehavioralExecutionEvidence] {$evidence->description}\n" . $this->renderArtifactSection($evidence->sourceArtifact);

        return new AITransformedEvidenceItem($evidence->evidenceId, $content);
    }
}
