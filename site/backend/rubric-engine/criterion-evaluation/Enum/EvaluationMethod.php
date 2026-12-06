<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\CriterionEvaluation\Enum;

/**
 * The seven reference Evaluation Methods (A-G), per QRS v1.0 Chapter 4
 * §4.0.3. Mirrors taxonomy/evaluation-methods.json (Sprint 1 Phase 2)
 * exactly.
 */
enum EvaluationMethod: string
{
    case A = 'A';
    case B = 'B';
    case C = 'C';
    case D = 'D';
    case E = 'E';
    case F = 'F';
    case G = 'G';
}
