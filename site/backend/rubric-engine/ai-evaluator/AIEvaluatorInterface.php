<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIEvaluator;

/**
 * Sprint 5 Phase 3, responsibility 2: the base contract every AI
 * Evaluator Framework implementation conforms to - the top-level entry
 * point this whole module exists to make usable and testable.
 *
 * Deliberately NOT the same interface as the frozen Sprint 3
 * `CriterionEvaluation\CriterionEvaluator`
 * (`evaluate(CriterionMethodology, EvidenceObject[]): CriterionEvaluationResult`).
 * This phase's own governing instruction forbids modifying
 * `CriterionEvaluationEngine` or importing any frozen Sprint 1–4 type, and
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §0.1/§12(d)
 * already named the exact, narrow, still-unresolved dependency
 * (`CriterionEvaluationEngine`'s constructor is typed to the concrete
 * `UnavailableAIEvaluator` class, not the `CriterionEvaluator` interface)
 * that must be resolved, as its own explicitly-scoped task, before any
 * class conforming to *this* interface could ever be adapted into that
 * frozen one. This interface is this Sprint's own, fully isolated
 * evaluation-orchestration contract; adapting a conforming implementation
 * into `CriterionEvaluator` remains future work.
 *
 * A conforming implementation receives one `AIEvaluationSession` (Sprint
 * 5 Phase 3) and always returns one `AIEvaluationResult` (Sprint 5 Phase
 * 3) - never throws for a provider-level or validation failure, per this
 * phase's "failure propagation" requirement: every failure is captured
 * and returned as a structured, inspectable result, never left to
 * surface as an uncaught exception and never silently swallowed.
 */
interface AIEvaluatorInterface
{
    public function evaluate(AIEvaluationSession $session): AIEvaluationResult;
}
