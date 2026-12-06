<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Evidence;

use Qoyn\RubricEngine\Evidence\Association\EvidenceCriterionAssociator;
use Qoyn\RubricEngine\Evidence\Classification\EvidenceClassifierInterface;
use Qoyn\RubricEngine\Evidence\Classification\ExtensionBasedEvidenceClassifier;
use Qoyn\RubricEngine\Evidence\Discovery\SubmissionEvidenceDiscoverer;
use Qoyn\RubricEngine\Evidence\Requirements\CriterionEvidenceRequirements;
use Qoyn\RubricEngine\Runtime\Contract\RubricRepositoryInterface;

/**
 * Concrete implementation of the Evidence Processing Layer (Sprint 3 Phase
 * 2), per the approved
 * design/Sprint3_Phase1_Evaluation_Engine_Architecture.md §2 (Evidence
 * Processing Pipeline).
 *
 * Orchestrates, in strict order, the six responsibilities this phase
 * assigns to the Evidence Processing Layer:
 *   1. Accept a Submission                       -> Submission (given)
 *   2. Discover submitted evidence                -> SubmissionEvidenceDiscoverer
 *   3. Classify evidence by type                  -> EvidenceClassifierInterface
 *   4. Associate evidence with relevant Criterion IDs -> EvidenceCriterionAssociator
 *   5. Build immutable Evidence Objects            -> EvidenceObject
 *   6. Produce an EvidenceCollection               -> EvidenceCollection
 *
 * Contains no evaluation, scoring, pass/fail judgment, weighting, AI
 * provider integration, or feedback generation - only discovery,
 * classification, and structural association, exactly as this phase
 * requires. Deterministic: given the same Submission (same files on disk,
 * unchanged) and the same governing RubricRepositoryInterface, this
 * pipeline always produces an EvidenceCollection with identical content
 * and identical ordering.
 */
final class EvidenceProcessingPipeline
{
    private readonly EvidenceCriterionAssociator $associator;

    public function __construct(
        ?string $referenceDataPath = null,
        private readonly SubmissionEvidenceDiscoverer $discoverer = new SubmissionEvidenceDiscoverer(),
        private readonly EvidenceClassifierInterface $classifier = new ExtensionBasedEvidenceClassifier(),
        ?EvidenceCriterionAssociator $associator = null,
    ) {
        $this->associator = $associator ?? new EvidenceCriterionAssociator(
            new CriterionEvidenceRequirements($referenceDataPath ?? self::defaultReferenceDataPath())
        );
    }

    /**
     * @throws \Qoyn\RubricEngine\Evidence\Exception\SubmissionNotReadableException
     */
    public function process(Submission $submission, RubricRepositoryInterface $rubric): EvidenceCollection
    {
        // Step 1: Accept a Submission - the Submission is taken as given; the
        // discoverer below performs the actual acceptance/intake check
        // (root path exists and is readable) before anything else proceeds.

        // Step 2: Discover submitted evidence.
        $artifacts = $this->discoverer->discover($submission);

        // Determine which criteria are even relevant to this Submission's
        // declared Project Type, via the already-loaded, already-validated
        // RubricRepositoryInterface (Sprint 1/2) - association below is
        // scoped to this set only, never to all 74 criteria blindly.
        $candidateCriteria = array_map(
            static fn ($criterion) => $criterion->criterionId,
            $rubric->getSupportedCriteriaForProjectType($submission->projectTypeId)
        );

        $evidenceObjects = [];
        $unclassified = [];
        $sequence = 0;

        foreach ($artifacts as $artifact) {
            // Step 3: Classify evidence by type.
            $type = $this->classifier->classify($artifact);

            if ($type === null) {
                // Unsupported/unrecognized evidence type: rejected cleanly -
                // excluded from the EvidenceCollection's evidence set, but
                // retained in its unclassified-artifacts record rather than
                // silently vanishing without a trace.
                $unclassified[] = $artifact;
                continue;
            }

            // Step 4: Associate evidence with the relevant Criterion IDs.
            $relatedCriterionIds = $this->associator->associate($type, $candidateCriteria);

            // Step 5: Build an immutable Evidence Object.
            $sequence++;
            $evidenceObjects[] = new EvidenceObject(
                evidenceId: $submission->submissionId . '-evidence-' . $sequence,
                evidenceType: $type,
                sourceArtifact: $artifact,
                description: "Discovered {$type->value} at \"{$artifact->relativePath}\".",
                relatedCriterionIds: $relatedCriterionIds,
            );
        }

        // Step 6: Produce an EvidenceCollection for downstream evaluation.
        return new EvidenceCollection($evidenceObjects, $unclassified);
    }

    private static function defaultReferenceDataPath(): string
    {
        return __DIR__ . '/reference-data/criterion-evidence-requirements.json';
    }
}
