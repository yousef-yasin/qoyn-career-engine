<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\WeightingProfile\Exception;

/**
 * Thrown when a Weight Placeholder Object would violate
 * Rubric_Configuration_Schema.md §9's own integrity rules (e.g. a non-null
 * `value`/`unit` while `placeholderStatus` is `Unresolved`, or an `Assigned`
 * placeholder missing its `assignmentReference`), or when loaded rubric
 * data would require a placeholder configuration this design forbids (e.g.
 * a Gate Criterion being offered a Weight Placeholder at all, or a
 * Universal-Criteria domain being excluded). This is always an
 * engine-level configuration defect - never a per-Submission finding - and
 * is never thrown as a routine, expected outcome.
 */
final class WeightPlaceholderIntegrityException extends \RuntimeException
{
}
