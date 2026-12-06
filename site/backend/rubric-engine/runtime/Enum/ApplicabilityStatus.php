<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Runtime\Enum;

/**
 * Closed enumeration of a Domain Object's per-Project-Type applicability
 * status.
 *
 * Per Rubric_Configuration_Schema.md §4. Grounded in the values actually
 * used across reference-data/project-types/*.json (Sprint 1 Phase 5), which
 * to date use only Included and ExcludedInapplicable; ExcludedNegligible is
 * a valid, schema-defined enumeration member not yet exercised by any
 * populated profile.
 */
enum ApplicabilityStatus: string
{
    case Included = 'Included';
    case ExcludedInapplicable = 'ExcludedInapplicable';
    case ExcludedNegligible = 'ExcludedNegligible';
}
