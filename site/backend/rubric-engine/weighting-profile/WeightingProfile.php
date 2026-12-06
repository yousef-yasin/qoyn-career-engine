<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\WeightingProfile;

use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;

/**
 * One Project Type's complete, loaded set of Weight Placeholder Objects -
 * "a Project-Type Weighting Profile" per QRS v1.0 Chapter 5 §5.1 Level 1 -
 * as populated by WeightingProfileRegistry (Sprint 4 Phase 2).
 *
 * This is deliberately narrower than
 * design/Sprint4_Phase1_Weighting_Architecture.md §1's own "Weighting
 * Profile" concept: that document's Weight Resolution Pipeline (§1) also
 * performs Domain/Criterion *resolution* (Included-vs-Excluded branching
 * already reflected here via which Domains are represented; Required-vs-
 * Bonus branching NOT yet performed, since no source assigns it - see
 * CriterionWeightPlaceholder). This class is the loaded, not-yet-resolved
 * data this Sprint is scoped to produce; a later Sprint's resolution
 * engines (§2 Domain Weight Resolution, §3 Criterion Weight Resolution)
 * consume it as their own input, exactly as Sprint 3 Phase 3's
 * EvaluationMethodologyRegistry became Sprint 3 Phase 3's own consumed
 * input rather than a finished evaluation.
 *
 * Sub-Part Weight Placeholders (Weight Hierarchy Level 4, Hybrid criteria)
 * are not represented here - out of scope for this phase, deferred to a
 * future Sprint 4 phase exactly as "Implement ONLY" scoped this one.
 *
 * Immutable: readonly properties, no setters, `final`, built once and in
 * full by WeightingProfileLoadingPipeline.
 */
final class WeightingProfile
{
    /**
     * @param DomainWeightPlaceholder[] $domainWeightPlaceholders one per
     *        Domain the governing ProjectTypeModel marks `Included`; an
     *        `Excluded*` Domain is intentionally absent here - consult
     *        ProjectTypeModel::$applicabilityStatus/$applicabilityJustification
     *        (Sprint 1, frozen) directly for why
     * @param CriterionWeightPlaceholder[] $criterionWeightPlaceholders one
     *        per non-Gate criterion the governing ProjectTypeModel supports
     * @param BonusWeightPlaceholder[] $bonusWeightPlaceholders always empty
     *        in this build - see BonusWeightPlaceholder's own docblock
     */
    public function __construct(
        public readonly ProjectTypeId $projectTypeId,
        public readonly array $domainWeightPlaceholders,
        public readonly array $criterionWeightPlaceholders,
        public readonly array $bonusWeightPlaceholders,
        public readonly OverallWeightPlaceholder $overallWeightPlaceholder,
    ) {
    }
}
