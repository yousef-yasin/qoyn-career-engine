<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\WeightingProfile\Enum;

/**
 * The two states a Weight Placeholder Object may be in, per
 * Rubric_Configuration_Schema.md §9: `Unresolved` for every configuration
 * produced before QRS Chapter 5's still-nonexistent Chapter 6 resolves the
 * corresponding Open Numeric Decision, `Assigned` only once a production
 * value has been supplied under a Chapter-6-conformant process.
 *
 * Sprint 4 Phase 2 constructs `Unresolved` placeholders exclusively - no
 * code path anywhere in this phase may produce `Assigned`, since Chapter 6
 * does not exist (design/Sprint4_Phase1_Weighting_Architecture.md §0.1).
 * The case is declared now so a future, explicitly-scoped Sprint can start
 * producing it without changing this enum's shape - the same "declare now,
 * unused" discipline Sprint 3 already applied to
 * GateCriticalFailure\Enum\CriticalFailureStatus::Confirmed.
 */
enum PlaceholderStatus: string
{
    case Unresolved = 'Unresolved';
    case Assigned = 'Assigned';
}
