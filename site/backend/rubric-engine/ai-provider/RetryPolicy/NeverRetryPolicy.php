<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIProvider\RetryPolicy;

use Qoyn\RubricEngine\AIProvider\Exception\AIProviderException;

/**
 * The honest, zero-assumption default `RetryPolicyInterface`
 * implementation for this phase: never retries, always signals immediate
 * escalation.
 *
 * Mirrors `UnavailableAIEvaluator`'s own established "conforming, inert
 * stand-in" pattern (Sprint 3 Phase 3) exactly: rather than inventing a
 * retry count or backoff timing this phase has no authorized numeric
 * basis for (per design/Sprint5_Phase1_AI_Integration_Architecture.md
 * §10 and §12(c), both explicitly reserved for future implementation),
 * this class honestly reports "do not retry" for every failure, so that
 * every AI provider failure this phase's not-yet-built pipeline
 * encounters routes directly and immediately toward Human Review escalation
 * (§7) rather than looping or silently defaulting.
 *
 * `shouldRetry()` is a pure function of its inputs: it inspects neither
 * $failure nor $attemptNumber and always returns `false`, since inspecting
 * either without an authorized retry rule to apply would itself be
 * inventing policy. Deterministic and side-effect-free.
 */
final class NeverRetryPolicy implements RetryPolicyInterface
{
    public function shouldRetry(AIProviderException $failure, int $attemptNumber): bool
    {
        return false;
    }
}
