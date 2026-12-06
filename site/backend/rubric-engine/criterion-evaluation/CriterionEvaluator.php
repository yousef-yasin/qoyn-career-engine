<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\CriterionEvaluation;

use Qoyn\RubricEngine\CriterionEvaluation\Methodology\CriterionMethodology;
use Qoyn\RubricEngine\Evidence\EvidenceObject;

/**
 * Sprint 3 Phase 3, responsibility 1: the contract every Evaluator
 * category strategy conforms to - the concrete realization of
 * design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §3's
 * "EvaluatorStrategyInterface-style contract" and §10's Extension Point
 * framing, now given a fixed name and shape.
 *
 * A conforming implementation receives exactly one criterion's already-
 * filtered, already-evidence-floor-checked Evidence Items and its
 * methodology, and returns exactly one CriterionEvaluationResult scoped to
 * that criterion alone - never a holistic judgment across criteria, per
 * QPES v1.0 Principle 8.1. It performs no Domain Aggregation, no
 * weighting, no scoring, no Gate/Critical-Failure logic, and no feedback
 * generation - all reserved for later phases.
 */
interface CriterionEvaluator
{
    /**
     * @param EvidenceObject[] $evidence already filtered to this criterion's
     *        declared required Evidence Types, and already confirmed
     *        non-empty by the caller (CriterionEvaluationEngine)
     */
    public function evaluate(CriterionMethodology $methodology, array $evidence): CriterionEvaluationResult;
}
