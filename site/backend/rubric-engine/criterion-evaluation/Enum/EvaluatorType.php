<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\CriterionEvaluation\Enum;

/**
 * The four Evaluator categories, per QRS v1.0 Chapter 4 §4.0.1 and
 * Rubric_Configuration_Schema.md §7. Mirrors taxonomy/evaluator-types.json
 * (Sprint 1 Phase 2) exactly, the same compiled-enum pattern Sprint 1
 * Phase 7 used for DomainId/ProjectTypeId and Sprint 3 Phase 2 used for
 * EvidenceType.
 */
enum EvaluatorType: string
{
    case ObjectiveEngine = 'ObjectiveEngine';
    case AIEvaluator = 'AIEvaluator';
    case HumanReviewer = 'HumanReviewer';
    case Hybrid = 'Hybrid';
}
