<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Feedback;

use Qoyn\RubricEngine\CriterionEvaluation\Enum\CriterionFinding;
use Qoyn\RubricEngine\Runtime\Enum\DomainId;

/**
 * Sprint 3 Phase 6, responsibility 3: one Domain's structured feedback,
 * per design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §8.
 *
 * $domainFinding is copied unchanged from the source
 * DomainAggregation\DomainEvaluationResult (Sprint 3 Phase 4) - this class
 * introduces no new domain-level judgment of its own, only groups and
 * presents the CriterionFeedback items already derived from that Domain's
 * preserved CriterionEvaluationResults.
 *
 * Immutable: readonly properties, no setters, `final`.
 */
final class DomainFeedback
{
    /**
     * @param CriterionFeedback[] $criterionFeedback every criterion belonging to this Domain
     */
    public function __construct(
        public readonly DomainId $domainId,
        public readonly CriterionFinding $domainFinding,
        public readonly array $criterionFeedback,
    ) {
    }
}
