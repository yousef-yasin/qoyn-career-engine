<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Runtime\Enum;

/**
 * Closed enumeration of source-classification values used by both
 * Domain Object.groundingSources and Criterion Object.sourceClassification.
 *
 * Per Rubric_Configuration_Schema.md §4, §5. Grounded in the values actually
 * used across reference-data/domains/domains.json and
 * reference-data/criteria/*.json (Sprint 1 Phases 3-4).
 */
enum SourceClassification: string
{
    case ISO = 'ISO';
    case ABET = 'ABET';
    case ACMIEEE = 'ACMIEEE';
    case LiteratureReview = 'LiteratureReview';
    case QOYNDesignDecision = 'QOYNDesignDecision';
}
