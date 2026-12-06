<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvidenceTransform\Exception;

/**
 * Thrown when `EvidenceTransformationPipeline` is asked to transform an
 * `EvidenceObject` whose `evidenceType` has no registered
 * `EvidenceTransformerInterface` implementation, per
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §6's Failure
 * Conditions: "An EvidenceType with no registered transformer is a
 * configuration defect (mirrors §2's identical posture for an
 * unregistered provider)."
 *
 * `EvidenceTransformationPipeline::withDefaultTransformers()` registers
 * all six QRS v1.0 Chapter 4 §4.0.2 Evidence Types, so this exception is
 * reachable in practice only via a caller-supplied custom transformer map
 * that omits one - never from the shipped default configuration.
 */
final class UnregisteredEvidenceTypeException extends \RuntimeException
{
}
