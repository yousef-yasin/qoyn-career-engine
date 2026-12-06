<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvaluator;

use Qoyn\RubricEngine\AIEvaluator\Enum\AIJudgmentLifecycleState;
use Qoyn\RubricEngine\AIEvaluator\Exception\AIEvaluationResultIntegrityException;

/**
 * Sprint 5 Phase 3, responsibility 4 (AI judgment lifecycle models): one
 * recorded transition in an orchestrated AI evaluation attempt's
 * history - the atomic unit `AIEvaluationResult::$lifecycleTransitions`
 * is built from.
 *
 * `$fromState` is `null` only for the very first transition in a
 * session's history (there is no prior state to name). `$reason` is a
 * short, human-readable explanation of why the transition occurred (e.g.
 * "Attempt 1 submitted.") - never empty, so a recorded history is always
 * informative, never a bare state-to-state arrow with no context.
 *
 * Deliberately carries no timestamp - see `Enum\AIJudgmentLifecycleState`'s
 * own docblock for the reasoning.
 *
 * Immutable: readonly properties, no setters, `final`.
 */
final class AIJudgmentLifecycleTransition
{
    public function __construct(
        public readonly ?AIJudgmentLifecycleState $fromState,
        public readonly AIJudgmentLifecycleState $toState,
        public readonly string $reason,
    ) {
        if ($reason === '') {
            throw new AIEvaluationResultIntegrityException(
                'AIJudgmentLifecycleTransition cannot be constructed with an empty reason - every recorded '
                . 'transition must explain why it occurred.'
            );
        }
    }
}
