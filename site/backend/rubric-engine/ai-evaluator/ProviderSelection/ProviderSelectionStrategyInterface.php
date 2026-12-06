<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvaluator\ProviderSelection;

use Qoyn\RubricEngine\AIEvaluator\AIEvaluationSession;
use Qoyn\RubricEngine\AIProvider\AIProviderInterface;
use Qoyn\RubricEngine\AIProvider\AIProviderRegistryInterface;
use Qoyn\RubricEngine\AIProvider\Exception\AIProviderUnavailableException;

/**
 * Sprint 5 Phase 3, responsibility 9 (provider selection contracts): the
 * pluggable decision of "which registered provider should handle this
 * session," kept distinct from the AI Provider Registry (Sprint 5 Phase
 * 2) itself.
 *
 * The Registry answers "is a provider bound for this criterionId, and
 * what is it"; this contract answers the (potentially more elaborate,
 * in a future phase) question of "given this whole session, which
 * provider should be asked" - e.g. a future implementation could
 * consider fallback chains, load distribution across multiple providers
 * bound to the same criterion, or other selection policy, without
 * `AIEvaluationOrchestrator` needing to change. This phase provides only
 * `CriterionIdProviderSelector`, the minimal, honest default that
 * delegates directly to the Registry by `criterionId` - no selection
 * heuristic beyond that is invented here.
 */
interface ProviderSelectionStrategyInterface
{
    /**
     * @throws AIProviderUnavailableException if no provider can be selected for $session
     */
    public function select(AIEvaluationSession $session, AIProviderRegistryInterface $registry): AIProviderInterface;
}
