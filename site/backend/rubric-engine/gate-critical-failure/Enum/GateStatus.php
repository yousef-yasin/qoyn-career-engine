<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\GateCriticalFailure\Enum;

/**
 * The three Gate outcomes this phase's task explicitly names: "which Gate
 * Criteria passed, failed, or remain pending." Per QRS v1.0 Chapter 5 §5.5
 * and design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §5.
 *
 * Pending covers every case where the engine cannot yet say Passed or
 * Failed with confidence: no CriterionEvaluationResult was supplied for
 * the Gate Criterion, its finding is NotEvaluable (missing required
 * evidence - QRS Ch.4 §4.0.7), or its finding is itself Pending/
 * Inconclusive. This is a deliberate, conservative default - the engine
 * never guesses Passed or Failed from incomplete information.
 */
enum GateStatus: string
{
    case Passed = 'Passed';
    case Failed = 'Failed';
    case Pending = 'Pending';
}
