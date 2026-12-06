<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests\Support;

/**
 * Resolves the rubric-engine root path relative to this file's own
 * location, rather than hardcoding an absolute path in every test - keeps
 * the suite portable across environments.
 */
final class EnginePaths
{
    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
