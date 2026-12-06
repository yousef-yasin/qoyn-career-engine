<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIProvider\Enum;

/**
 * The AI Provider Abstraction Layer's own, deliberately isolated,
 * provider-agnostic judgment vocabulary - not a reuse of, and not
 * imported alongside, `CriterionEvaluation\Enum\CriterionFinding`
 * (Sprint 3 Phase 3, frozen).
 *
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §2 states this
 * layer's isolation explicitly: "this layer sits entirely below the AI
 * Evaluator (§3) and has no awareness of `CriterionEvaluator`,
 * `CriterionEvaluationResult`, or any rubric-engine type... a provider
 * integration must be swappable without any rubric-engine-side type ever
 * changing." A provider's raw judgment is therefore represented in this
 * layer's own vocabulary; mapping it into the frozen `CriterionFinding`
 * taxonomy (which additionally has `NotEvaluable`/`Pending` states this
 * layer's failure/validation logic derives, never a provider itself)
 * is the responsibility of a later, not-yet-built phase (the AI
 * Request/Response Pipeline, §4), not this one.
 *
 * Deliberately minimal: only the three states a provider's own scoped
 * judgment could ever directly assert.
 */
enum AIJudgmentFinding: string
{
    case Positive = 'Positive';
    case Negative = 'Negative';
    case Inconclusive = 'Inconclusive';
}
