# Sprint 2 – Phase 1: Core Engine Architecture (Design Document)

**Mode:** Design only. No code was written and no existing file was modified in producing this document.
**Grounded exclusively in:** the completed Sprint 1 artifacts (`taxonomy/`, `reference-data/`, `validation/`, `runtime/`, `assembly/registry/`), `QPES_v1.0.md`, `QRS_v1.0.md` (Chapters 1–5), and `Rubric_Configuration_Schema.md`.

## 0. Scope boundary (read first)

This document designs **how the Rubric Engine loads, validates, bootstraps, caches, and exposes itself** — it does **not** design how a student submission is evaluated. QPES's own Evaluation Architecture (§9: Submission Intake → Evidence Collection → Gate Validation → Domain Assessment → Aggregation → Confidence-Based Escalation → Reporting) and QRS Chapter 5's ten-step Aggregation Workflow (§5.10) govern a *different*, still-unbuilt system (the Evaluation Engine) and are explicitly out of scope here. Where this document borrows from QPES, it borrows **design philosophy** (§8's principles: deterministic layers as responsibilities, not fixed technology; reproducibility; evidence-based traceability; extensibility without redesign — QPES §9's own framing, "these layers are described here as responsibilities, not as a fixed sequence of software modules," is the direct precedent for treating Loader/Validator/Bootstrap as separable responsibilities below) — never its evaluation-specific mechanics.

Everything designed below builds strictly on what Sprint 1 already produced:
- **`runtime/`** (Phase 7): `DomainModel`, `CriterionModel`, `ProjectTypeModel`, `RubricModel` (implements `RubricRepositoryInterface`); the `RubricLoaderInterface`, `RubricValidatorInterface`, `RubricRepositoryInterface`, `RuntimeBootstrapInterface` contracts; `ValidationResult`/`ValidationViolation`; `RubricLoadException`/`RubricElementNotFoundException`; five enums (`DomainId`, `ProjectTypeId`, `SourceClassification`, `CriterionStatus`, `ApplicabilityStatus`).
- **`validation/`** (Phase 6): 94 rule definitions across 8 files, catalogued by `rule-index.json`, populating the scope the three Phase 1 validator stubs (`structural`, `cross-reference`, `placeholder-integrity`) already declared, plus a new `version-compatibility` component.
- **`reference-data/`** (Phases 3–5): 19 domains, 74 criteria, 9 *active* Project Type Profiles (`web-application.json` etc. — the 9 stale, unpopulated `-applications.json`/`-projects.json` duplicates from Phase 1 are explicitly **not** load-eligible; see §1 below).
- **`assembly/registry/`** (Phase 8): `package-manifest.json`, `package-version-metadata.json`, `component-registry.json`, `runtime-registration.json`, `reference-data-registration.json`, `validation-catalog-registration.json` — these are treated below as **the Loader's and Validator's own manifest of what to load/check**, not merely descriptive documentation, so Sprint 1 Phase 8 is not just "prior work" but a load-bearing input to this design.

---

## 1. Rubric Loader

