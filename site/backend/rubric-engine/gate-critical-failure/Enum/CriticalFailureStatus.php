<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\GateCriticalFailure\Enum;

/**
 * The status of a Critical-Failure-eligible criterion, per QRS v1.0
 * Chapter 5 §5.5.1: "A Critical Failure finding must always be confirmed
 * by a Human Reviewer before it takes effect."
 *
 * - None: the criterion's finding gives no indication of a violation.
 * - PendingHumanConfirmation: the criterion's finding is Negative (an
 *   objective/interpretive signal of a violation exists) or Pending (its
 *   own resolution, which could reveal a violation, is not yet complete) -
 *   in either case, §5.5.1 requires Human Reviewer confirmation before
 *   this could ever "take effect," and no such confirmation exists yet.
 * - Confirmed: reserved for a future Sprint once a real Human Reviewer
 *   confirmation mechanism is implemented. This Sprint's
 *   CriticalFailureEngine NEVER produces this value - Sprint 3 Phase 3's
 *   HumanReviewerEvaluator is a documented stub that never renders an
 *   actual human judgment (see CriterionEvaluation\Evaluators\
 *   HumanReviewerEvaluator), so no genuine confirmation is possible yet.
 *   Declaring this case now, unused, means a future Sprint's engine can
 *   start emitting it without changing this enum's shape.
 */
enum CriticalFailureStatus: string
{
    case None = 'None';
    case PendingHumanConfirmation = 'PendingHumanConfirmation';
    case Confirmed = 'Confirmed';
}
