<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIProvider\Exception;

/**
 * Thrown when a provider's response fails this layer's own structural
 * conformance check - most concretely, an `AIJudgmentResponse` (§4)
 * constructed with an empty `citedEvidenceIds` array, per
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §3's Failure
 * Conditions: "An implementation... that returns a finding without
 * citing any Evidence Item is non-conformant."
 *
 * This is deliberately narrower than the full "citation-integrity check"
 * the design document assigns to the not-yet-built AI Request/Response
 * Pipeline (§4) - that check cross-references cited identifiers against
 * the specific `EvidenceObject[]` a request was built from, which
 * requires rubric-engine-aware context this provider-agnostic layer does
 * not have. This exception covers only the structural malformation this
 * layer alone can detect (e.g., no citations at all), never a
 * rubric-engine-side citation-integrity violation.
 */
final class AIProviderResponseMalformedException extends AIProviderException
{
}
