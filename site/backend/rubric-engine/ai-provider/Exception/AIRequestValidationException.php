<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIProvider\Exception;

/**
 * Thrown by `AIRequestValidator` (Sprint 5 Phase 2, responsibility 7)
 * when an `AIJudgmentRequest` fails whole-request structural validation
 * before submission - e.g., no Evidence items at all, or a duplicate
 * `evidenceId` within the request's own evidence set.
 *
 * Deliberately not a subclass of `AIProviderException`: a malformed
 * *request* is a defect in what this layer was asked to submit, detected
 * entirely before any provider is ever contacted, and is therefore never
 * a "provider-level failure" in the sense §2/§10 of
 * design/Sprint5_Phase1_AI_Integration_Architecture.md use that phrase -
 * it is never subject to the Retry Policy (§10), which exists to govern
 * failures *of submission*, not failures of the thing being submitted.
 */
final class AIRequestValidationException extends \InvalidArgumentException
{
}
