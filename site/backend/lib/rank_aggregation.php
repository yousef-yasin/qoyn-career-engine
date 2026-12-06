<?php
/**
 * utbn-backend/lib/rank_aggregation.php
 *
 * Phase 1 — deterministic Reciprocal Rank Fusion (RRF).
 *
 * Used instead of hand-written weights (spec's own "why rank aggregation
 * instead of invented weights" rule): this project has no validated
 * historical dataset showing e.g. "interest should count 30%", so no
 * component is allowed to claim a numeric weight it can't justify. RRF
 * combines several independently-real ranked lists into one ranking using
 * only rank position, not raw scores — the same reason RRF is the
 * documented example in the spec.
 *
 * Pure function: same inputs -> same outputs, always. No I/O, no AI call,
 * no randomness. Version identifier below must be bumped (and the change
 * documented) any time the formula changes, so recommendation_runs stay
 * reproducible/auditable.
 */

const QOYNE_RRF_ALGORITHM_VERSION = 'rrf_v1';
const QOYNE_RRF_DEFAULT_K = 60;

/**
 * @param array<string, array<int, int|string>> $rankedLists Map of
 *   channel name => ordered list of item IDs, best (rank 1) first. A
 *   channel may omit an item entirely (that item simply gets no
 *   contribution from that channel — never a fabricated rank).
 * @param int $k RRF constant (fixed, documented default 60 — the constant
 *   from the original Reciprocal Rank Fusion method; not tuned per-run).
 * @return array<int|string, float> item ID => RRF score, sorted
 *   descending (highest/best fit first).
 */
function qoyne_reciprocal_rank_fusion(array $rankedLists, int $k = QOYNE_RRF_DEFAULT_K): array {
    $scores = [];
    foreach ($rankedLists as $channel => $orderedIds) {
        $rank = 0;
        foreach ($orderedIds as $itemId) {
            $rank++;
            $scores[$itemId] = ($scores[$itemId] ?? 0.0) + (1.0 / ($k + $rank));
        }
    }
    arsort($scores, SORT_NUMERIC);
    return $scores;
}

/**
 * Turns a per-item real numeric value (e.g. a coverage_score percentage,
 * or a count of matched skills) into a rank-ordered ID list — descending
 * by value, ties broken by ascending item ID for full determinism. Items
 * with no measurable value (null) are placed after every item that had
 * one, in ascending-ID order among themselves, rather than silently
 * dropped or assigned an invented mid-value.
 *
 * @param array<int|string, float|int|null> $valuesById
 * @return array<int, int|string>
 */
function qoyne_rank_from_values(array $valuesById): array {
    $withValue = [];
    $withoutValue = [];
    foreach ($valuesById as $id => $value) {
        if ($value === null) {
            $withoutValue[] = $id;
        } else {
            $withValue[$id] = $value;
        }
    }
    uksort($withValue, function ($a, $b) use ($withValue) {
        if ($withValue[$a] == $withValue[$b]) return $a <=> $b;
        return ($withValue[$a] > $withValue[$b]) ? -1 : 1;
    });
    sort($withoutValue);
    return array_merge(array_keys($withValue), $withoutValue);
}

/**
 * Reproducible fit label from rank position within the student's own
 * candidate set — not an absolute numeric cutoff (which would need a
 * validated dataset to justify), but a documented, always-the-same rule:
 * best-ranked item is "High", second is "Moderate", everything else is
 * "Exploratory". Ties at the same RRF score keep the same label as the
 * position they sort into (arsort is stable-enough for this purpose since
 * qoyne_reciprocal_rank_fusion's inputs are themselves fully deterministic).
 */
function qoyne_fit_label_from_position(int $position): string {
    if ($position === 1) return 'High';
    if ($position === 2) return 'Moderate';
    return 'Exploratory';
}
