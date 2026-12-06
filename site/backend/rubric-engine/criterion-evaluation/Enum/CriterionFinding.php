<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\CriterionEvaluation\Enum;

/**
 * The categorical, non-numeric finding a Criterion Evaluation may reach.
 * Per design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §3: "the
 * criterion's finding (a qualitative/categorical judgment... never a
 * numeric score)". This enum is Sprint 3 Phase 3's own vocabulary - QRS
 * v1.0 does not name a fixed finding taxonomy at this granularity, so this
 * is a QOYN Design Decision, kept deliberately small and free of any
 * scoring connotation:
 *
 * - Positive: qualifying evidence was located and confirms the objective
 *   fact the criterion checks for (e.g. a required artifact is present).
 * - Negative: qualifying evidence was located and indicates the criterion
 *   is not met.
 * - Inconclusive: qualifying evidence exists but does not clearly resolve
 *   to Positive or Negative at this engine's current level of automation.
 * - NotEvaluable: the Minimum Evidence Required floor (QRS Ch.4 §4.0.7)
 *   was not met - QRS v1.0 Chapter 5 §5.6's routine, expected outcome.
 * - Pending: the criterion's methodology requires a Human Reviewer or an
 *   AI Evaluator whose determination has not (yet, or ever, in this build)
 *   been rendered - distinct from NotEvaluable, since evidence may be
 *   entirely sufficient; only the judgment itself is outstanding.
 */
enum CriterionFinding: string
{
    case Positive = 'Positive';
    case Negative = 'Negative';
    case Inconclusive = 'Inconclusive';
    case NotEvaluable = 'NotEvaluable';
    case Pending = 'Pending';
}
