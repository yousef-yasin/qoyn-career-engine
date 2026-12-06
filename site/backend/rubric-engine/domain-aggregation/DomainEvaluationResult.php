<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\DomainAggregation;

use Qoyn\RubricEngine\CriterionEvaluation\CriterionEvaluationResult;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\CriterionFinding;
use Qoyn\RubricEngine\Runtime\Enum\DomainId;

/**
 * Sprint 3 Phase 4, responsibility 3: one Domain's aggregated outcome, per
 * design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §4 (Domain
 * Aggregation Pipeline) - a purely structural, qualitative combination.
 *
 * Reuses CriterionEvaluation\Enum\CriterionFinding (Sprint 3 Phase 3) for
 * its own domain-level finding rather than introducing a parallel
 * vocabulary - a domain-level finding is the same category of qualitative
 * judgment as a criterion-level one, only aggregated up.
 *
 * Preserves every contributing CriterionEvaluationResult in full (never
 * summarized away, never re-derived) - this class holds no numeric score,
 * weight, percentage, Gate/Critical-Failure determination, or feedback
 * text, all explicitly out of scope for this phase and reserved for later
 * ones. The eventual combined numeric figure QRS v1.0 Chapter 5 §5.10 step
 * 6 describes remains an unresolved, not-yet-introduced concept here,
 * exactly as design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §4
 * anticipated ("this design stops exactly at the point... a 'combination
 * mechanism' Chapter 6 must define").
 *
 * Immutable: readonly properties, no setters, `final`.
 */
final class DomainEvaluationResult
{
    /**
     * @param CriterionEvaluationResult[] $criterionResults every
     *        CriterionEvaluationResult belonging to this Domain, preserved
     *        in full and in the order they were supplied
     */
    public function __construct(
        public readonly DomainId $domainId,
        public readonly CriterionFinding $finding,
        public readonly array $criterionResults,
    ) {
    }
}
