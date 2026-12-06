<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Runtime\Enum;

/**
 * Closed enumeration of a Criterion Object's status field.
 *
 * Per Rubric_Configuration_Schema.md §5. RequiresDesignDecision corresponds
 * to the five Provisional criteria carried forward from QRS v1.0 Chapter 3
 * §3.21 / Chapter 4 §4.0.8 and must be accompanied by a provisionalReference
 * (see Model\CriterionModel).
 */
enum CriterionStatus: string
{
    case Supported = 'Supported';
    case RequiresDesignDecision = 'RequiresDesignDecision';
}
