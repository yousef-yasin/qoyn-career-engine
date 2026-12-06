<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvidenceTransform\Exception;

/**
 * Thrown when an `EvidenceObject`'s source artifact exists as a file but
 * its content could not be read, per
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §6's Failure
 * Conditions: "Silently dropping an EvidenceObject because its content is
 * inconvenient to transform... is never permitted - either transform it...
 * or fail loudly; never omit without record."
 *
 * Never thrown for an artifact that is not a real, readable file at all
 * (e.g. the synthetic `.git`-presence marker `SubmissionEvidenceDiscoverer`,
 * Sprint 3 Phase 2, frozen, produces) - that is an expected, structural
 * shape for certain Evidence, not a read failure, and is rendered as a
 * presence marker instead of raising this exception. This exception is
 * reserved for the genuinely unexpected case: a real file that exists but
 * cannot be read (e.g. a permissions or filesystem-level fault).
 */
final class AIEvidenceTransformationException extends \RuntimeException
{
}
