<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIPrompt;

use Qoyn\RubricEngine\AIPrompt\Exception\PromptTemplateNotFoundException;
use Qoyn\RubricEngine\AIProvider\AIPromptTemplateReference;

/**
 * Sprint 5 Phase 4, responsibility 1 (Prompt Management Architecture):
 * the read contract for "which Prompt Template governs a given
 * criterion (or Hybrid sub-part)," per
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §5: "at minimum,
 * a stable template identifier and a version identifier - never the
 * template's actual content within this design."
 *
 * Keyed by a plain `criterionId` string (and, for Hybrid criteria, an
 * optional `subPartId` - Sprint 3 Phase 3's `CriterionMethodologySubPart`
 * concept, referenced here only by its own plain string identifier, not
 * by importing that frozen type) - per §5's own Dependencies row, "none
 * from Sprint 1-4," this interface has no rubric-engine type awareness
 * beyond that.
 *
 * Mirrors `CriterionEvaluation\Methodology\EvaluationMethodologyRegistry::getMethodology()`'s
 * own established shape and failure posture exactly: a missing entry
 * throws, never silently defaults to any template.
 */
interface PromptTemplateRegistryInterface
{
    /**
     * @throws PromptTemplateNotFoundException if no template reference is registered for $criterionId/$subPartId
     */
    public function getTemplateReference(string $criterionId, ?string $subPartId = null): AIPromptTemplateReference;

    public function hasTemplateReference(string $criterionId, ?string $subPartId = null): bool;

    public function getRegisteredEntryCount(): int;
}
