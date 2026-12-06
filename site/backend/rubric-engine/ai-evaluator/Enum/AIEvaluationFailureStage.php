<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvaluator\Enum;

/**
 * Sprint 5 Phase 3, responsibility 10 (failure propagation): which stage
 * of `AIEvaluationOrchestrator`'s own internal sequence a given
 * `AIEvaluationFailure` originated from - so a failed
 * `AIEvaluationResult` is diagnosable (which step broke) rather than a
 * single, undifferentiated "it failed."
 *
 * - `RequestValidation` — `AIRequestValidator` (Sprint 5 Phase 2) rejected
 *   the session's request before any provider was ever contacted.
 * - `ProviderSelection` — no provider could be resolved for this session
 *   (e.g. an empty AI Provider Registry, Sprint 5 Phase 2) - the routine,
 *   expected outcome in this build, since this phase connects to no real
 *   provider.
 * - `Submission` — a selected provider's `submit()` call itself threw an
 *   `AIProviderException` (Sprint 5 Phase 2) - covers provider outage,
 *   timeout, and malformed-response rejection alike, since all three
 *   surface as that same exception family from the orchestrator's point
 *   of view.
 * - `ResponseHandling` — declared now, unused, reserved for a future
 *   phase's citation-integrity cross-referencing against the specific
 *   `EvidenceObject[]` a request was built from
 *   (design/Sprint5_Phase1_AI_Integration_Architecture.md §4), which
 *   requires rubric-engine-aware context this phase's isolated modules do
 *   not have - the same "declare now, unused" discipline already applied
 *   throughout this engagement.
 */
enum AIEvaluationFailureStage: string
{
    case RequestValidation = 'RequestValidation';
    case ProviderSelection = 'ProviderSelection';
    case Submission = 'Submission';
    case ResponseHandling = 'ResponseHandling';
}
