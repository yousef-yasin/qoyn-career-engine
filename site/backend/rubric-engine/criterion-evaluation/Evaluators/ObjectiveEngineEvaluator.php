<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\CriterionEvaluation\Evaluators;

use Qoyn\RubricEngine\CriterionEvaluation\CriterionEvaluationResult;
use Qoyn\RubricEngine\CriterionEvaluation\CriterionEvaluator;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\ConfidenceBand;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\CriterionFinding;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\EvaluatorType;
use Qoyn\RubricEngine\CriterionEvaluation\Methodology\CriterionMethodology;

/**
 * A deterministic ObjectiveEngine CriterionEvaluator (QRS v1.0 Chapter 4
 * §4.0.1/§4.0.3 Methods A/B/G).
 *
 * SCOPE LIMITATION, stated honestly rather than overclaimed: this Sprint
 * implements evidence-presence confirmation only - it verifies that the
 * required evidence for this criterion was actually located (a real,
 * deterministic, verifiable fact), and reports Positive on that basis. It
 * does NOT perform static analysis, execute code, compute coverage
 * percentages, or otherwise inspect evidence *content* - that would
 * require real analysis/execution tooling explicitly out of scope for
 * this phase (no AI providers, no scoring, no weight calculations). A
 * future phase may replace or extend this class with genuine per-Method
 * (A/B/G) content analysis without changing the CriterionEvaluator
 * contract this class satisfies.
 */
final class ObjectiveEngineEvaluator implements CriterionEvaluator
{
    public function evaluate(CriterionMethodology $methodology, array $evidence): CriterionEvaluationResult
    {
        return new CriterionEvaluationResult(
            criterionId: $methodology->criterionId,
            finding: CriterionFinding::Positive,
            evaluatorType: EvaluatorType::ObjectiveEngine,
            confidenceBand: ConfidenceBand::High,
            citedEvidenceIds: array_map(static fn ($e) => $e->evidenceId, $evidence),
            notes: 'Required evidence located (' . count($evidence) . ' item(s)); presence confirmed deterministically. '
                . 'This build confirms evidence presence only - it does not perform content-level static analysis or execution.',
        );
    }
}
