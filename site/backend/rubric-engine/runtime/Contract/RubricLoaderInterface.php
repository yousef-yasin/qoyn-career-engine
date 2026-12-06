<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Runtime\Contract;

use Qoyn\RubricEngine\Runtime\Exception\RubricLoadException;
use Qoyn\RubricEngine\Runtime\Model\CriterionModel;
use Qoyn\RubricEngine\Runtime\Model\DomainModel;
use Qoyn\RubricEngine\Runtime\Model\ProjectTypeModel;
use Qoyn\RubricEngine\Runtime\Model\RubricModel;

/**
 * Contract for loading rubric-engine reference data into the Runtime
 * Object Model (Model\DomainModel, Model\CriterionModel,
 * Model\ProjectTypeModel, composed into Model\RubricModel).
 *
 * Sprint 1 Phase 7 (Runtime Foundation) defines this contract only. No
 * concrete implementation exists yet: reading and parsing
 * taxonomy/domain-ids.json, taxonomy/project-type-ids.json,
 * reference-data/domains/domains.json, reference-data/criteria/*.json, and
 * reference-data/project-types/*.json is Loader *logic*, explicitly
 * deferred to a future Sprint.
 *
 * A conforming implementation must perform only parsing of already-
 * published reference data into the Runtime Object Model's read-only
 * value objects. It must not perform any evaluation, scoring, weighting,
 * or per-Project-Type assembly beyond composing the three loaded
 * collections into one RubricModel (see load() below).
 */
interface RubricLoaderInterface
{
    /**
     * @return DomainModel[] all nineteen Evaluation Domains, sourced from
     *         reference-data/domains/domains.json
     * @throws RubricLoadException if the source data cannot be read or parsed
     */
    public function loadDomains(): array;

    /**
     * @return CriterionModel[] all seventy-four candidate criteria, sourced
     *         from reference-data/criteria/*.json
     * @throws RubricLoadException if the source data cannot be read or parsed
     */
    public function loadCriteria(): array;

    /**
     * @return ProjectTypeModel[] all nine Project Type profiles, sourced
     *         from reference-data/project-types/*.json
     * @throws RubricLoadException if the source data cannot be read or parsed
     */
    public function loadProjectTypes(): array;

    /**
     * Loads domains, criteria, and project types and composes them into a
     * single, fully-populated RubricModel. Composition here means only
     * assembling the three already-loaded collections into one aggregate;
     * it must not filter, score, weight, or otherwise transform their
     * content.
     *
     * @throws RubricLoadException if any underlying source cannot be read or parsed
     */
    public function load(): RubricModel;
}
