<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvaluator\ProviderSelection;

use Qoyn\RubricEngine\AIEvaluator\AIEvaluationSession;
use Qoyn\RubricEngine\AIProvider\AIProviderInterface;
use Qoyn\RubricEngine\AIProvider\AIProviderRegistryInterface;

/**
 * The default `ProviderSelectionStrategyInterface` implementation: a
 * pure pass-through to `AIProviderRegistryInterface::getProvider()`,
 * keyed by the session's own `request->criterionId`.
 *
 * No fallback, no load distribution, no preference ordering - the
 * minimal, honest default consistent with this phase's "keep everything
 * provider-agnostic" constraint and this engagement's established
 * "declare now, unused/minimal" discipline for every extension point not
 * yet authorized to carry real policy (mirrors
 * `AIProvider\RetryPolicy\NeverRetryPolicy`'s own role one layer over).
 *
 * Deterministic and side-effect-free: the same session and registry
 * always resolve to the same provider (or the same thrown exception).
 */
final class CriterionIdProviderSelector implements ProviderSelectionStrategyInterface
{
    public function select(AIEvaluationSession $session, AIProviderRegistryInterface $registry): AIProviderInterface
    {
        return $registry->getProvider($session->request->criterionId);
    }
}
