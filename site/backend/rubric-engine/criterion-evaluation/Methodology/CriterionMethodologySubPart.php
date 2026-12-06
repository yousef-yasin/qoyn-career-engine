<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\CriterionEvaluation\Methodology;

use Qoyn\RubricEngine\CriterionEvaluation\Enum\ConfidenceBand;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\EvaluatorType;

/**
 * One sub-part of a Hybrid criterion's methodology, per
 * Rubric_Configuration_Schema.md §7's Sub-Part Object. Immutable.
 */
final class CriterionMethodologySubPart
{
    public function __construct(
        public readonly string $subPartId,
        public readonly EvaluatorType $evaluatorType,
        public readonly ConfidenceBand $confidenceBand,
    ) {
    }
}
