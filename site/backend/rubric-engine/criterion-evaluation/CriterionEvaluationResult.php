<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\CriterionEvaluation;

use Qoyn\RubricEngine\CriterionEvaluation\Enum\ConfidenceBand;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\CriterionFinding;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\EvaluatorType;

/**
 * Sprint 3 Phase 3, responsibility 3: the sole output shape of the
 * Criterion Evaluation Engine - "the Criterion Outcome" per
 * design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §3, now given a
 * concrete name and shape.
 *
 * Carries a qualitative finding (never a numeric score), the Evidence
 * actually cited, which Evaluator category produced it, a declared
 * Confidence band, and - where applicable - why it could not be more
 * fully resolved. Contains no weight, no aggregation contribution, no
 * Gate/Critical-Failure/Bonus determination, and no feedback text - all
 * explicitly out of scope for this phase.
 *
 * Immutable: readonly properties, no setters, `final`.
 */
final class CriterionEvaluationResult
{
    /**
     * @param string[] $citedEvidenceIds EvidenceObject::$evidenceId values actually relied upon
     */
    public function __construct(
        public readonly string $criterionId,
        public readonly CriterionFinding $finding,
        public readonly EvaluatorType $evaluatorType,
        public readonly ConfidenceBand $confidenceBand,
        public readonly array $citedEvidenceIds,
        public readonly string $notes,
        public readonly ?string $notEvaluableReason = null,
    ) {
    }
}
