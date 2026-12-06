<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Evidence\Exception;

/**
 * Thrown when a Submission (Sprint 3 Phase 2, responsibility 1) cannot be
 * accepted - its declared root path does not exist or is not readable.
 * This is an engine-level defect (QPES v1.0 §9's "Intake Validation... does
 * not judge quality" - it confirms the submission is structurally
 * receivable at all), never a per-criterion evaluation finding.
 */
final class SubmissionNotReadableException extends \RuntimeException
{
}
