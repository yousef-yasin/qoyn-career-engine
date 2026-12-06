<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvaluator;

use Qoyn\RubricEngine\AIEvaluator\Enum\AIJudgmentLifecycleState;
use Qoyn\RubricEngine\AIEvaluator\Exception\AIEvaluationResultIntegrityException;
use Qoyn\RubricEngine\AIProvider\AIJudgmentResponse;

/**
 * Sprint 5 Phase 3, responsibility 6 (AI evaluation result models): the
 * single, immutable, top-level output of one
 * `AIEvaluatorInterface::evaluate()` call - the terminal outcome of one
 * `AIEvaluationSession`.
 *
 * Exactly one of `$response`/`$failure` is non-null, determined by
 * `$status`: `Completed` pairs with a non-null `$response` and a null
 * `$failure`; `Failed` pairs with a non-null `$failure` and a null
 * `$response`. `$status` itself may only ever be one of these two
 * terminal `AIJudgmentLifecycleState` cases - `Pending`/`Submitted`
 * describe in-progress states meaningful only within
 * `$lifecycleTransitions`, never as a final result's own status. All of
 * this is enforced structurally in this constructor, never left to
 * caller discipline.
 *
 * `$lifecycleTransitions` retains the full, ordered history of how this
 * outcome was reached (per `AIJudgmentLifecycleTransition`) - never
 * empty, since even an immediate validation failure records at least the
 * session's initial acceptance.
 *
 * Deliberately carries no `CriterionEvaluationResult`, no
 * `CriterionFinding`, and no other rubric-engine type - mapping this
 * result into the frozen Sprint 3 shape remains a later phase's
 * responsibility (§0.1/§12(d) of
 * design/Sprint5_Phase1_AI_Integration_Architecture.md), never performed
 * by this phase.
 *
 * Immutable: readonly properties, no setters, `final`.
 */
final class AIEvaluationResult
{
    /**
     * @param AIJudgmentLifecycleTransition[] $lifecycleTransitions
     */
    public function __construct(
        public readonly string $sessionId,
        public readonly AIJudgmentLifecycleState $status,
        public readonly ?AIJudgmentResponse $response,
        public readonly ?AIEvaluationFailure $failure,
        public readonly array $lifecycleTransitions,
    ) {
        if (!in_array($status, [AIJudgmentLifecycleState::Completed, AIJudgmentLifecycleState::Failed], true)) {
            throw new AIEvaluationResultIntegrityException(
                "AIEvaluationResult for sessionId \"{$sessionId}\" was constructed with non-terminal status "
                . "\"{$status->value}\" - only Completed or Failed may be a final result's status."
            );
        }

        if ($status === AIJudgmentLifecycleState::Completed && ($response === null || $failure !== null)) {
            throw new AIEvaluationResultIntegrityException(
                "AIEvaluationResult for sessionId \"{$sessionId}\" has status Completed but does not carry exactly "
                . 'a non-null response and a null failure.'
            );
        }

        if ($status === AIJudgmentLifecycleState::Failed && ($failure === null || $response !== null)) {
            throw new AIEvaluationResultIntegrityException(
                "AIEvaluationResult for sessionId \"{$sessionId}\" has status Failed but does not carry exactly "
                . 'a non-null failure and a null response.'
            );
        }

        if ($lifecycleTransitions === []) {
            throw new AIEvaluationResultIntegrityException(
                "AIEvaluationResult for sessionId \"{$sessionId}\" was constructed with zero lifecycle transitions - "
                . 'every result must retain at least its session-acceptance transition.'
            );
        }
    }

    public function isSuccessful(): bool
    {
        return $this->status === AIJudgmentLifecycleState::Completed;
    }
}
