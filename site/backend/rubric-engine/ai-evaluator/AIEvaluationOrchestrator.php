<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvaluator;

use Qoyn\RubricEngine\AIEvaluator\Enum\AIEvaluationFailureStage;
use Qoyn\RubricEngine\AIEvaluator\Enum\AIJudgmentLifecycleState;
use Qoyn\RubricEngine\AIEvaluator\ProviderSelection\ProviderSelectionStrategyInterface;
use Qoyn\RubricEngine\AIProvider\AIProviderRegistryInterface;
use Qoyn\RubricEngine\AIProvider\AIRequestValidator;
use Qoyn\RubricEngine\AIProvider\Exception\AIProviderException;
use Qoyn\RubricEngine\AIProvider\Exception\AIProviderUnavailableException;
use Qoyn\RubricEngine\AIProvider\Exception\AIRequestValidationException;
use Qoyn\RubricEngine\AIProvider\RetryPolicy\NeverRetryPolicy;
use Qoyn\RubricEngine\AIProvider\RetryPolicy\RetryPolicyInterface;

/**
 * Sprint 5 Phase 3, responsibility 3: provider-independent evaluation
 * orchestration - the concrete `AIEvaluatorInterface` implementation this
 * module exists to provide.
 *
 * Sequences one `AIEvaluationSession` through, at most: request
 * validation (Sprint 5 Phase 2's `AIRequestValidator`) -> provider
 * selection (`ProviderSelectionStrategyInterface`) -> submission, with
 * retry governed by a `RetryPolicyInterface` (Sprint 5 Phase 2) ->
 * either a `Completed` or `Failed` `AIEvaluationResult`, recording every
 * step as an `AIJudgmentLifecycleTransition`.
 *
 * Depends only on interfaces and Sprint 5's own Phase 2/3 types - never
 * a concrete provider, never a rubric-engine type from Sprint 1–4, per
 * this phase's "keep everything provider-agnostic" and "do not modify
 * CriterionEvaluationEngine or any frozen Sprint artifact" constraints.
 * Contains no network call, no prompt generation, and no provider
 * communication of its own - `submit()` is delegated entirely to
 * whichever `AIProviderInterface` the selection strategy resolves.
 *
 * **Never throws** for a request-validation, provider-selection, or
 * submission failure - every one of those is caught and converted into a
 * `Failed` `AIEvaluationResult`, per this phase's "failure propagation"
 * requirement and consistent with this engagement's established
 * "structured finding, not an exception, for a routine/expected outcome"
 * discipline (Sprint 3 Phase 1 §3: an ambiguous per-criterion Evaluator
 * failure should be captured and routed onward, never crash the caller).
 *
 * **Retry termination is the retry policy's own contract obligation, not
 * this orchestrator's.** Per
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §10's Failure
 * Conditions ("A retry policy that retries indefinitely without ever
 * reaching the escalation step is likewise a defect"), this class trusts
 * a given `RetryPolicyInterface` to eventually return `false` and does
 * not impose its own, separately-invented iteration cap - doing so would
 * itself be inventing an unauthorized operational parameter. The shipped
 * default, `NeverRetryPolicy`, always returns `false` on its first call,
 * so no real risk of non-termination exists with what this phase
 * actually provides.
 *
 * Deterministic: given the same session, provider registry, selection
 * strategy, and retry policy - and a provider whose own `submit()` is
 * itself deterministic - this orchestrator always produces a
 * structurally identical `AIEvaluationResult`, since it holds no mutable
 * state of its own.
 */
final class AIEvaluationOrchestrator implements AIEvaluatorInterface
{
    public function __construct(
        private readonly AIProviderRegistryInterface $providerRegistry,
        private readonly ProviderSelectionStrategyInterface $providerSelectionStrategy,
        private readonly AIRequestValidator $requestValidator = new AIRequestValidator(),
        private readonly RetryPolicyInterface $retryPolicy = new NeverRetryPolicy(),
    ) {
    }

    public function evaluate(AIEvaluationSession $session): AIEvaluationResult
    {
        $transitions = [
            new AIJudgmentLifecycleTransition(null, AIJudgmentLifecycleState::Pending, 'Session accepted.'),
        ];

        try {
            $this->requestValidator->validate($session->request);
        } catch (AIRequestValidationException $e) {
            $transitions[] = new AIJudgmentLifecycleTransition(
                AIJudgmentLifecycleState::Pending,
                AIJudgmentLifecycleState::Failed,
                "Request validation failed: {$e->getMessage()}"
            );

            return new AIEvaluationResult(
                sessionId: $session->sessionId,
                status: AIJudgmentLifecycleState::Failed,
                response: null,
                failure: new AIEvaluationFailure(AIEvaluationFailureStage::RequestValidation, $e->getMessage(), $e),
                lifecycleTransitions: $transitions,
            );
        }

        try {
            $provider = $this->providerSelectionStrategy->select($session, $this->providerRegistry);
        } catch (AIProviderUnavailableException $e) {
            $transitions[] = new AIJudgmentLifecycleTransition(
                AIJudgmentLifecycleState::Pending,
                AIJudgmentLifecycleState::Failed,
                "Provider selection failed: {$e->getMessage()}"
            );

            return new AIEvaluationResult(
                sessionId: $session->sessionId,
                status: AIJudgmentLifecycleState::Failed,
                response: null,
                failure: new AIEvaluationFailure(AIEvaluationFailureStage::ProviderSelection, $e->getMessage(), $e),
                lifecycleTransitions: $transitions,
            );
        }

        $attempt = 1;
        while (true) {
            $transitions[] = new AIJudgmentLifecycleTransition(
                AIJudgmentLifecycleState::Pending,
                AIJudgmentLifecycleState::Submitted,
                "Attempt {$attempt} submitted."
            );

            try {
                $response = $provider->submit($session->request);

                $transitions[] = new AIJudgmentLifecycleTransition(
                    AIJudgmentLifecycleState::Submitted,
                    AIJudgmentLifecycleState::Completed,
                    "Attempt {$attempt} returned a conformant response."
                );

                return new AIEvaluationResult(
                    sessionId: $session->sessionId,
                    status: AIJudgmentLifecycleState::Completed,
                    response: $response,
                    failure: null,
                    lifecycleTransitions: $transitions,
                );
            } catch (AIProviderException $e) {
                if ($this->retryPolicy->shouldRetry($e, $attempt)) {
                    $transitions[] = new AIJudgmentLifecycleTransition(
                        AIJudgmentLifecycleState::Submitted,
                        AIJudgmentLifecycleState::Pending,
                        "Attempt {$attempt} failed ({$e->getMessage()}); retry policy authorized another attempt."
                    );
                    $attempt++;
                    continue;
                }

                $transitions[] = new AIJudgmentLifecycleTransition(
                    AIJudgmentLifecycleState::Submitted,
                    AIJudgmentLifecycleState::Failed,
                    "Attempt {$attempt} failed ({$e->getMessage()}); retry policy did not authorize a further attempt."
                );

                return new AIEvaluationResult(
                    sessionId: $session->sessionId,
                    status: AIJudgmentLifecycleState::Failed,
                    response: null,
                    failure: new AIEvaluationFailure(AIEvaluationFailureStage::Submission, $e->getMessage(), $e),
                    lifecycleTransitions: $transitions,
                );
            }
        }
    }
}
