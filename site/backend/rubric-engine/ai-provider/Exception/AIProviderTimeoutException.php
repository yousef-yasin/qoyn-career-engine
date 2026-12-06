<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIProvider\Exception;

/**
 * The named type for a provider request that did not complete within
 * whatever time bound a future, concrete `AIProviderInterface`
 * implementation enforces - one of the two failure modes
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §10 names
 * explicitly ("a provider outage, timeout, malformed response").
 *
 * This phase declares the type only, per this phase's own "no real
 * provider, no API call" constraint: no concrete provider exists yet to
 * ever actually throw this, exactly the same "declare now, unused"
 * discipline already applied throughout this engagement (e.g.
 * `CriticalFailureStatus::Confirmed`, `AggregationStatus::Ready`) so a
 * future provider integration can start throwing it without this
 * exception's shape changing.
 */
final class AIProviderTimeoutException extends AIProviderException
{
}
