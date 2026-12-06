<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Feedback;

use Qoyn\RubricEngine\CriterionEvaluation\CriterionEvaluationResult;
use Qoyn\RubricEngine\Feedback\Enum\FeedbackCategory;

/**
 * Sprint 3 Phase 6, responsibility 2: one criterion's structured feedback
 * item, per design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §8
 * (Feedback Generation) - "strictly a presentation/synthesis layer over
 * already-produced content, never a new evaluative stage."
 *
 * Carries no new judgment and no synthesized prose: $notes is copied
 * verbatim from the source CriterionEvaluationResult's own notes, never
 * rewritten or expanded, and $sourceResult retains the complete original
 * object for full traceability - the same object instance Sprint 3 Phase
 * 3 produced, not a copy. $citedEvidenceIds is likewise copied unchanged
 * from the source result, preserving supporting evidence references.
 *
 * Immutable: readonly properties, no setters, `final`.
 */
final class CriterionFeedback
{
    /**
     * @param string[] $citedEvidenceIds copied unchanged from the source CriterionEvaluationResult
     */
    public function __construct(
        public readonly string $criterionId,
        public readonly FeedbackCategory $category,
        public readonly array $citedEvidenceIds,
        public readonly string $notes,
        public readonly CriterionEvaluationResult $sourceResult,
    ) {
    }
}
