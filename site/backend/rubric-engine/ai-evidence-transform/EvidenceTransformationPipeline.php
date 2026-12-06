<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvidenceTransform;

use Qoyn\RubricEngine\AIEvidenceTransform\Exception\UnregisteredEvidenceTypeException;
use Qoyn\RubricEngine\AIEvidenceTransform\Transformer\BehavioralExecutionEvidenceTransformer;
use Qoyn\RubricEngine\AIEvidenceTransform\Transformer\ComparativeBenchmarkEvidenceTransformer;
use Qoyn\RubricEngine\AIEvidenceTransform\Transformer\DocumentaryEvidenceTransformer;
use Qoyn\RubricEngine\AIEvidenceTransform\Transformer\HumanObservedEvidenceTransformer;
use Qoyn\RubricEngine\AIEvidenceTransform\Transformer\ProcessProvenanceEvidenceTransformer;
use Qoyn\RubricEngine\AIEvidenceTransform\Transformer\StructuralEvidenceTransformer;
use Qoyn\RubricEngine\AIProvider\AITransformedEvidenceItem;
use Qoyn\RubricEngine\Evidence\Enum\EvidenceType;
use Qoyn\RubricEngine\Evidence\EvidenceObject;

/**
 * Concrete implementation of the Evidence-to-AI Transformation Pipeline
 * (Sprint 5 Phase 4), per the approved
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §6's Internal
 * Lifecycle: "For each given EvidenceObject, dispatch to the transformer
 * matching its evidenceType."
 *
 * Unlike the AI Provider Registry and AI Evaluator Registry (Sprint 5
 * Phases 2-3, both empty by design pending a real provider), this
 * pipeline's default configuration
 * (`withDefaultTransformers()`) is fully populated and fully functional:
 * transformation is pure, local, deterministic data rendering that never
 * contacts any AI provider, so there is no reason to withhold a real
 * implementation the way there is for provider bindings.
 *
 * Never re-fetches evidence, never accesses the Submission beyond the
 * `EvidenceObject[]` it is given, per QPES v1.0 Principle 8.1. Never
 * silently drops an `EvidenceObject` - an unregistered `EvidenceType`
 * throws (a configuration defect), and each transformer either renders
 * real content or throws (never a silent omission), per §6's own Failure
 * Conditions.
 *
 * Deterministic: the same `EvidenceObject[]`, transformed by the same
 * transformer map, always produces a structurally identical, identically
 * ordered `AITransformedEvidenceItem[]`, since this class holds no
 * mutable state and every shipped transformer is itself a pure function
 * of its input (see each transformer's own docblock).
 */
final class EvidenceTransformationPipeline
{
    /**
     * @param array<string, EvidenceTransformerInterface> $transformersByEvidenceType keyed by EvidenceType::value
     */
    public function __construct(
        private readonly array $transformersByEvidenceType,
    ) {
    }

    /**
     * The default, fully-populated configuration: one real transformer per
     * of the six QRS v1.0 Chapter 4 §4.0.2 Evidence Types.
     */
    public static function withDefaultTransformers(): self
    {
        return new self([
            EvidenceType::StructuralEvidence->value => new StructuralEvidenceTransformer(),
            EvidenceType::BehavioralExecutionEvidence->value => new BehavioralExecutionEvidenceTransformer(),
            EvidenceType::DocumentaryEvidence->value => new DocumentaryEvidenceTransformer(),
            EvidenceType::ProcessProvenanceEvidence->value => new ProcessProvenanceEvidenceTransformer(),
            EvidenceType::HumanObservedEvidence->value => new HumanObservedEvidenceTransformer(),
            EvidenceType::ComparativeBenchmarkEvidence->value => new ComparativeBenchmarkEvidenceTransformer(),
        ]);
    }

    /**
     * @param EvidenceObject[] $evidenceItems
     * @return AITransformedEvidenceItem[] in the same order as $evidenceItems
     */
    public function transformAll(array $evidenceItems): array
    {
        return array_map(fn (EvidenceObject $evidence): AITransformedEvidenceItem => $this->transform($evidence), $evidenceItems);
    }

    /**
     * @throws UnregisteredEvidenceTypeException if $evidence's evidenceType has no registered transformer
     */
    public function transform(EvidenceObject $evidence): AITransformedEvidenceItem
    {
        $transformer = $this->transformersByEvidenceType[$evidence->evidenceType->value]
            ?? throw new UnregisteredEvidenceTypeException(
                "No EvidenceTransformerInterface implementation is registered for EvidenceType \"{$evidence->evidenceType->value}\"."
            );

        return $transformer->transform($evidence);
    }
}
