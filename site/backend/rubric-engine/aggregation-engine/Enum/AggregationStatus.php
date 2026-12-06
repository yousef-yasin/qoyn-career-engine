<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AggregationEngine\Enum;

/**
 * Whether weighted Domain Aggregation (QRS v1.0 Chapter 5 §5.10 step 6;
 * design/Sprint4_Phase1_Weighting_Architecture.md §7) is currently possible
 * for a given Domain, or for a submission as a whole.
 *
 * `Ready` requires every relevant Weight Placeholder (the Domain's own, and
 * every non-Gate contributing criterion's) to already be resolved
 * (WeightResolution\Enum\ResolutionStatus::Resolved). Since Sprint 4 Phase
 * 2's WeightingProfileRegistry never loads an `Assigned` placeholder (QRS
 * Chapter 6 does not exist), no real input produces `Ready` yet - this case
 * is declared now, structurally, for the same "declare now, unused" reason
 * every prior Sprint 4 phase already applied to its own reserved-but-
 * currently-unreachable enum case.
 *
 * `Blocked` means at least one required Weight Placeholder is still
 * Unresolved - the routine, expected outcome for every Domain today. This
 * engine never performs the combination itself, whether `Ready` or
 * `Blocked` - it only detects and reports which state applies.
 */
enum AggregationStatus: string
{
    case Ready = 'Ready';
    case Blocked = 'Blocked';
}
