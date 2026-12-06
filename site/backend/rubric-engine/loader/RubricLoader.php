<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Loader;

use Qoyn\RubricEngine\Loader\Discovery\ReferenceDataDiscovery;
use Qoyn\RubricEngine\Loader\Manifest\AssemblyManifestReader;
use Qoyn\RubricEngine\Loader\Parsing\CriterionDataParser;
use Qoyn\RubricEngine\Loader\Parsing\DomainDataParser;
use Qoyn\RubricEngine\Loader\Parsing\ProjectTypeDataParser;
use Qoyn\RubricEngine\Loader\Taxonomy\TaxonomyRegistry;
use Qoyn\RubricEngine\Runtime\Contract\RubricLoaderInterface;
use Qoyn\RubricEngine\Runtime\Exception\RubricLoadException;
use Qoyn\RubricEngine\Runtime\Model\CriterionModel;
use Qoyn\RubricEngine\Runtime\Model\DomainModel;
use Qoyn\RubricEngine\Runtime\Model\ProjectTypeModel;
use Qoyn\RubricEngine\Runtime\Model\RubricModel;

/**
 * Concrete implementation of RubricLoaderInterface (Sprint 1 Phase 7),
 * per the approved design/Sprint2_Phase1_Core_Engine_Architecture.md §1.
 *
 * Orchestrates, in strict order, the eight steps Sprint 2 Phase 2 assigns
 * to the Rubric Loader:
 *   1. Read the Assembly Manifest        -> AssemblyManifestReader
 *   2. Discover all registered reference-data -> ReferenceDataDiscovery
 *   3. Load Taxonomy                     -> TaxonomyRegistry
 *   4. Load Domains                      -> DomainDataParser
 *   5. Load Criteria                     -> CriterionDataParser (once per file, merged here)
 *   6. Load Project Type Profiles        -> ProjectTypeDataParser (once per file)
 *   7. Build Runtime Objects             -> steps 4-6 already construct Model instances directly
 *   8. Return a fully populated RubricModel -> load()
 *
 * This class contains no Tier-0-violating caching (every call re-executes
 * the full pipeline from disk, per the approved "no caching yet" design),
 * no validation of business rules (Universal Criteria exclusion, gate/
 * weight/confidence consistency, version-compatibility semantics - all
 * explicitly deferred to the not-yet-implemented Validator Engine), no
 * evaluation or scoring logic, and no inference of missing data - every
 * field in the returned RubricModel is exactly what the source files
 * declared, or the pipeline aborts with a RubricLoadException instead of
 * guessing.
 *
 * The two structural checks it *does* perform - rejecting duplicate
 * criterionId/domainId/projectTypeId values, and rejecting a domain/
 * criterion/project-type reference that does not resolve to something
 * actually loaded ("orphan reference") - are the minimum needed to
 * construct a non-corrupt RubricModel at all, not a judgment about the
 * rubric's content. They are performed by the Parsing/* collaborators
 * this class composes, not by this class re-implementing them.
 */
final class RubricLoader implements RubricLoaderInterface
{
    private readonly string $rootPath;

    public function __construct(
        string $rubricEngineRootPath,
        private readonly AssemblyManifestReader $manifestReader = new AssemblyManifestReader(),
        private readonly ReferenceDataDiscovery $discovery = new ReferenceDataDiscovery(),
        private readonly TaxonomyRegistry $taxonomyRegistry = new TaxonomyRegistry(),
        private readonly DomainDataParser $domainParser = new DomainDataParser(),
        private readonly CriterionDataParser $criterionParser = new CriterionDataParser(),
        private readonly ProjectTypeDataParser $projectTypeParser = new ProjectTypeDataParser(),
    ) {
        $this->rootPath = rtrim($rubricEngineRootPath, "/\\");
    }

    /**
     * @return DomainModel[]
     * @throws RubricLoadException
     */
    public function loadDomains(): array
    {
        $this->readManifestAndDiscoverTaxonomy();

        $domainsFile = $this->discovery->discoverDomainsFile($this->path('assembly/registry/reference-data-registration.json'));

        return $this->domainParser->parse($this->path($domainsFile));
    }

    /**
     * @return CriterionModel[]
     * @throws RubricLoadException
     */
    public function loadCriteria(): array
    {
        $domains = $this->loadDomains();

        return $this->loadCriteriaGiven($domains);
    }

    /**
     * @return ProjectTypeModel[]
     * @throws RubricLoadException
     */
    public function loadProjectTypes(): array
    {
        $domains = $this->loadDomains();
        $criteria = $this->loadCriteriaGiven($domains);

        return $this->loadProjectTypesGiven($domains, $criteria);
    }

