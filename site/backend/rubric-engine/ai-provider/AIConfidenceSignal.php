<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\AIProvider;

/**
 * Sprint 5 Phase 2: an opaque, unretouched carrier for whatever
 * confidence signal a future concrete provider returns, per
 * design/Sprint5_Phase1_AI_Integration_Architecture.md §9's own framing:
 * "its concrete shape (a probability, a self-reported categorical label,
 * or anything else a given provider returns) is explicitly not defined
 * here, since defining it would require naming a provider."
 *
 * Deliberately typed as an opaque string rather than a float or int: a
 * numeric type would silently assume every provider expresses confidence
 * on a numeric scale, which this phase is explicitly forbidden from
 * assuming (no numeric threshold may be invented, per this phase's own
 * constraints). Interpreting, thresholding, or converting this value into
 * any escalation decision is the responsibility of a later, not-yet-built
 * phase (§9's AI Judgment Provenance Record, §4's Request/Response
 * Pipeline) - this class only carries the value, unmodified.
 *
 * No value is ever "more" or "less" confident than another from this
 * class's own point of view; it performs no comparison, ordering, or
 * interpretation of any kind.
 *
 * Immutable: readonly property, no setter, `final`.
 */
final class AIConfidenceSignal
{
    public function __construct(
        public readonly string $rawValue,
    ) {
    }
}
