<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AggregationEngine\Exception;

/**
 * Thrown when a given DomainEvaluationResult (Sprint 3 Phase 4) references
 * a Domain or criterion that the given WeightResolutionResult (Sprint 4
 * Phase 3) has no corresponding placeholder-resolution entry for - meaning
 * the two inputs do not describe the same Project Type / Rubric, or one of
 * them is otherwise internally inconsistent. This is always an
 * engine-level defect - never a per-Submission finding - since a Gate
 * Criterion's own, legitimate absence from the Weighting Profile (Schema
 * §9's Gate Criterion rule) is handled separately and never raises this
 * exception.
 */
final class AggregationDependencyMismatchException extends \RuntimeException
{
}
