<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Evidence\Enum;

/**
 * The six Evidence Type categories, per QRS v1.0 Chapter 4 §4.0.2 and
 * Rubric_Configuration_Schema.md §6. Mirrors taxonomy/evidence-types.json
 * (Sprint 1 Phase 2) exactly - this enum is the Evidence Processing
 * Layer's own compiled form of that same closed enumeration, the same
 * pattern Sprint 1 Phase 7 already used for DomainId/ProjectTypeId.
 */
enum EvidenceType: string
{
    case StructuralEvidence = 'StructuralEvidence';
    case BehavioralExecutionEvidence = 'BehavioralExecutionEvidence';
    case DocumentaryEvidence = 'DocumentaryEvidence';
    case ProcessProvenanceEvidence = 'ProcessProvenanceEvidence';
    case HumanObservedEvidence = 'HumanObservedEvidence';
    case ComparativeBenchmarkEvidence = 'ComparativeBenchmarkEvidence';
}
