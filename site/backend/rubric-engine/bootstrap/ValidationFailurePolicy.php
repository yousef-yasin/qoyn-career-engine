<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Bootstrap;

/**
 * Configures how RubricBootstrap reacts to a non-passing ValidationResult,
 * per design/Sprint2_Phase1_Core_Engine_Architecture.md §3.
 */
enum ValidationFailurePolicy
{
    /** Any validation violation aborts startup; no runtime is exposed. */
    case Strict;

    /** Validation violations are recorded (retrievable via getLastValidationResult())
     *  but do not prevent the runtime from becoming Ready. */
    case Permissive;
}
