<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\WeightingProfile;

use Qoyn\RubricEngine\Runtime\Enum\DomainId;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;
use Qoyn\RubricEngine\WeightingProfile\Enum\PlaceholderStatus;
use Qoyn\RubricEngine\WeightingProfile\Exception\WeightPlaceholderIntegrityException;

/**
 * A Weight Placeholder Object (Rubric_Configuration_Schema.md §9) for one
 * Domain's standing within one Project Type's Weighting Profile - Weight
 * Hierarchy Level 2 (QRS v1.0 Chapter 5 §5.1).
 *
 * Exists only for a Domain the governing ProjectTypeModel marks `Included`
 * (Sprint 1, frozen `applicabilityStatus`) - an `Excluded*` Domain
 * deliberately receives no DomainWeightPlaceholder at all
 * (design/Sprint4_Phase1_Weighting_Architecture.md §2's own "QOYN Design
 * Decision": a placeholder implies a future numeric value will eventually
 * occupy it, whereas an excluded Domain's standing is categorically
 * zero-and-permanent for that Project Type). The reason for an exclusion is
 * never duplicated here - consult the governing ProjectTypeModel's own
 * `applicabilityStatus`/`applicabilityJustification` (Sprint 1, frozen)
 * directly.
 *
 * Immutable: readonly properties, no setters, `final`. Structurally cannot
 * be constructed in a state Schema §9 forbids: `value`/`unit` must be null
 * while `placeholderStatus` is `Unresolved`, and `assignmentReference` must
 * be present once `placeholderStatus` is `Assigned` - enforced in the
 * constructor, not by a runtime convention.
 */
final class DomainWeightPlaceholder
{
    public function __construct(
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
                    "Domain Weight Placeholder for domainId \"{$domainId->value}\" (projectTypeId \"{$projectTypeId->value}\") "
                    . 'is Unresolved but has a non-null value or unit, violating Rubric_Configuration_Schema.md §9.'
                );
            }
        } elseif ($assignmentReference === null) {
            throw new WeightPlaceholderIntegrityException(
                "Domain Weight Placeholder for domainId \"{$domainId->value}\" (projectTypeId \"{$projectTypeId->value}\") "
                . 'is Assigned but has no assignmentReference, violating Rubric_Configuration_Schema.md §9.'
            );
        }
    }
}
