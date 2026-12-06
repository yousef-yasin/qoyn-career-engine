<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvaluator;

use Qoyn\RubricEngine\AIEvaluator\Exception\AIEvaluatorUnavailableException;

/**
 * Concrete implementation of the AI Evaluator Factory (Sprint 5 Phase 3),
 * per this phase's own "evaluator factory" scope item, mirroring
 * `AIProvider\AIProviderFactory`'s own established shape (Sprint 5 Phase
 * 2) exactly.
 *
 * Holds a map of `evaluatorIdentifier => callable` "builder" functions,
 * each expected to return a conforming `AIEvaluatorInterface` instance
 * when invoked. Construction is deferred until `create()` is actually
 * called (lazy) - complementary to, not a duplicate of,
 * `AIEvaluatorRegistry`'s own eager-construction pattern.
 *
 * Per this phase's constraints, no builder is registered by this phase
 * itself - a factory constructed with no argument has zero buildable
 * evaluators, mirroring `AIProviderFactory`'s own empty-by-design state.
 *
 * Contains no network call and no evaluator-selection heuristic.
 * Read-only after construction.
 */
final class AIEvaluatorFactory implements AIEvaluatorFactoryInterface
{
    /**
     * @param array<string, callable(): AIEvaluatorInterface> $builders
     */
    public function __construct(
        private readonly array $builders = [],
    ) {
    }

    public function create(string $evaluatorIdentifier): AIEvaluatorInterface
    {
        $builder = $this->builders[$evaluatorIdentifier]
            ?? throw new AIEvaluatorUnavailableException(
                "No evaluator builder is registered for evaluatorIdentifier \"{$evaluatorIdentifier}\"."
            );

        $evaluator = $builder();

        if (!$evaluator instanceof AIEvaluatorInterface) {
            throw new AIEvaluatorUnavailableException(
                "The builder registered for evaluatorIdentifier \"{$evaluatorIdentifier}\" did not return an "
                . 'AIEvaluatorInterface instance - this is a configuration defect in the builder itself.'
            );
        }

        return $evaluator;
    }

    public function hasBuilder(string $evaluatorIdentifier): bool
    {
        return isset($this->builders[$evaluatorIdentifier]);
    }
}
