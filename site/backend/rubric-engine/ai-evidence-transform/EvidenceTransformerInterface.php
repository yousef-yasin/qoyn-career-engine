<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvidenceTransform;

use Qoyn\RubricEngine\AIEvidenceTransform\Exception\AIEvidenceTransformationException;
use Qoyn\RubricEngine\AIProvider\AITransformedEvidenceItem;
use Qoyn\RubricEngine\Evidence\EvidenceObject;

/**
 * Sprint 5 Phase 4, responsibility 2 (Evidence-to-AI Transformation
 * Pipeline): the contract one Evidence Type's transformer conforms to,
 * per design/Sprint5_Phase1_AI_Integration_Architecture.md §6's own
 * framing: "potentially one implementation per EvidenceType (mirroring
 * Sprint 3 Phase 2's own `EvidenceClassifierInterface` plurality
 * precedent)."
 *
 * Deliberately the one contract in this whole Sprint 5 AI Integration
 * Layer that reads a frozen Sprint 1-4 type directly
 * (`Evidence\EvidenceObject`, Sprint 3 Phase 2) - per §6's own explicit
 * Dependencies row, unlike the AI Provider Abstraction Layer (§2) and AI
 * Evaluator Framework (§3), which both declare "no rubric-engine type
 * awareness." This module is the deliberate boundary where a frozen,
 * rubric-engine-shaped Evidence Item is converted into this Sprint's own
 * provider-agnostic `AITransformedEvidenceItem` (Sprint 5 Phase 2) -
 * read-only with respect to the frozen type, never modifying it.
 *
 * A conforming implementation receives exactly one `EvidenceObject` and
 * returns exactly one `AITransformedEvidenceItem` - never expanding scope
 * to any other Evidence, never accessing the Submission beyond what the
 * given `EvidenceObject` itself already captured, per QPES v1.0
 * Principle 8.1's "never the whole Submission" guarantee.
 */
interface EvidenceTransformerInterface
{
    /**
     * @throws AIEvidenceTransformationException if $evidence's source artifact exists as a file but could not be read
     */
    public function transform(EvidenceObject $evidence): AITransformedEvidenceItem;
}
