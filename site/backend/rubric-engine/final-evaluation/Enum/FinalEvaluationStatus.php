<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\FinalEvaluation\Enum;

/**
 * Sprint 4 Phase 5, responsibility 1 (status model): whether a complete
 * weighted evaluation is currently possible for one submission, and if not,
 * which stage is blocking it - per this phase's own task ("Report whether a
 * complete weighted evaluation is currently possible") and the approved
 * design/Sprint4_Phase1_Weighting_Architecture.md §8 (Overall Evaluation
 * Strategy)'s three-way outcome shape (GateFailureOutcome / GateOutcomePending
 * / Proceed), extended with one further distinction this phase's narrower
 * scope requires: on the Proceed path, whether weighting itself is still
 * Unresolved.
 *
 * Checked in this fixed priority order by FinalEvaluationEngine, mirroring
 * §5's own Gate-first sequencing (QRS v1.0 Chapter 5 §5.10 step 1's
 * short-circuit):
 *
 * - `GateFailed`: at least one Gate Criterion (Sprint 3 Phase 5) is Failed.
 *   Nothing downstream is meaningful once this is true - the same
 *   short-circuit §8's Weighting Entry Guard already applies.
 * - `GatePending`: no Gate Criterion is Failed, but at least one is still
 *   Pending. Never conflated with Passed, and never conflated with Failed -
 *   an unresolved Gate outcome is its own, explicit state (§5's
 *   `AwaitPending`).
 * - `WeightingUnresolved`: every Gate Criterion Passed, but Domain
 *   Aggregation (Sprint 4 Phase 4) is Blocked and/or at least one Weight
 *   Placeholder in the Weighting Profile (Domain, Criterion, Bonus, or
 *   Overall) is still Unresolved (Sprint 4 Phase 3). This is the routine,
 *   expected outcome for every real submission today, since QRS Chapter 6
 *   does not exist and no placeholder this engine consumes is ever Assigned.
 * - `Ready`: every Gate Criterion Passed, Domain Aggregation is Ready for
 *   every Domain, and every Weight Placeholder is Resolved. Declared now,
 *   structurally unreachable from real data in this build, for the same
 *   "declare now, unused" reason `AggregationEngine\Enum\AggregationStatus`
 *   and `WeightResolution\Enum\ResolutionStatus` already applied to their own
 *   reserved-but-currently-unreachable case: a future Sprint whose Weighting
 *   Profile Registry actually assigns values can reach this case without
 *   this enum's shape changing.
 *
 * This status never encodes a numeric score, weight, percentage, threshold,
 * or grading outcome of any kind - it classifies process readiness only.
 */
enum FinalEvaluationStatus: string
{
    case GateFailed = 'GateFailed';
    case GatePending = 'GatePending';
    case WeightingUnresolved = 'WeightingUnresolved';
    case Ready = 'Ready';
}
