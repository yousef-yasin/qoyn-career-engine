<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Evidence;

use Qoyn\RubricEngine\Runtime\Enum\ProjectTypeId;

/**
 * A minimal representation of "a project artifact... provided by a student
 * for evaluation" (QPES v1.0 §5, Terminology: Submission), scoped to
 * exactly what the Evidence Processing Layer needs to accept one (Sprint 3
 * Phase 2, responsibility 1).
 *
 * Sprint 3 Phase 1 (design/Sprint3_Phase1_Evaluation_Engine_Architecture.md
 * §0.1's open items) explicitly flagged the Submission concept as
 * unspecified, deferred to whichever phase first needed it. This is that
 * phase; the shape here is deliberately minimal - a stable identifier, the
 * declared Project Type (used to scope which criteria are even relevant,
 * via RubricRepositoryInterface, Sprint 1/2), and a filesystem root under
 * which the submitted artifact(s) live. It does not model review status,
 * ownership, coins, phases, or any other concept belonging to the wider
 * QOYN platform - only what evaluation needs.
 *
 * Immutable: readonly properties, no setters, `final`.
 */
final class Submission
{
    public function __construct(
        public readonly string $submissionId,
        public readonly ProjectTypeId $projectTypeId,
        public readonly string $rootPath,
    ) {
    }
}
