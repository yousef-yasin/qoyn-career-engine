<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIProvider\Exception;

/**
 * Sprint 5 Phase 2: the base type for every provider-level failure the AI
 * Provider Abstraction Layer surfaces, per
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §2's Failure
 * Conditions: "An implementation that throws, times out, or returns a
 * response failing [structural validation]... is a provider-level
 * failure, handled uniformly... regardless of which concrete provider
 * produced it."
 *
 * This layer never lets a provider-specific failure type leak upward as
 * something a caller would need to special-case per provider - every
 * concrete provider-level exception in this namespace extends this one
 * base type, so a consumer (the not-yet-built AI Request/Response
 * Pipeline and Retry Policy, §4/§10) can catch `AIProviderException`
 * alone and remain correct regardless of which concrete provider or
 * failure sub-type occurred.
 *
 * Never thrown directly - always one of its named subclasses.
 */
abstract class AIProviderException extends \RuntimeException
{
}
