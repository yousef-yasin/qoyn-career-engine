<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvaluator\Enum;

/**
 * Sprint 5 Phase 3, responsibility 4 (AI judgment lifecycle models): the
 * discrete states one orchestrated AI evaluation attempt passes through,
 * per design/Sprint5_Phase1_AI_Integration_Architecture.md §4's own
 * framing of the AI Request/Response Pipeline as a sequenced process
 * ("Transform... Resolve... Assemble and submit... validate...").
 *
 * Deliberately carries no timestamp anywhere in this module - only
 * ordered, discrete states and the reason for each transition
 * (`AIJudgmentLifecycleTransition`). Recording wall-clock time is an
 * operational/observability concern this phase does not invent a
 * mechanism for; adding it later requires no change to this enum's
 * shape.
 *
 * - `Pending` — the session has been accepted but no provider has been
 *   contacted yet (before, or between, submission attempts).
 * - `Submitted` — a request has been handed to a selected provider and a
 *   response is outstanding.
 * - `Completed` — a conformant response was received; terminal.
 * - `Failed` — no conformant response was ever received and no further
 *   attempt will be made; terminal.
 *
 * `Completed` and `Failed` are the only two states `AIEvaluationResult`
 * may report as its own final `$status` (enforced in that class's own
 * constructor) - `Pending`/`Submitted` describe in-progress states,
 * meaningful only within the ordered transition history.
 */
enum AIJudgmentLifecycleState: string
{
    case Pending = 'Pending';
    case Submitted = 'Submitted';
    case Completed = 'Completed';
    case Failed = 'Failed';
}
