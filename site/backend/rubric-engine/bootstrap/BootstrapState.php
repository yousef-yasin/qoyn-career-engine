<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Bootstrap;

/**
 * The Bootstrap Lifecycle states (Sprint 2 Phase 4, per
 * design/Sprint2_Phase1_Core_Engine_Architecture.md §4 "Runtime Lifecycle"):
 * the ordered states a RubricBootstrap instance passes through from
 * construction to a queryable Ready runtime.
 *
 * Uninitialized -> Loading -> Loaded -> [Validating] -> Ready
 *                     \-> Failed <-------------------------/
 *
 * Validating is entered only when a Validator was configured. Failed is
 * reachable from Loading (a Loader failure) or Validating (a strict-policy
 * validation failure) and is terminal for that bootstrap attempt - a
 * RubricBootstrap never transitions out of Failed on its own; a caller may
 * choose to call bootstrap() again for a fresh attempt.
 */
enum BootstrapState
{
    case Uninitialized;
    case Loading;
    case Loaded;
    case Validating;
    case Ready;
    case Failed;
}
