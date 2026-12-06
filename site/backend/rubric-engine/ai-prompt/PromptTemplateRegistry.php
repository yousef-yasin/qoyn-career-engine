<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIPrompt;

use Qoyn\RubricEngine\AIPrompt\Exception\PromptTemplateNotFoundException;
use Qoyn\RubricEngine\AIProvider\AIPromptTemplateReference;

/**
 * Concrete implementation of the Prompt Template Registry (Sprint 5
 * Phase 4), per the approved
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §5 and its own
 * §12(b) Extension Point: "Prompt Template Registry population...
 * authoring real prompt content and assigning it a version, per
 * criterion (and sub-part, for Hybrid criteria)... a future phase only
 * ever needs to populate data, never change how [callers] consume it."
 *
 * Holds already-constructed `AIPromptTemplateReference` instances
 * (identifier + version only - **no prompt text, wording, or example is
 * carried anywhere in this class**, per this phase's explicit
 * exclusion), keyed by a composite of `criterionId` and, where given,
 * `subPartId` - eagerly, at construction, mirroring
 * `WeightingProfile\WeightingProfileRegistry`'s established eager-load
 * pattern exactly.
 *
 * A registry constructed with no argument is empty by design: "actually
 * authoring template content for any of the 74 criteria is reserved for
 * future implementation" (§5's own Failure Conditions) - this phase
 * guarantees only that a named, versioned slot *can* exist for each, not
 * that any of the 74 criteria's slots are populated.
 *
 * Contains no prompt-generation logic, no provider communication, and no
 * network call of any kind - lookup only. Deterministic: the same
 * constructor argument always produces the same lookup results, since
 * this class holds no mutable state.
 *
 * Read-only after construction.
 */
final class PromptTemplateRegistry implements PromptTemplateRegistryInterface
{
    /**
     * @param array<string, AIPromptTemplateReference> $referencesByKey keyed via self::buildKey()
     */
    public function __construct(
        private readonly array $referencesByKey = [],
    ) {
    }

    public function getTemplateReference(string $criterionId, ?string $subPartId = null): AIPromptTemplateReference
    {
        $key = self::buildKey($criterionId, $subPartId);

        return $this->referencesByKey[$key]
            ?? throw new PromptTemplateNotFoundException(
                $subPartId === null
                    ? "No Prompt Template Reference is registered for criterionId \"{$criterionId}\"."
                    : "No Prompt Template Reference is registered for criterionId \"{$criterionId}\", subPartId \"{$subPartId}\"."
            );
    }

    public function hasTemplateReference(string $criterionId, ?string $subPartId = null): bool
    {
        return isset($this->referencesByKey[self::buildKey($criterionId, $subPartId)]);
    }

    public function getRegisteredEntryCount(): int
    {
        return count($this->referencesByKey);
    }

    /**
     * Public so a future phase populating this registry's constructor
     * argument can build compatible keys without re-deriving this
     * convention independently.
     */
    public static function buildKey(string $criterionId, ?string $subPartId): string
    {
        return $subPartId === null ? $criterionId : "{$criterionId}:{$subPartId}";
    }
}