| Aspect | Design |
|---|---|
| **Responsibility** | Concretely implement `RubricLoaderInterface`: read the on-disk reference-data files, parse them, and construct the Phase 7 Runtime Object Model (`DomainModel[]`, `CriterionModel[]`, `ProjectTypeModel[]`, composed into a `RubricModel`). Performs *no* evaluation, scoring, weighting, or business-rule cross-checking beyond what is structurally required to construct valid objects. |
| **Inputs** | (a) `assembly/registry/reference-data-registration.json` — read first, as the Loader's own manifest of *which* files are load-eligible. Critically, this manifest is what lets the Loader distinguish the 9 active `reference-data/project-types/*.json` profiles from the 9 stale Phase-1 placeholders **without hardcoding either filename list into Loader source**, keeping the manifest (Phase 8) as the single source of truth for "what counts as data" rather than duplicating that decision into code. (b) `reference-data/domains/domains.json`. (c) `reference-data/criteria/*.json` (19 files). (d) `reference-data/project-types/*.json` (9 active files only, per (a)). (e) Optionally, `assembly/registry/package-version-metadata.json`, for a pre-flight compatibility check (see Internal Lifecycle). Taxonomy files (`taxonomy/domain-ids.json`, `taxonomy/project-type-ids.json`, etc.) are **not** runtime inputs: their content was already compiled into the Phase 7 native PHP enums (`DomainId`, `ProjectTypeId`, `SourceClassification`, `CriterionStatus`, `ApplicabilityStatus`) at authoring time, and the Loader resolves reference-data string values against those enums (e.g. `DomainId::tryFrom($string)`) rather than re-parsing taxonomy JSON on every load. |
| **Outputs** | `loadDomains(): DomainModel[]`, `loadCriteria(): CriterionModel[]`, `loadProjectTypes(): ProjectTypeModel[]`, `load(): RubricModel` (all four already declared by `RubricLoaderInterface`, Phase 7). |
| **Dependencies** | `runtime/Model/*` (construction targets), `runtime/Enum/*` (value resolution), `runtime/Exception/RubricLoadException` (failure signaling), `runtime/Contract/RubricLoaderInterface` (the contract it implements), the filesystem, a JSON parser, and `assembly/registry/reference-data-registration.json` + `package-version-metadata.json` as its manifest inputs. **Does not** depend on `RubricValidatorInterface`, `RuntimeBootstrapInterface`, or any Evaluation Engine, AI, API, or database component. |
| **Public Interfaces** | `Qoyn\RubricEngine\Runtime\Contract\RubricLoaderInterface` only — no new public interface is introduced. The concrete class implementing it (name deferred to implementation) is otherwise unconstrained by this design. |
| **Internal Lifecycle** | 1. Resolve the rubric-engine root path. 2. Read `package-version-metadata.json`; compare its recorded `packageVersion`/schema conformance against what this Loader build expects (a pre-flight guard against running a Loader against an incompatible package state — grounded in `Rubric_Configuration_Schema.md` §13's backward-compatibility rules and the Phase-6 version-compatibility rules VC-01/VC-04). Mismatch beyond what §13 permits → abort with `RubricLoadException` before touching any content file. 3. Read `reference-data-registration.json`; resolve the concrete file list for domains, criteria, and *active* project types. 4. Parse `domains.json`; for each entry, resolve `domainId`/`groundingSources` strings to `DomainId`/`SourceClassification` enum cases and construct a `DomainModel`; an unresolvable enum value aborts the whole load (see Error Conditions). 5. For each of the 19 criteria files: parse, read the file's own `_meta.domainId`, and construct one `CriterionModel` per entry, resolving `status` and `sourceClassification` to their enums. 6. For each of the 9 active project-type files: parse and construct one `ProjectTypeModel`, resolving `supportedDomains`/`excludedDomains` to `DomainId[]` and `applicabilityStatus` map values to `ApplicabilityStatus`. 7. Compose the three collections into one `RubricModel` and return it (for `load()`), or return the relevant collection alone (for the granular methods). |
| **Error Conditions** | Missing manifest or referenced file → `RubricLoadException`. Malformed JSON → `RubricLoadException`. A string value that does not resolve to any enum case (e.g. an unrecognized `domainId`) → `RubricLoadException`, since this is a parse-time structural failure, not a cross-object business-rule violation. A manifest entry pointing to a nonexistent file → `RubricLoadException`. A version-compatibility pre-flight failure → `RubricLoadException`. **Explicit non-goal:** the Loader performs *no* comprehensive rule-catalog checking (uniqueness across the whole graph beyond what's needed to build valid keyed collections, referential integrity across domains/criteria/project-types, configuration consistency, etc.) — that is exclusively the Validator Engine's responsibility (§2). The Loader fails fast on structural impossibility only; it never returns a partially-built `RubricModel`. |

---

## 2. Validator Engine

### Design fork resolved up front

Two designs were considered for turning the 94 declarative Phase 6 rule definitions into a working validator:

- **Interpreted:** read each rule's free-text `statement`/`condition` fields at runtime and generically execute them. Rejected — the Phase 6 rule definitions are explicitly "definitions only... not executable logic," authored as human-readable specification for an engineer to implement against, not as a machine-executable DSL. Attempting to interpret natural-language `statement` strings generically would be fragile and would silently misrepresent prose as code.
- **Compiled (adopted):** one concrete PHP check per rule (or small group of closely related rules), organized into four sub-validators that mirror the **exact component boundaries Phase 1 and Phase 6 already established** — `StructuralValidator` (RF/TY/EN rules → `structural-validator.stub`'s declared scope), `CrossReferenceValidator` (UQ/RI/CC rules → `cross-reference-validator.stub`'s declared scope), `PlaceholderIntegrityValidator` (PI rules → `placeholder-integrity-validator.stub`'s declared scope), and a new `VersionCompatibilityValidator` (VC rules → the Phase 6 `version-compatibility` component, which had no Phase-1 stub). A top-level `RubricValidator` (the concrete `RubricValidatorInterface` implementation) composes these four and aggregates their findings — a Composite/Strategy arrangement, not a new architectural concept.

| Aspect | Design |
|---|---|
| **Responsibility** | Check an already-loaded `RubricModel` against the 94 rules catalogued in `validation/`, returning every violation found. Validates the *rubric definition itself* — never a student submission. |
| **Inputs** | A `RubricModel` instance (read-only). `validation/rule-index.json` and its 8 rule-definition files are the **authoring specification** each sub-validator's hardcoded checks must conform to; a sub-validator may also read `assembly/registry/validation-catalog-registration.json` at self-audit time to confirm its own implemented-rule coverage against the catalogued 94, surfacing a coverage gap as a build-time/CI concern rather than a per-call runtime cost. |
| **Outputs** | `ValidationResult` (Phase 7 `runtime/Validation/ValidationResult.php`), wrapping zero or more `ValidationViolation` instances, each citing a `ruleId` (e.g. `"CC-01"`), a human-readable `message`, and an optional `path` (e.g. a `criterionId` or `domainId`) identifying where in the graph the violation was found. |
| **Dependencies** | `runtime/Model/*` (read-only input), `runtime/Validation/*` (output shape), `runtime/Contract/RubricValidatorInterface` (the contract it implements), and `validation/*` as its specification source. **Does not** depend on `RubricLoaderInterface` — validation is decoupled from loading, so a `RubricModel` built in a test fixture (never touching disk) can be validated identically to one built by the real Loader, directly mirroring QPES §9's principle of layers as independent responsibilities. |
| **Public Interfaces** | `Qoyn\RubricEngine\Runtime\Contract\RubricValidatorInterface` (the only interface Sprint 1 already mandates). This design additionally recommends (not mandates — left open for the implementation phase) a small internal `RuleCheckerInterface` that each of the four sub-validators implements, so the top-level `RubricValidator` can iterate over an array of checkers rather than hardcoding four class names — a minor extensibility hook consistent with QPES §15's extensibility model, not a new externally-consumed contract. |
| **Internal Lifecycle** | 1. `validate($rubric)` invoked. 2. Run `StructuralValidator` — see the important architectural note below: because Phase 7's object model uses strict PHP types and native enums, most Required-Field/Type/Enumeration rules (RF-\*, TY-\*, EN-\*) are **already guaranteed by successful construction of a `DomainModel`/`CriterionModel`/`ProjectTypeModel`/enum instance** — you cannot construct one with a wrong-typed or out-of-enum value; PHP itself throws a `TypeError`/`ValueError` before the Loader could ever hand such an object to the Validator. `StructuralValidator`'s real, non-degenerate work is therefore narrow: the *conditional* and *cross-field* structural rules a type system cannot express on its own (e.g. RF-04/RF-06's "field X is required only when field Y has value Z," TY-07's "criteria may be empty only when applicabilityStatus ≠ Included"). 3. Run `CrossReferenceValidator` — the substantive bulk of the Validator Engine's real work: UQ-\* (exactly 19 domains, no duplicate criterionId, no duplicate projectTypeId), RI-\* (a criterion's domain assignment is internally consistent; `crossReferences`/`applicableProjectTypes` resolve to real objects), CC-\* (Universal Criteria domains never excluded per QRS Ch.5 §5.2 rule 2; exclusion justification present; gate/weight/confidence-band consistency). 4. Run `PlaceholderIntegrityValidator` (PI-001/PI-002) — **currently vacuously satisfied**: no Weight Placeholder Object exists anywhere in Sprint 1's reference data (weights are explicitly Chapter-6/future-Sprint scope), so this sub-validator will report zero violations today by construction, not because it is incomplete. It is implemented now so that the moment Weight Placeholder data appears in a future Sprint, this check activates without a Validator Engine redesign — consistent with QPES's extensibility principle (§8.6, §15) and the Schema's additive-only versioning rules (VC-03/VC-05). 5. Run `VersionCompatibilityValidator` (VC-\*) — checks each loaded `ProjectTypeModel`'s `schemaVersion`/`configurationVersion` against `package-version-metadata.json`'s recorded expectations. 6. Aggregate all four sub-validators' `ValidationViolation[]` into one `ValidationResult` and return it. |
| **Error Conditions** | **A rubric-content rule violation is data, not an exception** — it is returned as a `ValidationViolation` inside a normal `ValidationResult`, consistent with QPES's evidence-based, non-destructive philosophy (a rubric that fails 3 of 94 rules is still a fully inspectable, reportable outcome, not a crash). A thrown exception from `validate()` should occur **only** for a genuine engine defect: e.g. a sub-validator's own code throws an unexpected PHP error while inspecting an object it assumed a shape for. Such a defect is a bug in the Validator Engine itself, never a signal about the rubric's quality. |

---

## 3. Runtime Bootstrap

| Aspect | Design |
|---|---|
| **Responsibility** | Concretely implement `RuntimeBootstrapInterface` (Phase 8): wire a `RubricLoaderInterface` and an optional `RubricValidatorInterface` together, apply a configurable validation-failure policy, and hand back a ready-to-query `RubricRepositoryInterface`. This is the one component whose entire job **is** "connect existing components" — it contains no loading logic and no validation logic of its own, only orchestration. |
| **Inputs** | A `RubricLoaderInterface` implementation (required, injected at construction). A `RubricValidatorInterface` implementation (optional, injected at construction — omitting it means "load without validating," a legitimate configuration for, e.g., a fast local dev loop). A validation-failure policy: **strict** (any violation aborts bootstrap) or **permissive** (violations are recorded and retrievable, but bootstrap still succeeds). Optionally, `package-manifest.json`/`package-version-metadata.json` for an identity pre-flight check before invoking the Loader at all. |
| **Outputs** | `bootstrap(): RubricRepositoryInterface` (already declared by `RuntimeBootstrapInterface`). `getLastValidationResult(): ?ValidationResult` — null if no Validator was configured or `bootstrap()` has not yet run. |
| **Dependencies** | `RubricLoaderInterface`, `RubricValidatorInterface` (optional), `RubricRepositoryInterface` (return type — satisfied today only by `RubricModel`), `RuntimeBootstrapInterface` (the contract implemented), and — if the Cache Strategy (§5) is adopted — a cache layer sitting between Bootstrap and Loader. **Does not** depend on any Evaluation Engine, AI integration, API layer, or database. |
| **Public Interfaces** | `Qoyn\RubricEngine\Runtime\Contract\RuntimeBootstrapInterface` only. |
| **Internal Lifecycle** | 1. (Optional) Pre-flight package-identity check against `package-manifest.json`/`package-version-metadata.json`; mismatch → abort before invoking the Loader. 2. Invoke `$loader->load()`. A thrown `RubricLoadException` propagates (or is wrapped with additional bootstrap-level context — left as an implementation-time choice; either preserves the causal chain required by QPES §8.5/§13's traceability principle, so long as the original exception is never discarded). 3. If a Validator was configured, invoke `$validator->validate($rubricModel)`; store the returned `ValidationResult` for later retrieval via `getLastValidationResult()`. 4. Apply the configured policy: under **strict**, a non-`isValid()` result aborts bootstrap with a dedicated failure signal (see §6) *without* returning any Repository; under **permissive**, proceed regardless, leaving the caller responsible for inspecting `getLastValidationResult()`. 5. Return the loaded `RubricModel` as a `RubricRepositoryInterface`. |
| **Error Conditions** | Loader failure (`RubricLoadException`) → bootstrap fails, no Repository returned. Strict-policy validation failure → bootstrap fails, no Repository returned, but the `ValidationResult` remains retrievable via `getLastValidationResult()` so the caller can inspect *why*. Misconfiguration (e.g. a strict policy configured with no Validator injected) is a construction-time concern for the concrete class, not a `bootstrap()`-time one, and should be rejected as early as possible (fail at construction, not at first use). |

---

## 4. Runtime Lifecycle

This section describes the broader state progression of the Rubric Engine across a process's lifetime — distinct from §3, which describes only the steps *inside one `bootstrap()` call*. It matters specifically because of PHP's execution model: under classic Apache+mod_php (the default in this project's XAMPP environment), **every HTTP request is a fresh PHP process with no memory carried over from the previous request** — so "lifecycle" here must be understood per-process, not assumed to span requests unless a cache (§5) is deliberately introduced.

| Aspect | Design |
|---|---|
| **Responsibility** | Define the ordered states a Rubric Engine instance passes through, from process start to being queryable, and specify what "reuse" means (or does not mean) across repeated `bootstrap()` calls. |
| **Inputs** | Process start (or first `bootstrap()` call within a process); whether a cache layer is present and warm (§5). |
| **Outputs** | A well-defined current state at any point in time (observable, for design purposes, via a proposed `RuntimeLifecycleState` enum: `Uninitialized`, `Loading`, `Loaded`, `Validating`, `Ready`, `Failed` — a design recommendation, not a Sprint-1-mandated artifact); ultimately, a `Ready`-state `RubricRepositoryInterface`. |
| **Dependencies** | Runtime Bootstrap (§3), whose steps this lifecycle wraps; Cache Strategy (§5), which determines whether a fresh `Loading`→`Ready` traversal is needed at all for a given process. |
| **Public Interfaces** | No new externally-consumed interface is required; the lifecycle is an internal state discipline for whatever code implements `RuntimeBootstrapInterface`, optionally exposed for observability via the state enum above. |
| **Internal Lifecycle** | `Uninitialized` (before any `bootstrap()` call) → `Loading` (Loader invoked) → `Loaded` (RubricModel constructed, not yet checked) → `Validating` (Validator invoked, only if configured) → `Ready` (a `RubricRepositoryInterface` is available for querying) → *[queried zero or more times via Repository methods, no further state change]* → end of process (state is discarded, **not** persisted, unless a Tier-2 cache per §5 is in place). `Failed` is reachable from `Loading` (Loader error) or `Validating` (strict-policy violation) and is terminal for that `bootstrap()` invocation — the Runtime Foundation, as scoped through Sprint 1, is designed for **immutable-per-process semantics**: once `Ready`, it does not watch reference-data files for changes and does not implicitly reload mid-process. This is a deliberate design choice grounded in QPES's reproducibility principle (§8.5) and the Schema's configuration-immutability rule (§2) — a running rubric's view of its own definition must not silently shift underneath in-flight use; any change to the underlying files takes effect only on the next fresh `Loading` traversal (next process, or an explicit cache invalidation). |
| **Error Conditions** | Same underlying exceptions as §1/§2/§3 (`RubricLoadException`, a strict-validation-failure signal); the *lifecycle-specific* condition is attempting to query a Repository from a `Failed` or pre-`Ready` state, which should be structurally prevented by never handing out a Repository reference until `Ready` is reached (i.e. `bootstrap()` either returns a working Repository or throws — it never returns a partially-initialized one). |

---

## 5. Cache Strategy

Given the current data volume — 19 domains, 74 criteria, 9 active project-type profiles, comfortably under a few hundred kilobytes of JSON in total — the honest, evidence-based answer is that **caching is an optimization to justify with a measured need, not a default to reach for**, echoing WDP's own discipline of never manufacturing precision or complexity the underlying situation doesn't call for. This design therefore presents three tiers and recommends the simplest one for now, while designing the other two so they can be adopted later without any redesign of §1–§4.

| Tier | Description | Cross-request? | Storage | Recommended for Sprint 2 Phase 1? |
|---|---|---|---|---|
| **0 – None (recommended now)** | Every `bootstrap()` call re-invokes the Loader in full. | No (moot) | None | **Yes** — data volume does not currently justify caching complexity; re-parsing ~74 small JSON objects per request is unlikely to be a measurable cost. |
| **1 – In-process memoization** | A static/singleton holder inside the Bootstrap (or a small decorator around the Loader) returns the same `RubricModel` for repeated `bootstrap()` calls *within one PHP process*. | Only under a persistent worker model (PHP-FPM with `pm=static`/`pm=dynamic` reuse, or a Swoole/RoadRunner-style long-running worker) — **not** under classic Apache+mod_php, where every request is already a fresh process and this tier buys nothing. | In-memory (process heap) | Not yet — no current deployment target (per the repo's XAMPP/Apache+mod_php setup) benefits from this tier. Worth revisiting if/when the platform moves to a persistent-worker PHP runtime. |
| **2 – Cross-request persistent cache** | A pre-built, opcode-cache-friendly serialization of the `RubricModel` (e.g. a single generated PHP file of array literals, or an APCu shared-memory entry) keyed by a cache key derived from `configurationVersion`/`schemaVersion` plus the reference-data files' modification times. | Yes, across requests and processes (APCu) or across requests within the same server (generated file, subject to normal PHP file caching/opcache). | APCu (in-memory, shared) or filesystem — **no database**, consistent with the constraint already established in Sprint 1 Phase 7 and not relaxed here. | Not yet — deferred until Tier 0's cost is actually measured and found wanting. |
| **Aspect** | **Design (applies to whichever tier is adopted)** |
| **Responsibility** | Avoid redundant re-loading/re-validating of unchanged reference data, without ever serving stale or silently-mutated rubric content. |
| **Inputs** | The candidate cache key (derived from `configurationVersion`, `schemaVersion`, and/or file modification times of everything `reference-data-registration.json` names) and, for Tier 2, an actual cache backend (APCu extension or filesystem). |
| **Outputs** | A `RubricModel` (or `RubricRepositoryInterface`) served from cache, indistinguishable in shape from one freshly loaded — the cache must never change *what* is returned, only *how fast*. |
| **Dependencies** | Rubric Loader (§1), which the cache wraps/decorates rather than replaces; for Tier 2, the APCu extension or filesystem as an external (non-database) dependency. |
| **Public Interfaces** | No interface change to `RubricLoaderInterface`/`RuntimeBootstrapInterface` is required — a cache is naturally expressed as a decorator implementing `RubricLoaderInterface` itself (wrapping a real Loader), so Bootstrap's dependency on "a `RubricLoaderInterface`" is satisfied identically whether or not caching is present. This design recommends that shape specifically so caching remains fully optional and swappable without touching Bootstrap's own code. |
| **Internal Lifecycle** | On `load()`: compute the cache key → if a fresh entry exists, return it; otherwise delegate to the wrapped real Loader, store the result under that key, and return it. |
| **Error Conditions** | Stale cache (files changed but key unchanged, or key computation itself is wrong) — mitigated by including file modification times in the key, never relying on `configurationVersion` alone until Chapter 6-era versioning discipline is actually in force. Cache backend failure/corruption (e.g. APCu unavailable or entry unreadable) → fall back to the wrapped real Loader rather than failing the whole bootstrap; caching must only ever be a performance layer, never a reliability dependency. |

---

## 6. Error Handling Strategy

This is a cross-cutting policy, not a single component — it governs how every component in §1–§5 signals failure, building on the two exceptions Phase 7 already defined.

**Guiding distinction:** an **engine defect or misconfiguration** (a bug, a missing dependency, an unreadable file, a broken manifest) is fundamentally different from a **rubric-content finding** (a rule violation reported by the Validator Engine). The former must fail loudly and stop the caller from proceeding on bad data; the latter is normal, inspectable data — a `ValidationViolation` — never an exception. This mirrors QPES's own posture throughout: it never treats "the submission has a problem" as a system failure, and this Rubric Engine should not treat "the rubric definition has a rule violation" as one either.

| Aspect | Design |
|---|---|
| **Responsibility** | Provide one coherent exception hierarchy spanning Loader, Validator, and Bootstrap failures, and a clear rule for which failures propagate as exceptions versus which are represented as data. |
| **Inputs** | Every failure condition enumerated in §1–§5's "Error Conditions" rows. |
| **Outputs** | A small, purpose-specific exception hierarchy (design recommendation, extending what Phase 7 already declared): a common base (e.g. `RubricEngineException`, extending PHP's `\RuntimeException`) with: `RubricLoadException` (**exists**, Phase 7 — I/O, parse, or structural-resolution failure during loading); `RubricVersionIncompatibleException` (**new** — a pre-flight version/compatibility failure, distinguishable from a generic load failure so callers can tell "the package is the wrong version" from "a file is missing or malformed"); `RubricValidationFailedException` (**new** — raised only by Bootstrap under a *strict* policy, carrying the `ValidationResult` that caused it, so the caller never has to separately re-fetch it); `RubricEngineConfigurationException` (**new** — a programming-error-class exception for invalid wiring, e.g. a strict policy configured with no Validator, deliberately modeled closer to a `\LogicException` than a `\RuntimeException` since it signals a defect in how the engine was assembled, not a data problem). `RubricElementNotFoundException` (**exists**, Phase 7, currently unused — see the open item below) remains reserved for a possible future strict/throwing counterpart to the Repository's current nullable `find*()` methods; this design does not currently activate it and flags that as an explicit open question for whoever implements §1–§3, rather than silently leaving it dead code without comment. |
| **Dependencies** | `runtime/Exception/*` (extends what exists), `runtime/Validation/ValidationResult` (attached to `RubricValidationFailedException`). |
| **Public Interfaces** | No new interface — exceptions are concrete classes, consumed via normal PHP `catch` blocks by whatever code eventually calls `bootstrap()`. |
| **Internal Lifecycle** | N/A (this is a policy, not a stateful component) — but the intended *call-site* pattern is: Loader failures and pre-flight version failures are allowed to propagate unmodified (or wrapped with added context, never swallowed) up through Bootstrap; a strict-policy validation failure is *converted* by Bootstrap into `RubricValidationFailedException` rather than left as a plain `ValidationResult` the caller might forget to check; a permissive-policy validation failure never throws at all. |
| **Error Conditions** | This section *is about* error conditions; its own failure mode would be inconsistency — e.g. two components independently inventing overlapping exception types for the same underlying condition. The mitigation is exactly this document: one hierarchy, designed once, referenced by every component above rather than each inventing its own. |

**Fail-fast, no partial loads:** per §1, a single malformed or missing reference-data file aborts the *entire* load rather than producing a `RubricModel` silently missing that file's content. A rubric engine that quietly operated on an incomplete domain/criteria set would be a far worse outcome (silent corruption, undermining QPES §8.5's reproducibility guarantee) than a loud, specific failure naming exactly which file and field caused it.

---

## 7. Component Dependency Graph

```mermaid
graph TD
    subgraph Sprint1_Data["Sprint 1 data (unchanged)"]
        TAX["taxonomy/*.json<br/>(compiled into enums; not a runtime load input)"]
        DOM["reference-data/domains/domains.json"]
        CRIT["reference-data/criteria/*.json (19)"]
        PT["reference-data/project-types/*.json<br/>(9 ACTIVE only)"]
        VAL["validation/*.json<br/>(94 rules, 8 files + rule-index.json)"]
        REG["assembly/registry/*.json<br/>(package-manifest, package-version-metadata,<br/>component/runtime/reference-data/validation registries)"]
    end

    subgraph Sprint1_Runtime["Sprint 1 runtime/ (unchanged)"]
        ENUM["Enum/*<br/>(DomainId, ProjectTypeId, SourceClassification,<br/>CriterionStatus, ApplicabilityStatus)"]
        MODEL["Model/DomainModel, CriterionModel,<br/>ProjectTypeModel"]
        RMODEL["Model/RubricModel<br/>(implements RubricRepositoryInterface)"]
        ILOAD["Contract/RubricLoaderInterface"]
        IVALID["Contract/RubricValidatorInterface"]
        IREPO["Contract/RubricRepositoryInterface"]
        IBOOT["Contract/RuntimeBootstrapInterface"]
        VRESULT["Validation/ValidationResult,<br/>ValidationViolation"]
        EXC["Exception/RubricLoadException,<br/>RubricElementNotFoundException"]
    end

    subgraph Sprint2_Design["Sprint 2 Phase 1 (designed, not implemented)"]
        LOADER["Rubric Loader<br/>(implements RubricLoaderInterface)"]
        SVAL["StructuralValidator"]
        CVAL["CrossReferenceValidator"]
        PVAL["PlaceholderIntegrityValidator"]
        VVAL["VersionCompatibilityValidator"]
        RVAL["Validator Engine<br/>(implements RubricValidatorInterface)"]
        CACHE["Cache Strategy<br/>(optional decorator of RubricLoaderInterface)"]
        BOOT["Runtime Bootstrap<br/>(implements RuntimeBootstrapInterface)"]
        LIFECYCLE["Runtime Lifecycle<br/>(state discipline around Bootstrap)"]
        ERR["Error Handling Strategy<br/>(cross-cutting exception hierarchy)"]
    end

    REG -->|manifest: which files to load| LOADER
    DOM --> LOADER
    CRIT --> LOADER
    PT --> LOADER
    ENUM --> LOADER
    MODEL --> LOADER
    LOADER -->|constructs| RMODEL
    LOADER -->|implements| ILOAD
    LOADER -->|throws on failure| EXC

    VAL -->|authoring specification| SVAL
    VAL --> CVAL
    VAL --> PVAL
    VAL --> VVAL
    REG -->|coverage self-audit| RVAL
    RMODEL -->|read-only input| RVAL
    SVAL --> RVAL
    CVAL --> RVAL
    PVAL --> RVAL
    VVAL --> RVAL
    RVAL -->|implements| IVALID
    RVAL -->|returns| VRESULT

    CACHE -->|decorates| ILOAD
    CACHE -.->|Tier 2 only| LOADER

    BOOT -->|depends on| ILOAD
    BOOT -->|depends on, optional| IVALID
    BOOT -->|may call through| CACHE
    BOOT -->|returns| IREPO
    BOOT -->|implements| IBOOT
    REG -->|pre-flight version check| BOOT

    RMODEL -.->|implements| IREPO

    LIFECYCLE -->|wraps state transitions of| BOOT
    ERR -.->|governs failure signaling for| LOADER
    ERR -.-> RVAL
    ERR -.-> BOOT
```

| From (depends on →) | To | Nature of dependency |
|---|---|---|
| Rubric Loader | `assembly/registry/reference-data-registration.json`, `package-version-metadata.json` | Manifest / pre-flight data |
| Rubric Loader | `reference-data/domains/domains.json`, `reference-data/criteria/*.json` (19), `reference-data/project-types/*.json` (9 active) | Content to parse |
| Rubric Loader | `runtime/Enum/*`, `runtime/Model/*`, `runtime/Exception/RubricLoadException`, `runtime/Contract/RubricLoaderInterface` | Construction targets / contract implemented |
| Validator Engine (+ 4 sub-validators) | `validation/*.json` (94 rules) | Authoring specification (not parsed at runtime, except optionally for coverage self-audit against `validation-catalog-registration.json`) |
| Validator Engine | `runtime/Model/*` (read-only), `runtime/Validation/*`, `runtime/Contract/RubricValidatorInterface` | Input shape / output shape / contract implemented |
| Cache Strategy | `RubricLoaderInterface` | Decorates (wraps a real Loader; itself satisfies the same interface) |
| Runtime Bootstrap | `RubricLoaderInterface`, `RubricValidatorInterface` (optional), Cache Strategy (optional), `RubricRepositoryInterface`, `RuntimeBootstrapInterface`, `package-manifest.json`/`package-version-metadata.json` | Orchestration only — no loading or validation logic of its own |
| Runtime Lifecycle | Runtime Bootstrap, Cache Strategy | State discipline wrapping Bootstrap's behavior across a process's life |
| Error Handling Strategy | Loader, Validator Engine, Bootstrap | Cross-cutting — defines the exception hierarchy each of the above raises into |
| `RubricModel` | `RubricRepositoryInterface` | Already-implemented (Phase 7) — the terminal, consumer-facing surface every path above ultimately produces |

**Explicit confirmation — no dependency on future-Sprint artifacts.** None of the seven designed components reference, require, or assume the existence of: the Evaluation Engine, any AI/LLM integration, Chapter 6 weights/scores/aggregation formulas, any API layer, or any database. The Cache Strategy's Tier 2 option uses APCu or the filesystem, deliberately not a database, consistent with the constraint already established in Sprint 1 Phase 7 and left unrelaxed here.

---

## Summary of open items deliberately left for implementation, not resolved here

1. Whether `RubricElementNotFoundException` gains a caller (a strict `get*()` Repository API) or remains reserved.
2. Whether Bootstrap wraps a propagated `RubricLoadException` with additional context or lets it pass through unmodified.
3. The exact cache key composition for a future Tier 2 cache, if and when data volume or measured latency justifies adopting it.
4. The concrete class names and namespace placement for the Loader, the four sub-validators, and Bootstrap (this document fixes their *responsibilities and contracts*, not their file layout).

No code was written, no existing Sprint 1 file was modified, and no weight, score, evaluator assignment, or AI integration was introduced anywhere in this design. Stopped after Sprint 2 Phase 1 as instructed.
