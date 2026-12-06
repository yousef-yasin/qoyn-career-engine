<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Feedback\Enum;

/**
 * The exact three feedback categories this phase's task names: "Report
 * strengths. Report weaknesses. Report pending items." A QOYN Design
 * Decision for the Feedback Engine specifically - distinct from, but
 * derived from, CriterionEvaluation\Enum\CriterionFinding (Sprint 3 Phase
 * 3), which has five cases. Pending is a deliberately broader bucket here:
 * it covers every finding that is not yet a confirmed strength or
 * weakness (CriterionFinding::Pending, Inconclusive, and NotEvaluable all
 * map to it), matching this phase's explicit three-category vocabulary
 * without inventing additional ones the task does not ask for.
 */
enum FeedbackCategory: string
{
    case Strength = 'Strength';
    case Weakness = 'Weakness';
    case Pending = 'Pending';
}
