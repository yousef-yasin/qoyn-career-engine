<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\CriterionEvaluation\Enum;

/**
 * The four Confidence bands, per QRS v1.0 Chapter 4 §4.0.4 and
 * Rubric_Configuration_Schema.md §8. Mirrors taxonomy/confidence-bands.json
 * (Sprint 1 Phase 2) exactly.
 */
enum ConfidenceBand: string
{
    case High = 'High';
    case Moderate = 'Moderate';
    case NotApplicable = 'NotApplicable';
    case Blended = 'Blended';
}
