<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Runtime\Model;

use Qoyn\RubricEngine\Runtime\Enum\DomainId;
use Qoyn\RubricEngine\Runtime\Enum\SourceClassification;

/**
 * In-memory representation of one QRS Chapter 2 Evaluation Domain.
 *
 * Corresponds to the base fields of a Domain Object as recorded in
 * reference-data/domains/domains.json (Sprint 1 Phase 3): domainId,
 * displayName, chapter2Reference, groundingSources, isUniversalCriterion.
 *
 * Deliberately does NOT model applicabilityStatus, applicabilityJustification,
 * domainWeightPlaceholder, or a resolved criteria list - those are
 * Project-Type-specific (see Model\ProjectTypeModel) or weight-related
 * fields not yet populated by any prior Sprint 1 phase. This class
 * represents the domain's own, Project-Type-independent identity only.
 *
 * Pure data holder: no evaluation, scoring, or weighting behavior.
 */
final class DomainModel
{
    /**
     * @param SourceClassification[] $groundingSources
     */
    public function __construct(
        public readonly DomainId $domainId,
        public readonly string $displayName,
        public readonly string $chapter2Reference,
        public readonly array $groundingSources,
        public readonly bool $isUniversalCriterion,
    ) {
    }
}
