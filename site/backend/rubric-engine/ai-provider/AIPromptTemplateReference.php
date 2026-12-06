<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIProvider;

use Qoyn\RubricEngine\AIProvider\Exception\AIRequestValidationException;

/**
 * Sprint 5 Phase 2: the minimal reference shape an `AIJudgmentRequest`
 * must carry to name which prompt template governs it, per
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §5's own stated
 * output shape: "at minimum, a stable template identifier and a version
 * identifier - never the template's actual content."
 *
 * The full Prompt Template Registry (§5 - `criterionId`/`subPartId`-keyed
 * lookup, eager loading) is explicitly out of this phase's scope; this
 * class defines only the reference shape a future registry would return,
 * so `AIJudgmentRequest` has something concrete to hold now. It carries
 * no prompt text, wording, or example of any kind - only identity and
 * version, per this phase's explicit "do not generate prompts"
 * constraint.
 *
 * The version field is load-bearing for QPES v1.0 Principle 8.5
 * (reproducibility): a past AI Judgment must remain reconstructable under
 * the exact template version that actually produced it, even after that
 * template is later revised.
 *
 * Immutable: readonly properties, no setters, `final`.
 */
final class AIPromptTemplateReference
{
    public function __construct(
        public readonly string $templateId,
        public readonly string $version,
    ) {
        if ($templateId === '' || $version === '') {
            throw new AIRequestValidationException(
                'AIPromptTemplateReference requires both a non-empty templateId and a non-empty version - '
                . 'per QPES v1.0 Principle 8.5, a Prompt Template reference with no resolvable version could '
                . 'never be reconstructed after the fact.'
            );
        }
    }
}
