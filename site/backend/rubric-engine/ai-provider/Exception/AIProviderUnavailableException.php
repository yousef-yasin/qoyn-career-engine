<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIProvider\Exception;

/**
 * Thrown when no `AIProviderInterface` implementation is registered (via
 * the AI Provider Registry, §2) or buildable (via the Provider Factory,
 * §2) for a requested criterion or provider identifier.
 *
 * This is always an engine-level configuration defect, per
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §16 ("Missing
 * Provider Registry entry for a criterion/Project Type requiring one —
 * engine-level configuration defect") - never a per-submission finding,
 * and never silently defaulted to any provider.
 */
final class AIProviderUnavailableException extends AIProviderException
{
}
