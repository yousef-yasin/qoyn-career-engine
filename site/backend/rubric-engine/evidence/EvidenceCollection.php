<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Evidence;

use Qoyn\RubricEngine\Evidence\Enum\EvidenceType;

/**
 * The Evidence Processing Layer's output (Sprint 3 Phase 2, responsibility
 * 6): an immutable set of EvidenceObject instances for one Submission,
 * indexed for the queries downstream evaluation (not implemented in this
 * phase) will need - by criterionId and by EvidenceType.
 *
 * Immutable: built once, in full, at construction; no add/remove method
 * exists anywhere on this class. Deterministic: for the same input
 * EvidenceObject[] (already produced deterministically by the pipeline's
 * upstream, path-sorted discovery step), every index built here is a pure
 * function of that input - two collections built from identical evidence
 * always expose identical query results.
 *
 * Also retains the list of discovered-but-unclassified artifacts (ignored,
 * not converted into Evidence) for transparency - "unsupported evidence
 * types are rejected cleanly" (Sprint 3 Phase 2 verification requirement)
 * means excluded without crashing and without silently vanishing from the
 * record, not merely discarded without a trace.
 */
final class EvidenceCollection
{
    /** @var EvidenceObject[] */
    private readonly array $evidence;

    /** @var array<string, EvidenceObject[]> keyed by criterionId */
    private readonly array $byCriterionId;

    /** @var array<string, EvidenceObject[]> keyed by EvidenceType::value */
    private readonly array $byEvidenceType;

    /**
     * @param EvidenceObject[] $evidence
     * @param SubmissionArtifact[] $unclassifiedArtifacts artifacts discovered
     *        but not recognized as any of the six Evidence Types
     */
    public function __construct(
        array $evidence,
        private readonly array $unclassifiedArtifacts = [],
    ) {
        $this->evidence = $evidence;

        $byCriterionId = [];
        $byEvidenceType = [];
        foreach ($evidence as $item) {
            foreach ($item->relatedCriterionIds as $criterionId) {
                $byCriterionId[$criterionId][] = $item;
            }
            $byEvidenceType[$item->evidenceType->value][] = $item;
        }
        $this->byCriterionId = $byCriterionId;
        $this->byEvidenceType = $byEvidenceType;
    }

    /**
     * @return EvidenceObject[]
     */
    public function getAll(): array
    {
        return $this->evidence;
    }

    /**
     * @return EvidenceObject[]
     */
    public function getForCriterion(string $criterionId): array
    {
        return $this->byCriterionId[$criterionId] ?? [];
    }

    /**
     * @return EvidenceObject[]
     */
    public function getByType(EvidenceType $type): array
    {
        return $this->byEvidenceType[$type->value] ?? [];
    }

    public function count(): int
    {
        return count($this->evidence);
    }

    /**
     * @return SubmissionArtifact[] artifacts discovered but excluded because
     *         they did not classify as any of the six known Evidence Types
     */
    public function getUnclassifiedArtifacts(): array
    {
        return $this->unclassifiedArtifacts;
    }
}
