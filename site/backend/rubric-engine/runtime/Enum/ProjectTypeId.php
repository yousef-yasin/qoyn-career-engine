<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Runtime\Enum;

/**
 * The nine QRS Chapter 1 Project Type identifiers.
 *
 * Closed enumeration per Rubric_Configuration_Schema.md §3. Grounded in
 * taxonomy/project-type-ids.json (Sprint 1 Phase 2) and the nine populated
 * profiles under reference-data/project-types/ (Sprint 1 Phase 5). This set
 * is append-only within a major schemaVersion and may only be extended
 * after a new QRS Chapter 1 entry is produced (Rubric_Configuration_Schema.md
 * §14 rule 1; QRS v1.0 Chapter 5 §5.4.1).
 */
enum ProjectTypeId: string
{
    case WebApplications = 'WebApplications';
    case MobileApplications = 'MobileApplications';
    case DesktopApplications = 'DesktopApplications';
    case AIMLProjects = 'AIMLProjects';
    case DataScienceProjects = 'DataScienceProjects';
    case IoTProjects = 'IoTProjects';
    case RoboticsProjects = 'RoboticsProjects';
    case CybersecurityProjects = 'CybersecurityProjects';
    case GameDevelopmentProjects = 'GameDevelopmentProjects';
}
