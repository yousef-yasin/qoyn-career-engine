<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Runtime\Enum;

/**
 * The nineteen QRS Chapter 2 Evaluation Domain identifiers.
 *
 * Closed enumeration per Rubric_Configuration_Schema.md §4. Grounded in
 * taxonomy/domain-ids.json (Sprint 1 Phase 2) and reference-data/domains/
 * domains.json. This set is append-only within a major schemaVersion
 * (Rubric_Configuration_Schema.md §13 rule 5); it must never be extended
 * silently by a future Sprint's runtime code.
 */
enum DomainId: string
{
    case FunctionalCorrectness = 'FunctionalCorrectness';
    case Architecture = 'Architecture';
    case Maintainability = 'Maintainability';
    case Reliability = 'Reliability';
    case Security = 'Security';
    case PerformanceEfficiency = 'PerformanceEfficiency';
    case Compatibility = 'Compatibility';
    case TestingTestability = 'TestingTestability';
    case Reusability = 'Reusability';
    case Readability = 'Readability';
    case Documentation = 'Documentation';
    case UserExperience = 'UserExperience';
    case Reproducibility = 'Reproducibility';
    case DataQuality = 'DataQuality';
    case Safety = 'Safety';
    case ProfessionalEthicalResponsibility = 'ProfessionalEthicalResponsibility';
    case ProfessionalCommunication = 'ProfessionalCommunication';
    case TeamworkProcess = 'TeamworkProcess';
    case InnovationDesignQuality = 'InnovationDesignQuality';
}
