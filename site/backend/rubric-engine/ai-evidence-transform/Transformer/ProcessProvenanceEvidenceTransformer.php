<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvidenceTransform\Transformer;

use Qoyn\RubricEngine\AIEvidenceTransform\EvidenceTransformerInterface;
use Qoyn\RubricEngine\AIProvider\AITransformedEvidenceItem;
use Qoyn\RubricEngine\Evidence\EvidenceObject;

/**
 * The `ProcessProvenanceEvidence` (QRS v1.0 Chapter 4 §4.0.2 category 4)
 * transformer - records of how a submission was produced (commit
 * history, peer-review records, data lineage).
 *
 * The most common real-world instance of this Evidence Type is
 * `SubmissionEvidenceDiscoverer`'s (Sprint 3 Phase 2, frozen) synthetic
 * `.git`-presence marker artifact, which points at a directory rather
 * than a file - `AbstractFileContentEvidenceTransformer::renderArtifactSection()`
 * correctly renders this as a structural presence marker rather than
 * attempting (and failing) a file read, exactly matching
 * `SubmissionEvidenceDiscoverer`'s own framing of that artifact as
 * representing "version-control presence... rather than recursing into
 * git's internal object store, which contains no discoverable evidence
 * of its own."
 */
final class ProcessProvenanceEvidenceTransformer extends AbstractFileContentEvidenceTransformer implements EvidenceTransformerInterface
{
    public function transform(EvidenceObject $evidence): AITransformedEvidenceItem
    {
        $content = "[ProcessProvenanceEvidence] {$evidence->description}\n" . $this->renderArtifactSection($evidence->sourceArtifact);

        return new AITransformedEvidenceItem($evidence->evidenceId, $content);
    }
}
