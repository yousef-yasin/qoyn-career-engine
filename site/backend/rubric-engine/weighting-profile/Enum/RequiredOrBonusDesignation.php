<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\WeightingProfile\Enum;

/**
 * Whether a criterion occupies the Required or Bonus partition of the
 * Weight Hierarchy (QRS v1.0 Chapter 5 §5.1, §5.7 rule 1), or has not yet
 * been classified.
 *
 * QRS §5.7 rule 1 states plainly: "Bonus status is a per-criterion,
 * per-Project-Type designation that Chapter 6 must explicitly assign and
 * document." QRS §5.12 item 11 lists this designation itself among the
 * seventeen Open Numeric Decisions still deferred to Chapter 6 - which does
 * not exist. No source available to this Sprint (QPES, QRS Chapters 1-5,
 * WDP, Sprint 1/2/3's frozen data) assigns any of the 74 criteria a
 * Required or Bonus status for any of the nine Project Types.
 *
 * Consequently `Unresolved` is the only value Sprint 4 Phase 2 ever
 * produces. `Required` and `Bonus` are declared now, structurally, so that
 * a future Sprint - once Chapter 6 (or an equivalent, explicitly-authorized
 * governing document) actually assigns a designation - can start producing
 * them without changing this enum's shape or any caller that already
 * switches on it.
 */
enum RequiredOrBonusDesignation: string
{
    case Unresolved = 'Unresolved';
    case Required = 'Required';
    case Bonus = 'Bonus';
}
