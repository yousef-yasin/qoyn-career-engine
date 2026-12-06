<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIProvider;

use Qoyn\RubricEngine\AIProvider\Exception\AIProviderException;

/**
 * Sprint 5 Phase 2, responsibility 1: the contract every concrete AI
 * provider integration conforms to, per
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §2's own Public
 * Interfaces definition: "one method, conceptually
 * `submit(AIJudgmentRequest): AIJudgmentResponse`."
 *
 * A conforming implementation receives exactly one criterion-scoped
 * `AIJudgmentRequest` and returns exactly one `AIJudgmentResponse` scoped
 * to that same criterion - never a holistic judgment across criteria, per
 * QPES v1.0 Principle 8.1, structurally enforced by `AIJudgmentRequest`'s
 * own shape rather than left to implementation discipline.
 *
 * This interface makes no assumption about how a conforming
 * implementation reaches its judgment - no HTTP client, no SDK, no model
 * name, no endpoint is named or implied anywhere in this contract. Per
 * this phase's explicit constraints, no conforming implementation exists
 * yet: this interface is declared now so the AI Provider Registry (§2)
 * and Provider Factory (§2) can be built and tested against it, and so
 * that a real provider integration, once authorized, can be added by
 * implementing this one method - never by changing it.
 *
 * Multiple conforming implementations may exist and be registered
 * simultaneously (via the AI Provider Registry) - this interface does not
 * assume a single global AI backend, per
 * design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §10's identical,
 * already-established guarantee one layer up.
 */
interface AIProviderInterface
{
    /**
     * @throws AIProviderException on any provider-level failure (outage,
     *         timeout, malformed response) - never returns a fabricated
     *         or partial `AIJudgmentResponse` on failure.
     */
    public function submit(AIJudgmentRequest $request): AIJudgmentResponse;
}
