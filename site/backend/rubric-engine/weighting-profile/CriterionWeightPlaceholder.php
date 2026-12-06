<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\WeightingProfile;

use Qoyn\RubricEngine\Runtime\Enum\DomainId;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;
use Qoyn\RubricEngine\WeightingProfile\Enum\PlaceholderStatus;
use Qoyn\RubricEngine\WeightingProfile\Enum\RequiredOrBonusDesignation;
use Qoyn\RubricEngine\WeightingProfile\Exception\WeightPlaceholderIntegrityException;

/**
 * A Weight Placeholder Object (Rubric_Configuration_Schema.md §9) for one
 * criterion's standing within one Project Type's Weighting Profile - Weight
 * Hierarchy Level 3 (QRS v1.0 Chapter 5 §5.1, §5.3). Per QRS §5.0.1's own
 * terminology note, "Weight applies only to Required-criteria structure" -
 * this class represents that Required-criteria Weight slot specifically,
 * distinct from BonusWeightPlaceholder.
 *
 * Created for every non-Gate criterion the governing ProjectTypeModel
 * supports (a `gateCriterion: true` criterion never receives any Weight
 * Placeholder at all, per Schema §9's own Gate Criterion rule). Whether
 * this criterion is ultimately Required or Bonus (QRS §5.7 rule 1, §5.12
 * item 11) is itself an Open Numeric Decision with no source available to
 * this Sprint to resolve - `requiredOrBonusDesignation` is `Unresolved` for
 * every instance this Sprint constructs; see Enum\RequiredOrBonusDesignation.
 *
 * Immutable: readonly properties, no setters, `final`. Structurally cannot
 * be constructed in a state Schema §9 forbids (see DomainWeightPlaceholder
 * for the identical rationale).
 */
final class CriterionWeightPlaceholder
{
    public function __construct(
        public readonly string $criterionId,
        public readonly DomainId $domainId,
        public readonly ProjectTypeId $projectTypeId,
        public readonly RequiredOrBonusDesignation $requiredOrBonusDesignation,
        public readonly PlaceholderStatus $placeholderStatus,
        public readonly string $openNumericDecisionReference,
        public readonly ?float $value = null,
        public readonly ?string $unit = null,
        public readonly ?string $assignmentReference = null,
    ) {
        if ($placeholderStatus === PlaceholderStatus::Unresolved) {
            if ($value !== null || $unit !== null) {
                throw new WeightPlaceholderIntegrityException(
                    "Criterion Weight Placeholder for criterionId \"{$criterionId}\" (projectTypeId \"{$projectTypeId->value}\") "
                    . 'is Unresolved but has a non-null value or unit, violating Rubric_Configuration_Schema.md §9.'
                );
            }
        } elseif ($assignmentReference === null) {
            throw new WeightPlaceholderIntegrityException(
                "Criterion Weight Placeholder for criterionId \"{$criterionId}\" (projectTypeId \"{$projectTypeId->value}\") "
                . 'is Assigned but has no assignmentReference, violating Rubric_Configuration_Schema.md §9.'
            );
        }
    }
}
