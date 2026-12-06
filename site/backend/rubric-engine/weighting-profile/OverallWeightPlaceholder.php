<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\WeightingProfile;

use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;
use Qoyn\RubricEngine\WeightingProfile\Enum\PlaceholderStatus;
use Qoyn\RubricEngine\WeightingProfile\Exception\WeightPlaceholderIntegrityException;

/**
 * A Weight Placeholder Object (Rubric_Configuration_Schema.md §9) for the
 * single, whole-Project-Type overall aggregate QRS v1.0 Chapter 5 §5.10's
 * "Aggregation outputs" clarification requires: "both domain-level outcomes
 * and a single overall aggregate are produced - one is never a replacement
 * for the other." This placeholder reserves that single overall figure's
 * eventual numeric form (QRS §5.12 items 8 and 17), scoped to one
 * ProjectTypeId only - not to any Domain or criterion.
 *
 * Exactly one instance exists per Project Type's WeightingProfile.
 *
 * Immutable: readonly properties, no setters, `final`. Structurally cannot
 * be constructed in a state Schema §9 forbids (see DomainWeightPlaceholder
 * for the identical rationale).
 */
final class OverallWeightPlaceholder
{
    public function __construct(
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
                    "Overall Weight Placeholder for projectTypeId \"{$projectTypeId->value}\" "
                    . 'is Unresolved but has a non-null value or unit, violating Rubric_Configuration_Schema.md §9.'
                );
            }
        } elseif ($assignmentReference === null) {
            throw new WeightPlaceholderIntegrityException(
                "Overall Weight Placeholder for projectTypeId \"{$projectTypeId->value}\" "
                . 'is Assigned but has no assignmentReference, violating Rubric_Configuration_Schema.md §9.'
            );
        }
    }
}
