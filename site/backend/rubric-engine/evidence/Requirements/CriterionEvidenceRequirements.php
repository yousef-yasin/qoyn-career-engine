<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Evidence\Requirements;

use Qoyn\RubricEngine\Evidence\Enum\EvidenceType;

/**
 * Loads and exposes the criterionId -> required EvidenceType[] mapping
 * from evidence/reference-data/criterion-evidence-requirements.json
 * (Sprint 3 Phase 2), sourced from QRS v1.0 Chapter 4's per-criterion
 * Required Evidence descriptions.
 *
 * This is deliberately narrower than the full "Evaluation Methodology
 * Registry" design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §0.1
 * anticipates: it captures only the evidence-type fact needed for
 * Association (responsibility 4), never Evaluator type, Evaluation
 * Method, Confidence band, or Escalation Rule - those remain Criterion
 * Evaluation's responsibility, explicitly out of scope for this phase.
 *
 * Read-only after construction; the loaded mapping is immutable for the
 * lifetime of an instance.
 */
final class CriterionEvidenceRequirements
{
    /** @var array<string, EvidenceType[]> */
    private readonly array $requiredTypesByCriterion;

    public function __construct(string $referenceDataPath)
    {
        if (!is_file($referenceDataPath)) {
            throw new \RuntimeException("Criterion evidence requirements file not found at \"{$referenceDataPath}\".");
        }

        $raw = file_get_contents($referenceDataPath);
        if ($raw === false) {
            throw new \RuntimeException("Failed to read criterion evidence requirements file at \"{$referenceDataPath}\".");
        }

        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $entries = $decoded['criteria'] ?? [];

        $map = [];
        foreach ($entries as $entry) {
            $criterionId = $entry['criterionId'];
            $types = [];
            foreach ($entry['evidenceTypes'] as $typeValue) {
                $type = EvidenceType::tryFrom($typeValue);
                if ($type !== null) {
                    $types[] = $type;
                }
            }
            $map[$criterionId] = $types;
        }

        $this->requiredTypesByCriterion = $map;
    }

    /**
     * @return EvidenceType[]
     */
    public function getRequiredEvidenceTypes(string $criterionId): array
    {
        return $this->requiredTypesByCriterion[$criterionId] ?? [];
    }

    /**
     * @return string[] criterionId values whose required Evidence Types include $type
     */
    public function getCriterionIdsRequiring(EvidenceType $type): array
    {
        $matches = [];
        foreach ($this->requiredTypesByCriterion as $criterionId => $types) {
            if (in_array($type, $types, true)) {
                $matches[] = $criterionId;
            }
        }

        return $matches;
    }

    public function getCriterionCount(): int
    {
        return count($this->requiredTypesByCriterion);
    }
}
