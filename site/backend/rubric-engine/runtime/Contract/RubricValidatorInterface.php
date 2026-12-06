<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Runtime\Contract;

use Qoyn\RubricEngine\Runtime\Model\RubricModel;
use Qoyn\RubricEngine\Runtime\Validation\ValidationResult;

/**
 * Contract for validating a loaded RubricModel against the rule
 * definitions catalogued under rubric-engine/validation/ (rule-index.json
 * and its eight rule-definition files: required-field, type, enumeration,
 * uniqueness, referential-integrity, version-compatibility, and
 * configuration-consistency rules, produced in Sprint 1 Phase 6).
 *
 * Sprint 1 Phase 7 (Runtime Foundation) defines this contract only. No
 * concrete implementation exists yet: evaluating those 94 rule definitions
 * against an in-memory RubricModel is Validator *logic*, deferred to a
 * future Sprint - mirroring the three validator .stub files already
 * present under validation/ (structural, cross-reference,
 * placeholder-integrity), each of which likewise defers its own logic.
 *
 * A conforming implementation validates the structural and cross-
 * referential integrity of the Rubric definition itself. It must not
 * perform any evaluation, scoring, or weighting of a student submission -
 * that is an entirely different concern, out of scope for this interface
 * and for the Runtime Foundation as a whole.
 */
interface RubricValidatorInterface
{
    /**
     * Validates the given RubricModel and returns every rule violation
     * found (an empty ValidationResult if none). Must not mutate the given
     * RubricModel.
     */
    public function validate(RubricModel $rubric): ValidationResult;
}
