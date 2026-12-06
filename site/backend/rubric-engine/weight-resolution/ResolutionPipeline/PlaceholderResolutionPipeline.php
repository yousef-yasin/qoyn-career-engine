<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\WeightResolution\ResolutionPipeline;

use Qoyn\RubricEngine\WeightingProfile\BonusWeightPlaceholder;
use Qoyn\RubricEngine\WeightingProfile\CriterionWeightPlaceholder;
use Qoyn\RubricEngine\WeightingProfile\DomainWeightPlaceholder;
use Qoyn\RubricEngine\WeightingProfile\Enum\PlaceholderStatus;
use Qoyn\RubricEngine\WeightingProfile\Enum\RequiredOrBonusDesignation;
use Qoyn\RubricEngine\WeightingProfile\OverallWeightPlaceholder;
use Qoyn\RubricEngine\WeightingProfile\WeightingProfile;
use Qoyn\RubricEngine\WeightResolution\Enum\PlaceholderKind;
use Qoyn\RubricEngine\WeightResolution\Enum\ResolutionStatus;
use Qoyn\RubricEngine\WeightResolution\PlaceholderResolutionEntry;

/**
 * Sprint 4 Phase 3, responsibility 3 (Placeholder Resolution Pipeline): for
 * one WeightingProfile (Sprint 4 Phase 2), inspect every Weight Placeholder
 * Object it holds - Domain, Criterion, Bonus, Overall - and classify each
 * into a PlaceholderResolutionEntry, per the approved
 * design/Sprint4_Phase1_Weighting_Architecture.md.
 *
 * This pipeline never assigns a value, never mutates a placeholder, and
 * never invents a Required/Bonus classification - it only reads the
 * `placeholderStatus` (and, for criteria, `requiredOrBonusDesignation`)
 * each placeholder already carries and reports on it. Deterministic: the
 * same WeightingProfile always produces the same ordered list of entries,
 * since it holds no mutable state of its own and iterates the profile's
 * own arrays in their given order.
 */
final class PlaceholderResolutionPipeline
{
    private const CRITERION_DESIGNATION_UNRESOLVED_NOTE = 'Required/Bonus classification is Unresolved '
        . '(QRS v1.0 Chapter 5 §5.12 item 11) - a prerequisite dependency for assigning this criterion\'s own Weight value.';

    /**
     * @return PlaceholderResolutionEntry[]
     */
    public function resolve(WeightingProfile $profile): array
    {
        $entries = [];

        foreach ($profile->domainWeightPlaceholders as $placeholder) {
            $entries[] = $this->fromDomainPlaceholder($placeholder);
        }

        foreach ($profile->criterionWeightPlaceholders as $placeholder) {
            $entries[] = $this->fromCriterionPlaceholder($placeholder);
        }

        foreach ($profile->bonusWeightPlaceholders as $placeholder) {
            $entries[] = $this->fromBonusPlaceholder($placeholder);
        }

        $entries[] = $this->fromOverallPlaceholder($profile->overallWeightPlaceholder);

        return $entries;
    }

    private function fromDomainPlaceholder(DomainWeightPlaceholder $placeholder): PlaceholderResolutionEntry
    {
        $status = $this->statusFrom($placeholder->placeholderStatus);
        $notes = $status === ResolutionStatus::Unresolved
            ? ["Domain Weight value is Unresolved ({$placeholder->openNumericDecisionReference})."]
            : [];

        return new PlaceholderResolutionEntry(
            projectTypeId: $placeholder->projectTypeId,
            placeholderKind: PlaceholderKind::Domain,
            domainId: $placeholder->domainId,
            criterionId: null,
            resolutionStatus: $status,
            openNumericDecisionReference: $placeholder->openNumericDecisionReference,
            diagnosticNotes: $notes,
            sourcePlaceholder: $placeholder,
        );
    }

    private function fromCriterionPlaceholder(CriterionWeightPlaceholder $placeholder): PlaceholderResolutionEntry
    {
        $valueResolved = $placeholder->placeholderStatus === PlaceholderStatus::Assigned;
        $designationResolved = $placeholder->requiredOrBonusDesignation !== RequiredOrBonusDesignation::Unresolved;

        $notes = [];
        if (!$designationResolved) {
            $notes[] = self::CRITERION_DESIGNATION_UNRESOLVED_NOTE;
        }
        if (!$valueResolved) {
            $notes[] = "Criterion Weight value is Unresolved ({$placeholder->openNumericDecisionReference}).";
        }

        $status = ($valueResolved && $designationResolved) ? ResolutionStatus::Resolved : ResolutionStatus::Unresolved;

        return new PlaceholderResolutionEntry(
            projectTypeId: $placeholder->projectTypeId,
            placeholderKind: PlaceholderKind::Criterion,
            domainId: $placeholder->domainId,
            criterionId: $placeholder->criterionId,
            resolutionStatus: $status,
            openNumericDecisionReference: $placeholder->openNumericDecisionReference,
            diagnosticNotes: $notes,
            sourcePlaceholder: $placeholder,
        );
    }

    private function fromBonusPlaceholder(BonusWeightPlaceholder $placeholder): PlaceholderResolutionEntry
    {
        $status = $this->statusFrom($placeholder->placeholderStatus);
        $notes = $status === ResolutionStatus::Unresolved
            ? ["Bonus contribution value is Unresolved ({$placeholder->openNumericDecisionReference})."]
            : [];

        return new PlaceholderResolutionEntry(
            projectTypeId: $placeholder->projectTypeId,
            placeholderKind: PlaceholderKind::Bonus,
            domainId: $placeholder->domainId,
            criterionId: $placeholder->criterionId,
            resolutionStatus: $status,
            openNumericDecisionReference: $placeholder->openNumericDecisionReference,
            diagnosticNotes: $notes,
            sourcePlaceholder: $placeholder,
        );
    }

    private function fromOverallPlaceholder(OverallWeightPlaceholder $placeholder): PlaceholderResolutionEntry
    {
        $status = $this->statusFrom($placeholder->placeholderStatus);
        $notes = $status === ResolutionStatus::Unresolved
            ? ["Overall aggregate value is Unresolved ({$placeholder->openNumericDecisionReference})."]
            : [];

        return new PlaceholderResolutionEntry(
            projectTypeId: $placeholder->projectTypeId,
            placeholderKind: PlaceholderKind::Overall,
            domainId: null,
            criterionId: null,
            resolutionStatus: $status,
            openNumericDecisionReference: $placeholder->openNumericDecisionReference,
            diagnosticNotes: $notes,
            sourcePlaceholder: $placeholder,
        );
    }

    private function statusFrom(PlaceholderStatus $placeholderStatus): ResolutionStatus
    {
        return $placeholderStatus === PlaceholderStatus::Assigned
            ? ResolutionStatus::Resolved
            : ResolutionStatus::Unresolved;
    }
}
