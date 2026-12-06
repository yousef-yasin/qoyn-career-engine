<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIProvider;

use Qoyn\RubricEngine\AIProvider\Exception\AIRequestValidationException;

/**
 * Sprint 5 Phase 2: one already-transformed piece of Evidence, ready for
 * inclusion in an `AIJudgmentRequest` - the minimal shape the AI Provider
 * Abstraction Layer's request needs, per
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §2's own framing:
 * "a transformed representation of the given Evidence (§6 output, never
 * raw `EvidenceObject`s directly)."
 *
 * The full Evidence-to-AI Transformation Pipeline (§6 - dispatch by
 * `EvidenceType`, provider-agnostic rendering rules) is explicitly out of
 * this phase's scope; this class defines only the shape one transformed
 * item takes once that pipeline exists, so `AIJudgmentRequest` has
 * something concrete to hold now. It carries no `EvidenceObject`
 * reference and no rubric-engine `EvidenceType` - only the already-opaque
 * `evidenceId` string (traceable back to the originating
 * `EvidenceObject.evidenceId` by a later phase, never dereferenced here)
 * and the transformed textual content itself.
 *
 * Immutable: readonly properties, no setters, `final`. Structurally
 * cannot be constructed with an empty `evidenceId` - every transformed
 * item must remain traceable to a real, cited piece of Evidence, per
 * QPES v1.0 Principle 8.2.
 */
final class AITransformedEvidenceItem
{
    public function __construct(
        public readonly string $evidenceId,
        public readonly string $content,
    ) {
        if ($evidenceId === '') {
            throw new AIRequestValidationException(
                'AITransformedEvidenceItem cannot be constructed with an empty evidenceId - every transformed '
                . 'evidence item must remain traceable to the EvidenceObject it was derived from, per QPES v1.0 Principle 8.2.'
            );
        }
    }
}
