<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Tests;

use Qoyn\RubricEngine\Bootstrap\BootstrapState;
use Qoyn\RubricEngine\Bootstrap\RubricBootstrap;
use Qoyn\RubricEngine\Loader\RubricLoader;
use Qoyn\RubricEngine\Runtime\Model\RubricModel;
use Qoyn\RubricEngine\Tests\Support\EnginePaths;
use Qoyn\RubricEngine\Tests\Support\SpyLoader;
use Qoyn\RubricEngine\Tests\Support\SpyValidator;
use Qoyn\RubricEngine\Validator\RubricValidator;

/**
 * Sprint 2 Phase 5, category 2: Loader -> Validator -> Bootstrap
 * integration tests.
 *
 * Verifies the required data-flow contract:
 *
 *   RubricLoader -> RubricModel -> Validator -> ValidationResult
 *
 * with Bootstrap as the orchestrator gluing them together, using spies
 * that wrap (never replace) the real Sprint 2 Phase 2/3 components.
 */
final class LoaderValidatorBootstrapIntegrationTest extends TestCase
{
    public function testLoaderOutputIsAcceptedByValidatorWithoutTransformation(): void
    {
        $loader = new RubricLoader(EnginePaths::root());
        $rubric = $loader->load();

        $spyValidator = new SpyValidator(new RubricValidator());
        $spyValidator->validate($rubric);

        $this->assertCount(1, $spyValidator->receivedModels);
        $this->assertSame($rubric, $spyValidator->receivedModels[0], 'The exact RubricModel instance produced by the Loader must be the one passed to the Validator - Bootstrap must not clone, rebuild, or otherwise transform it.');
    }

    public function testBootstrapPassesLoaderOutputDirectlyToValidator(): void
    {
        $spyLoader = new SpyLoader(new RubricLoader(EnginePaths::root()));
        $spyValidator = new SpyValidator(new RubricValidator());
        $bootstrap = new RubricBootstrap($spyLoader, $spyValidator);

        $bootstrap->bootstrap();

        $this->assertCount(1, $spyValidator->receivedModels);
        $this->assertCount(74, $spyValidator->receivedModels[0]->getAllCriteria(), 'The RubricModel Bootstrap hands to the Validator must be the fully-loaded canonical model.');
    }

    public function testValidatorOutcomeDeterminesBootstrapReadyState(): void
    {
        $bootstrap = new RubricBootstrap(new RubricLoader(EnginePaths::root()), new RubricValidator());
        $bootstrap->bootstrap();

        $this->assertSame(BootstrapState::Ready, $bootstrap->getState(), 'A passing ValidationResult must allow Bootstrap to reach Ready.');
        $this->assertTrue($bootstrap->getLastValidationResult()->isValid());
    }

    public function testFullPipelineWiringProducesConsistentObjectGraph(): void
    {
        $spyLoader = new SpyLoader(new RubricLoader(EnginePaths::root()));
        $spyValidator = new SpyValidator(new RubricValidator());
        $bootstrap = new RubricBootstrap($spyLoader, $spyValidator);

        $runtime = $bootstrap->bootstrap();

        $this->assertSame(1, $spyLoader->loadCalls, 'Loader.load() must be invoked exactly once across the full pipeline.');
        $this->assertSame(1, $spyValidator->validateCalls, 'Validator.validate() must be invoked exactly once across the full pipeline.');
        $this->assertCount(19, $runtime->getAllDomains());
        $this->assertCount(74, $runtime->getAllCriteria());
        $this->assertCount(9, $runtime->getAllProjectTypes());
    }

    public function testGranularLoaderMethodsRemainIndependentlyUsableAlongsideBootstrap(): void
    {
        // Regression guard: Bootstrap only ever calls load(), never the granular
        // loadDomains()/loadCriteria()/loadProjectTypes() methods - confirm those
        // remain independently callable (Sprint 2 Phase 2's own contract) without
        // Bootstrap's presence interfering with them.
        $loader = new RubricLoader(EnginePaths::root());
        $this->assertCount(19, $loader->loadDomains());
        $this->assertCount(74, $loader->loadCriteria());
        $this->assertCount(9, $loader->loadProjectTypes());
    }
}
