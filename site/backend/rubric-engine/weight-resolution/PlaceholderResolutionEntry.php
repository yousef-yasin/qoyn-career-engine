<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\WeightResolution;

use Qoyn\RubricEngine\Runtime\Enum\DomainId;
use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;
use Qoyn\RubricEngine\WeightingProfile\BonusWeightPlaceholder;
use Qoyn\RubricEngine\WeightingProfile\CriterionWeightPlaceholder;
use Qoyn\RubricEngine\WeightingProfile\DomainWeightPlaceholder;
use Qoyn\RubricEngine\WeightingProfile\OverallWeightPlaceholder;
use Qoyn\RubricEngine\WeightResolution\Enum\PlaceholderKind;
use Qoyn\RubricEngine\WeightResolution\Enum\ResolutionStatus;

/**
 * Sprint 4 Phase 3, responsibility 5 (Resolution diagnostics): one
 * Weight Placeholder Object's resolution status, fully traceable back to
 * the Project Type, Domain, and/or criterion it belongs to, and to the
 * exact Sprint 4 Phase 2 object instance it was inspected from.
 *
 * Never mutates, copies-with-changes, or replaces $sourcePlaceholder - it
 * is the identical instance Sprint 4 Phase 2's WeightingProfileRegistry
 * already loaded, preserved here purely for traceability (QPES v1.0
 * Principle 8.5, §13).
 *
 * Immutable: readonly properties, no setters, `final`.
 */
final class PlaceholderResolutionEntry
{
    /**
     * @param string[] $diagnosticNotes human-readable explanations of every
     *        unresolved dependency this entry's placeholder still has -
     *        empty only when $resolutionStatus is Resolved
     */
    public function __construct(
        public readonly ProjectTypeId $projectTypeId,
        public readonly PlaceholderKind $placeholderKind,
        public readonly ?DomainId $domainId,
        public readonly ?string $criterionId,
        public readonly ResolutionStatus $resolutionStatus,
        public readonly string $openNumericDecisionReference,
        public readonly array $diagnosticNotes,
        public readonly DomainWeightPlaceholder|CriterionWeightPlaceholder|BonusWeightPlaceholder|OverallWeightPlaceholder $sourcePlaceholder,
    ) {
    }
}
