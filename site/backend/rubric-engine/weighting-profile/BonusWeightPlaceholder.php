<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\WeightingProfile;

use Qoyn\RubricEngine\Runtime\Enum\DomainId;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;
use Qoyn\RubricEngine\WeightingProfile\Enum\PlaceholderStatus;
use Qoyn\RubricEngine\WeightingProfile\Exception\WeightPlaceholderIntegrityException;

/**
 * A Weight Placeholder Object (Rubric_Configuration_Schema.md §9) for one
 * criterion's Bonus contribution - structurally "outside the [Weight]
 * hierarchy" (QRS v1.0 Chapter 5 §5.1, §5.7), governed by its own, separate
 * Bonus Profile mechanism, never a Level-3 Required-criterion Weight. Per
 * QRS §5.0.1, Bonus criteria are never described as having a "Weight" in
 * Chapter 5's own vocabulary; this class's name follows this phase's task
 * instruction while its docblock preserves that terminology distinction.
 *
 * No source available to this Sprint assigns any criterion a Bonus
 * designation for any Project Type (QRS §5.7 rule 1, §5.12 item 11 - see
 * Enum\RequiredOrBonusDesignation and CriterionWeightPlaceholder for the
 * full rationale). Consequently this Sprint's WeightingProfileLoadingPipeline
 * constructs zero instances of this class from any Project Type's data -
 * every criterion is represented via CriterionWeightPlaceholder with an
 * Unresolved requiredOrBonusDesignation instead, pending that future
 * classification. This class is nonetheless fully implemented, validated,
 * and immutable now, so that a future Sprint - once a criterion is actually
 * assigned Bonus status - can construct real instances without any change
 * to this class's shape, exactly the same "declare and validate the
 * structure now, populate it later" discipline Sprint 3 already applied to
 * GateCriticalFailure\Enum\CriticalFailureStatus::Confirmed.
 *
 * Immutable: readonly properties, no setters, `final`. Structurally cannot
 * be constructed in a state Schema §9 forbids (see DomainWeightPlaceholder
 * for the identical rationale).
 */
final class BonusWeightPlaceholder
{
    public function __construct(
        public readonly string $criterionId,
        public readonly DomainId $domainId,
        public readonly ProjectTypeId $projectTypeId,
        public readonly PlaceholderStatus $placeholderStatus,
        public readonly string $openNumericDecisionReference,
        public readonly ?float $value = null,
        public readonly ?string $unit = null,
        public readonly ?string $assignmentReference = null,
    ) {
        if ($placeholderStatus === PlaceholderStatus::Unresolved) {
            if ($value !== null || $unit !== null) {
                throw new WeightPlaceholderIntegrityException(
                    "Bonus Weight Placeholder for criterionId \"{$criterionId}\" (projectTypeId \"{$projectTypeId->value}\") "
                    . 'is Unresolved but has a non-null value or unit, violating Rubric_Configuration_Schema.md §9.'
                );
            }
        } elseif ($assignmentReference === null) {
            throw new WeightPlaceholderIntegrityException(
                "Bonus Weight Placeholder for criterionId \"{$criterionId}\" (projectTypeId \"{$projectTypeId->value}\") "
                . 'is Assigned but has no assignmentReference, violating Rubric_Configuration_Schema.md §9.'
            );
        }
    }
}
