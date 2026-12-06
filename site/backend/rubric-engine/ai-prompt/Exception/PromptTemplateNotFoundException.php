<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIPrompt\Exception;

/**
 * Thrown when no `AIPromptTemplateReference` is registered for a given
 * criterionId/subPartId combination, per
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §5's own Failure
 * Conditions: "a criterion whose methodology declares AIEvaluator... but
 * has no corresponding Prompt Template Registry entry is an engine-level
 * configuration defect, never silently defaulted to a generic or missing
 * template - identical in spirit to `CriterionMethodologyNotFoundException`'s"
 * (Sprint 3 Phase 3, frozen) "own established posture."
 *
 * Always an engine-level configuration defect - never a per-submission
 * finding, and never silently defaulted to any template.
 */
final class PromptTemplateNotFoundException extends \RuntimeException
{
}
