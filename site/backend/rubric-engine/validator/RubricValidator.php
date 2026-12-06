<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Validator;

use Qoyn\RubricEngine\Runtime\Contract\RubricValidatorInterface;
use Qoyn\RubricEngine\Runtime\Model\RubricModel;
use Qoyn\RubricEngine\Runtime\Validation\ValidationResult;

/**
 * Concrete implementation of RubricValidatorInterface (Sprint 1 Phase 7),
 * per the approved design/Sprint2_Phase1_Core_Engine_Architecture.md §2.
 *
 * Composes the four sub-validators - one per existing Phase 1/6 component -
 * via constructor dependency injection, and aggregates their findings into
 * one ValidationResult:
 *
 *   RubricLoader -> RubricModel -> RubricValidator -> ValidationResult
 *
 * This class contains no rule logic of its own: it only orchestrates the
 * four sub-validators and merges their ValidationViolation[] output. It
 * performs no loading, no evaluation, no scoring, no weighting, and no
 * mutation of the RubricModel it receives - validation is a pure,
 * deterministic function of the given RubricModel's already-loaded content.
 */
final class RubricValidator implements RubricValidatorInterface
{
    public function __construct(
        private readonly StructuralValidator $structuralValidator = new StructuralValidator(),
        private readonly CrossReferenceValidator $crossReferenceValidator = new CrossReferenceValidator(),
        private readonly PlaceholderIntegrityValidator $placeholderIntegrityValidator = new PlaceholderIntegrityValidator(),
        private readonly VersionCompatibilityValidator $versionCompatibilityValidator = new VersionCompatibilityValidator(),
    ) {
    }

    public function validate(RubricModel $rubric): ValidationResult
    {
        $violations = array_merge(
            $this->structuralValidator->validate($rubric),
            $this->crossReferenceValidator->validate($rubric),
            $this->placeholderIntegrityValidator->validate($rubric),
            $this->versionCompatibilityValidator->validate($rubric),
        );

        return new ValidationResult($violations);
    }

    /**
     * Coverage self-audit: every ruleId this Validator Engine actively checks
     * (real or vacuous), across all four sub-validators.
     *
     * @return string[]
     */
    public function getImplementedRuleIds(): array
    {
        return array_merge(
            $this->structuralValidator->getImplementedRuleIds(),
            $this->crossReferenceValidator->getImplementedRuleIds(),
            $this->placeholderIntegrityValidator->getImplementedRuleIds(),
            $this->versionCompatibilityValidator->getImplementedRuleIds(),
        );
    }

    /**
     * Coverage self-audit: every ruleId catalogued in validation/ that this
     * Validator Engine deliberately does not check, with the reason, across
     * all four sub-validators.
     *
     * @return array<string, string>
     */
    public function getDeferredRules(): array
    {
        return array_merge(
            $this->structuralValidator->getDeferredRules(),
            $this->crossReferenceValidator->getDeferredRules(),
            $this->placeholderIntegrityValidator->getDeferredRules(),
            $this->versionCompatibilityValidator->getDeferredRules(),
        );
    }
}
