<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\WeightResolution\Enum;

/**
 * Which of Sprint 4 Phase 2's four Weight Placeholder Object shapes a given
 * PlaceholderResolutionEntry describes - needed because
 * DomainWeightPlaceholder, CriterionWeightPlaceholder, BonusWeightPlaceholder,
 * and OverallWeightPlaceholder share no common interface (Phase 2 is frozen
 * and is not modified here to introduce one).
 */
enum PlaceholderKind: string
{
    case Domain = 'Domain';
    case Criterion = 'Criterion';
    case Bonus = 'Bonus';
    case Overall = 'Overall';
}
