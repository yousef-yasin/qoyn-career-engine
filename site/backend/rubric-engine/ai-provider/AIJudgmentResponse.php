<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIProvider;

use Qoyn\RubricEngine\AIProvider\Enum\AIJudgmentFinding;
use Qoyn\RubricEngine\AIProvider\Exception\AIProviderResponseMalformedException;

/**
 * Sprint 5 Phase 2: the provider-agnostic AI Judgment Response, per
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §2's own Outputs
 * definition: "a scoped finding for the one criterion given, a
 * provider-defined confidence signal..., and a set of evidence citations
 * referencing only identifiers from the Evidence given in the request. No
 * numeric score, no free-form unscoped commentary presented as
 * authoritative."
 *
 * `$citedEvidenceIds` is validated for non-emptiness only, in this
 * class's own constructor - a response citing nothing is structurally
 * rejected here, per §3's Failure Conditions ("An implementation... that
 * returns a finding without citing any Evidence Item is non-conformant").
 * Cross-referencing each cited ID against the specific `EvidenceObject[]`
 * a request was actually built from ("citation-integrity" proper) is
 * explicitly out of this phase's scope - it requires rubric-engine-aware
 * context this provider-agnostic class does not have, and is reserved
 * for the not-yet-built AI Request/Response Pipeline (§4).
 *
 * Carries no `CriterionFinding`, no `ConfidenceBand`, and no
 * `CriterionEvaluationResult` reference - only this layer's own
 * `AIJudgmentFinding` and `AIConfidenceSignal`, per §2's isolation
 * principle. Mapping this response into the frozen rubric-engine result
 * shape is a later phase's responsibility.
 *
 * Immutable: readonly properties, no setters, `final`.
 */
final class AIJudgmentResponse
{
    /**
     * @param string[] $citedEvidenceIds
     */
    public function __construct(
        public readonly string $criterionId,
        public readonly AIJudgmentFinding $finding,
        public readonly AIConfidenceSignal $confidenceSignal,
        public readonly array $citedEvidenceIds,
    ) {
        if ($criterionId === '') {
            throw new AIProviderResponseMalformedException('AIJudgmentResponse cannot be constructed with an empty criterionId.');
        }
        if ($citedEvidenceIds === []) {
            throw new AIProviderResponseMalformedException(
                "AIJudgmentResponse for criterionId \"{$criterionId}\" cannot be constructed with zero cited evidence items - "
                . 'per QPES v1.0 Principle 8.2, an AI judgment without a citable evidentiary basis is not conformant.'
            );
        }
    }
}