    /**
     * @throws RubricLoadException
     */
    public function load(): RubricModel
    {
        $domains = $this->loadDomains();
        $criteria = $this->loadCriteriaGiven($domains);
        $projectTypes = $this->loadProjectTypesGiven($domains, $criteria);

        // Step 7: Build Runtime Objects / Step 8: Return a fully populated RubricModel.
        // RubricModel's own constructor (Sprint 1 Phase 7) is the sole place the three
        // collections are composed into one aggregate; this class introduces no
        // additional transformation of their content at this final step.
        return new RubricModel($domains, $criteria, $projectTypes);
    }

    /**
     * Steps 1-3: read the Assembly Manifest, then load and self-check Taxonomy.
     * Re-run on every call (no Tier-0 caching), per the approved architecture.
     *
     * @throws RubricLoadException
     */
    private function readManifestAndDiscoverTaxonomy(): void
    {
        // Step 1: Read the Assembly Manifest.
        // Read for pipeline completeness and future observability; no hard
        // version gate is enforced here - semantic version-compatibility
        // judgment belongs to the not-yet-implemented Validator Engine.
        $this->manifestReader->readManifest($this->path('assembly/registry/package-manifest.json'));
        $this->manifestReader->readVersionMetadata($this->path('assembly/registry/package-version-metadata.json'));

        // Step 2 (taxonomy portion): discover which taxonomy files are registered.
        $taxonomyFiles = $this->discovery->discoverTaxonomyFiles($this->path('assembly/registry/component-registry.json'));

        // Step 3: Load Taxonomy, and assert it has not drifted from the
        // compiled DomainId/ProjectTypeId enums (Sprint 1 Phase 7).
        $this->taxonomyRegistry->loadFrom(array_map(fn (string $f): string => $this->path($f), $taxonomyFiles));
        $this->taxonomyRegistry->assertConsistentWithEnums();
    }

    /**
     * @param DomainModel[] $domains
     * @return CriterionModel[]
     * @throws RubricLoadException
     */
    private function loadCriteriaGiven(array $domains): array
    {
        $this->readManifestAndDiscoverTaxonomy();

        $criteriaFiles = $this->discovery->discoverCriteriaFiles($this->path('assembly/registry/reference-data-registration.json'));

        $loadedDomainIdValues = array_map(static fn (DomainModel $d): string => $d->domainId->value, $domains);

        $criteria = [];
        $seenCriterionIds = [];

        foreach ($criteriaFiles as $file) {
            $parsedFromFile = $this->criterionParser->parse($this->path($file));

            foreach ($parsedFromFile as $criterion) {
                if (isset($seenCriterionIds[$criterion->criterionId])) {
                    throw new RubricLoadException(
                        "Duplicate criterionId \"{$criterion->criterionId}\" found in \"{$file}\" "
                        . "(already loaded from \"{$seenCriterionIds[$criterion->criterionId]}\")."
                    );
                }
                $seenCriterionIds[$criterion->criterionId] = $file;

                if (!in_array($criterion->domainId->value, $loadedDomainIdValues, true)) {
                    throw new RubricLoadException(
                        "Criterion \"{$criterion->criterionId}\" in \"{$file}\" references domain "
                        . "\"{$criterion->domainId->value}\", but that domain was not loaded (orphan reference)."
                    );
                }

                $criteria[] = $criterion;
            }
        }

        return $criteria;
    }

    /**
     * @param DomainModel[] $domains
     * @param CriterionModel[] $criteria
     * @return ProjectTypeModel[]
     * @throws RubricLoadException
     */
    private function loadProjectTypesGiven(array $domains, array $criteria): array
    {
        $this->readManifestAndDiscoverTaxonomy();

        $projectTypeFiles = $this->discovery->discoverActiveProjectTypeFiles(
            $this->path('assembly/registry/reference-data-registration.json')
        );

        $loadedDomainIdValues = array_map(static fn (DomainModel $d): string => $d->domainId->value, $domains);
        $loadedCriterionIds = array_map(static fn (CriterionModel $c): string => $c->criterionId, $criteria);

        $projectTypes = [];
        $seenProjectTypeIds = [];

        foreach ($projectTypeFiles as $file) {
            $projectType = $this->projectTypeParser->parse($this->path($file), $loadedDomainIdValues, $loadedCriterionIds);

            if (isset($seenProjectTypeIds[$projectType->projectTypeId->value])) {
                throw new RubricLoadException(
                    "Duplicate projectTypeId \"{$projectType->projectTypeId->value}\" found in \"{$file}\" "
                    . "(already loaded from \"{$seenProjectTypeIds[$projectType->projectTypeId->value]}\")."
                );
            }
            $seenProjectTypeIds[$projectType->projectTypeId->value] = $file;

            $projectTypes[] = $projectType;
        }

        return $projectTypes;
    }

    private function path(string $relative): string
    {
        return $this->rootPath . '/' . ltrim($relative, "/\\");
    }
}
