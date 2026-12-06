<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIProvider;

use Qoyn\RubricEngine\AIProvider\Exception\AIRequestValidationException;

/**
 * Sprint 5 Phase 2: the provider-agnostic AI Judgment Request, per
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §2's own Inputs
 * definition: "the criterion's description/scope..., a transformed
 * representation of the given Evidence..., and a reference to which
 * Prompt Template governs this request. No field of any kind through
 * which a holistic, cross-criterion, or unscoped score could be
 * requested - structurally impossible by the request shape's own
 * design."
 *
 * This class structurally enforces that last guarantee: it has exactly
 * four fields, none of which is a Project Type, a Submission, a list of
 * other criteria, or anything else through which a caller could ask for
 * more than one criterion's scoped judgment at once. `$criterionId` and
 * `$criterionScope` are the criterion's own identity and description
 * only - never the Rubric, never another criterion's data.
 *
 * Deliberately carries no `EvidenceObject`, no `CriterionMethodology`,
 * and no other rubric-engine type, per §2's isolation principle - only
 * this layer's own `AITransformedEvidenceItem[]` and
 * `AIPromptTemplateReference`.
 *
 * Immutable: readonly properties, no setters, `final`. Structurally
 * cannot be constructed with an empty `criterionId` or `criterionScope`;
 * whole-request rules that span multiple fields (e.g., "at least one
 * Evidence item," "no duplicate evidenceId") are the responsibility of
 * `AIRequestValidator`, called separately before submission, not this
 * constructor.
 */
final class AIJudgmentRequest
{
    /**
     * @param AITransformedEvidenceItem[] $evidenceItems
     */
    public function __construct(
        public readonly string $criterionId,
        public readonly string $criterionScope,
        public readonly array $evidenceItems,
        public readonly AIPromptTemplateReference $promptTemplateReference,
    ) {
        if ($criterionId === '') {
            throw new AIRequestValidationException('AIJudgmentRequest cannot be constructed with an empty criterionId.');
        }
        if ($criterionScope === '') {
            throw new AIRequestValidationException(
                "AIJudgmentRequest for criterionId \"{$criterionId}\" cannot be constructed with an empty criterionScope - "
                . 'per QPES v1.0 Principle 8.1, a request must always be scoped to a stated criterion.'
            );
        }
    }
}
