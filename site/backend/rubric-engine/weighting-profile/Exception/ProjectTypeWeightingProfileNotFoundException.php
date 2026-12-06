<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\WeightingProfile\Exception;

/**
 * Thrown when WeightingProfileRegistry::getWeightingProfile() is asked for
 * a ProjectTypeId the registry has no loaded WeightingProfile for - an
 * engine-level defect (the registry is incomplete relative to
 * RubricRepositoryInterface::getAllProjectTypes()), never a per-Submission
 * finding.
 */
final class ProjectTypeWeightingProfileNotFoundException extends \RuntimeException
{
}
