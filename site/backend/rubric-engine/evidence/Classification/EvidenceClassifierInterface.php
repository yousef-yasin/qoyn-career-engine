<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Evidence\Classification;

use Qoyn\RubricEngine\Evidence\Enum\EvidenceType;
use Qoyn\RubricEngine\Evidence\SubmissionArtifact;

/**
 * Sprint 3 Phase 2, responsibility 3: classify one discovered artifact into
 * one of the six QRS v1.0 Chapter 4 §4.0.2 Evidence Types, or recognize
 * that it does not represent usable evidence at all.
 *
 * A conforming implementation classifies only - it never scores, judges
 * pass/fail, or weighs the artifact's content, per this phase's explicit
 * exclusions. Returning null for an artifact is not an error: an
 * unrecognized file (a binary asset, an unknown extension, IDE metadata,
 * etc.) is routinely and cleanly excluded from evidence, never a defect to
 * throw over (see EvidenceCollection::getUnclassifiedArtifacts()).
 */
interface EvidenceClassifierInterface
{
    public function classify(SubmissionArtifact $artifact): ?EvidenceType;
}
