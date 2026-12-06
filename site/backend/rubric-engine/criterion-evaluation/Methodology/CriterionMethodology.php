<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\CriterionEvaluation\Methodology;

use Qoyn\RubricEngine\CriterionEvaluation\Enum\ConfidenceBand;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\EvaluationMethod;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\EvaluatorType;
use Qoyn\RubricEngine\Evidence\Enum\EvidenceType;

/**
 * One criterion's complete evaluation methodology, per QRS v1.0 Chapter 4's
 * per-criterion tables (§4.1-§4.20): Evaluator category, Evaluation Method,
 * Expected Confidence band, Escalation Rule, Minimum Evidence Required, its
 * required Evidence Types (composed from Sprint 3 Phase 2's
 * CriterionEvidenceRequirements, not duplicated), and - for Hybrid
 * criteria - its declared sub-parts.
 *
 * This is the Evaluation Methodology Registry entry
 * design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §0.1 anticipated
 * as a necessary, additive data source, joined to Sprint 1/2 data by
 * criterionId. Immutable.
 */
final class CriterionMethodology
{
    /**
     * @param EvidenceType[] $evidenceTypes
     * @param CriterionMethodologySubPart[] $subParts empty unless evaluatorType is Hybrid
     */
    public function __construct(
        public readonly string $criterionId,
        public readonly string $chapter4Reference,
        public readonly EvaluatorType $evaluatorType,
        public readonly EvaluationMethod $evaluationMethod,
        public readonly ConfidenceBand $confidenceBand,
        public readonly string $escalationRule,
        public readonly string $minimumEvidenceRequired,
        public readonly array $evidenceTypes,
        public readonly array $subParts = [],
    ) {
    }
}
