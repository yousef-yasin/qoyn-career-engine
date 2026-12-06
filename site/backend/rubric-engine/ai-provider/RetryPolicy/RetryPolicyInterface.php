<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIProvider\RetryPolicy;

use Qoyn\RubricEngine\AIProvider\Exception\AIProviderException;

/**
 * Sprint 5 Phase 2, responsibility 9: the pluggable contract governing
 * whether a failed AI provider request should be retried, per
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §10: "the
 * *existence* of a pluggable retry policy is designed here; its specific
 * count, backoff timing, or transient-vs-permanent classification rules
 * are operational parameters, explicitly reserved for future
 * implementation, not architecture."
 *
 * A conforming implementation decides retry-or-not for one failure at a
 * time; it does not itself perform the retry, sleep, or backoff - that
 * orchestration belongs to the not-yet-built AI Request/Response Pipeline
 * (§4), which would consult this policy and act on its answer.
 *
 * No numeric retry count, delay, or timeout value is defined by this
 * interface itself - a conforming implementation may use one internally,
 * but this phase provides only the honest, zero-retry default
 * (`NeverRetryPolicy`) below, never a policy with an invented number.
 */
interface RetryPolicyInterface
{
    public function shouldRetry(AIProviderException $failure, int $attemptNumber): bool;
}
