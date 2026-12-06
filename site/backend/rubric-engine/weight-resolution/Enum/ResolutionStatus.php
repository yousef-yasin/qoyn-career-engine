<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\WeightResolution\Enum;

/**
 * Sprint 4 Phase 3, responsibility 4 (Resolution Status model): whether a
 * given Weight Placeholder Object - or, for a criterion, its Weight
 * Placeholder together with its Required/Bonus classification (QRS v1.0
 * Chapter 5 §5.12 item 11) - is fully resolved.
 *
 * `Resolved` requires every relevant fact to be settled: for a Domain,
 * Bonus, or Overall placeholder, its own `placeholderStatus` must be
 * `Assigned` (Rubric_Configuration_Schema.md §9); for a criterion, its
 * `placeholderStatus` must additionally be paired with a non-Unresolved
 * `requiredOrBonusDesignation` (see ResolutionPipeline\PlaceholderResolutionPipeline).
 * `Unresolved` covers every other case.
 *
 * This engine never produces `Resolved` by assigning anything itself - it
 * only classifies the already-existing state of placeholders
 * Sprint 4 Phase 2's WeightingProfileRegistry already loaded. Since no
 * placeholder loaded by this Sprint's Registry is ever `Assigned` (QRS
 * Chapter 6 does not exist), no `Resolved` classification is producible
 * from real data yet - this case is declared now, structurally, for the
 * same "declare now, unused" reason Sprint 3 and Sprint 4 Phase 2 already
 * applied to their own reserved-but-currently-unreachable enum cases.
 */
enum ResolutionStatus: string
{
    case Resolved = 'Resolved';
    case Unresolved = 'Unresolved';
}
