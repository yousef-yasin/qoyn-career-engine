<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\CriterionEvaluation\Methodology;

use Qoyn\RubricEngine\CriterionEvaluation\Enum\ConfidenceBand;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\EvaluationMethod;
use Qoyn\RubricEngine\CriterionEvaluation\Enum\EvaluatorType;
use Qoyn\RubricEngine\CriterionEvaluation\Exception\CriterionMethodologyNotFoundException;
use Qoyn\RubricEngine\Evidence\Requirements\CriterionEvidenceRequirements;

/**
 * Sprint 3 Phase 3, responsibility 4 (EvaluationMethodologyRegistry
 * integration): loads
 * criterion-evaluation/reference-data/criterion-evaluation-methodology.json
 * (Evaluator/Method/Confidence/Escalation/MinimumEvidence, sourced from
 * QRS v1.0 Chapter 4) and composes it with Sprint 3 Phase 2's
 * CriterionEvidenceRequirements (Evidence Types, sourced from the same
 * QRS Chapter 4 tables but already built and owned by the Evidence Layer -
 * reused here, never re-derived or duplicated) into one complete
 * CriterionMethodology per criterionId.
 *
 * This is the concrete realization of the "Evaluation Methodology
 * Registry" design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §0.1
 * named as necessary, additive, new data - built now, in this phase, as
 * that document's own open-items list anticipated.
 *
 * Read-only after construction.
 */
final class EvaluationMethodologyRegistry
{
    /** @var array<string, CriterionMethodology> */
    private readonly array $methodologyByCriterion;

    public function __construct(string $methodologyReferenceDataPath, CriterionEvidenceRequirements $evidenceRequirements)
    {
        if (!is_file($methodologyReferenceDataPath)) {
            throw new \RuntimeException("Criterion evaluation methodology file not found at \"{$methodologyReferenceDataPath}\".");
        }

        $raw = file_get_contents($methodologyReferenceDataPath);
        if ($raw === false) {
            throw new \RuntimeException("Failed to read criterion evaluation methodology file at \"{$methodologyReferenceDataPath}\".");
        }

        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $entries = $decoded['criteria'] ?? [];

        $map = [];
        foreach ($entries as $entry) {
            $criterionId = $entry['criterionId'];

            $subParts = [];
            foreach ($entry['subParts'] ?? [] as $sp) {
                $subParts[] = new CriterionMethodologySubPart(
                    subPartId: $sp['subPartId'],
                    evaluatorType: EvaluatorType::from($sp['evaluatorType']),
                    confidenceBand: ConfidenceBand::from($sp['confidenceBand']),
                );
            }

            $map[$criterionId] = new CriterionMethodology(
                criterionId: $criterionId,
                chapter4Reference: $entry['chapter4Reference'],
                evaluatorType: EvaluatorType::from($entry['evaluatorType']),
                evaluationMethod: EvaluationMethod::from($entry['evaluationMethod']),
                confidenceBand: ConfidenceBand::from($entry['confidenceBand']),
                escalationRule: $entry['escalationRule'],
                minimumEvidenceRequired: $entry['minimumEvidenceRequired'],
                evidenceTypes: $evidenceRequirements->getRequiredEvidenceTypes($criterionId),
                subParts: $subParts,
            );
        }

        $this->methodologyByCriterion = $map;
    }

    /**
     * @throws CriterionMethodologyNotFoundException if no methodology is registered for $criterionId
     */
    public function getMethodology(string $criterionId): CriterionMethodology
    {
        return $this->methodologyByCriterion[$criterionId]
            ?? throw new CriterionMethodologyNotFoundException(
                "No evaluation methodology is registered for criterionId \"{$criterionId}\"."
            );
    }

    public function hasMethodology(string $criterionId): bool
    {
        return isset($this->methodologyByCriterion[$criterionId]);
    }

    public function getCriterionCount(): int
    {
        return count($this->methodologyByCriterion);
    }
}
