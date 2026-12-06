<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests\Support;

use Qoyn\RubricEngine\Runtime\Contract\RubricLoaderInterface;
use Qoyn\RubricEngine\Runtime\Model\RubricModel;

/**
 * Decorates a real RubricLoaderInterface implementation to count
 * invocations, for verifying "the Loader is invoked exactly once" without
 * altering the Loader's own behavior. Wraps, never replaces, real loading
 * logic - all tests using this still exercise the genuine Sprint 2 Phase 2
 * Loader against real disk data.
 */
final class SpyLoader implements RubricLoaderInterface
{
    public int $loadDomainsCalls = 0;
    public int $loadCriteriaCalls = 0;
    public int $loadProjectTypesCalls = 0;
    public int $loadCalls = 0;

    public function __construct(private readonly RubricLoaderInterface $inner)
    {
    }

    public function loadDomains(): array
    {
        $this->loadDomainsCalls++;

        return $this->inner->loadDomains();
    }

    public function loadCriteria(): array
    {
        $this->loadCriteriaCalls++;

        return $this->inner->loadCriteria();
    }

    public function loadProjectTypes(): array
    {
        $this->loadProjectTypesCalls++;

        return $this->inner->loadProjectTypes();
    }

    public function load(): RubricModel
    {
        $this->loadCalls++;

        return $this->inner->load();
    }
}
