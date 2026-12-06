<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIProvider;

use Qoyn\RubricEngine\AIProvider\Exception\AIRequestValidationException;

/**
 * Sprint 5 Phase 2, responsibility 7: whole-request structural validation
 * for an `AIJudgmentRequest`, performed before submission to any
 * provider.
 *
 * Complements, rather than duplicates, the per-field invariants each
 * value object (`AIJudgmentRequest`, `AITransformedEvidenceItem`,
 * `AIPromptTemplateReference`) already enforces in its own constructor:
 * those guard single-field, always-true invariants (e.g., a
 * `criterionId` can never be empty); this validator guards rules that
 * span the *composition* of a request - whether enough Evidence was
 * given at all, and whether the given Evidence is internally consistent
 * - which no single value object's own constructor can check in
 * isolation.
 *
 * Per design/Sprint5_Phase1_AI_Integration_Architecture.md §4's Internal
 * Lifecycle (step 5) and §16, a malformed request is an engine-level
 * defect, never a per-submission finding - this validator always throws
 * on failure, never returns a collected list of violations (unlike
 * `RubricValidator`'s own `ValidationResult`-collecting pattern, which
 * exists specifically to support authoring feedback across many
 * independent rubric-configuration violations - a different use case
 * from validating one already-assembled request immediately before
 * submission).
 *
 * Contains no provider call, no network access, and no evidentiary
 * judgment of its own - structural checks only. Deterministic: the same
 * `AIJudgmentRequest` always produces the same validation outcome, since
 * this class holds no mutable state.
 */
final class AIRequestValidator
{
    /**
     * @throws AIRequestValidationException if $request fails structural validation
     */
    public function validate(AIJudgmentRequest $request): void
    {
        if ($request->evidenceItems === []) {
            throw new AIRequestValidationException(
                "AIJudgmentRequest for criterionId \"{$request->criterionId}\" carries zero Evidence items - "
                . 'per QPES v1.0 Principle 8.2, a request with no evidentiary basis at all must never be submitted.'
            );
        }

        $seenEvidenceIds = [];
        foreach ($request->evidenceItems as $item) {
            if (isset($seenEvidenceIds[$item->evidenceId])) {
                throw new AIRequestValidationException(
                    "AIJudgmentRequest for criterionId \"{$request->criterionId}\" contains a duplicate "
                    . "evidenceId \"{$item->evidenceId}\" - each transformed Evidence item must be unique within one request."
                );
            }
            $seenEvidenceIds[$item->evidenceId] = true;
        }
    }
}
