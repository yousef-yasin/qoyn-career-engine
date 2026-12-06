<?php

declare(strict_types=1);

namespace Qoyn\RubricEngine\Evidence\Classification;

use Qoyn\RubricEngine\Evidence\Enum\EvidenceType;
use Qoyn\RubricEngine\Evidence\SubmissionArtifact;

/**
 * A deterministic, rule-based EvidenceClassifierInterface implementation:
 * classifies a discovered file by filename pattern and extension only -
 * never by reading or interpreting its content, which would begin to cross
 * into evaluation (explicitly excluded from this phase).
 *
 * Rules are checked in a fixed priority order (most specific filename
 * pattern first, generic extension last) so that, e.g., a file named
 * "benchmark_results.json" classifies as ComparativeBenchmarkEvidence
 * rather than the generic "structural config" bucket a bare ".json"
 * extension would otherwise suggest.
 *
 * Human-Observed Evidence (QRS Ch.4 §4.0.2 category 5) has no discoverable
 * file signature by nature - it requires a live or recorded human
 * observation (a presentation, an interview) - so this classifier
 * deliberately never returns HumanObservedEvidence; that Evidence Type can
 * only ever be supplied through a future, non-file-discovery collection
 * mechanism, consistent with several QRS Chapter 4 criteria (e.g. Oral /
 * Presentation Communication, Role / Leadership Distribution) whose
 * Required Evidence is Human-Observed only.
 *
 * This is a best-effort MVP classification, not a claim of perfect
 * accuracy - a deliberately simple, deterministic, and fully documented
 * starting point that a future Sprint may extend with additional rules or
 * additional classifiers (this class is one EvidenceClassifierInterface
 * implementation among potentially several, per that interface's own
 * extension-point framing).
 */
final class ExtensionBasedEvidenceClassifier implements EvidenceClassifierInterface
{
    /** @var array<int, array{pattern: string, type: EvidenceType}> */
    private const FILENAME_PATTERN_RULES = [
        ['pattern' => '/^\.git$/i', 'type' => EvidenceType::ProcessProvenanceEvidence],
        ['pattern' => '/benchmark/i', 'type' => EvidenceType::ComparativeBenchmarkEvidence],
        ['pattern' => '/leaderboard/i', 'type' => EvidenceType::ComparativeBenchmarkEvidence],
        ['pattern' => '/(test[-_]?results?|junit|test[-_]?report)/i', 'type' => EvidenceType::BehavioralExecutionEvidence],
        ['pattern' => '/(ci[-_]?output|build[-_]?log)/i', 'type' => EvidenceType::BehavioralExecutionEvidence],
        ['pattern' => '/^(readme|license|changelog|contributing)(\.|$)/i', 'type' => EvidenceType::DocumentaryEvidence],
    ];

    /** @var array<string, EvidenceType> extension (without dot, lowercase) => EvidenceType */
    private const EXTENSION_RULES = [
        // Structural Evidence: source code and configuration.
        'php' => EvidenceType::StructuralEvidence,
        'py' => EvidenceType::StructuralEvidence,
        'js' => EvidenceType::StructuralEvidence,
        'ts' => EvidenceType::StructuralEvidence,
        'jsx' => EvidenceType::StructuralEvidence,
        'tsx' => EvidenceType::StructuralEvidence,
        'java' => EvidenceType::StructuralEvidence,
        'c' => EvidenceType::StructuralEvidence,
        'cpp' => EvidenceType::StructuralEvidence,
        'h' => EvidenceType::StructuralEvidence,
        'cs' => EvidenceType::StructuralEvidence,
        'go' => EvidenceType::StructuralEvidence,
        'rb' => EvidenceType::StructuralEvidence,
        'html' => EvidenceType::StructuralEvidence,
        'css' => EvidenceType::StructuralEvidence,
        'sql' => EvidenceType::StructuralEvidence,
        'json' => EvidenceType::StructuralEvidence,
        'yml' => EvidenceType::StructuralEvidence,
        'yaml' => EvidenceType::StructuralEvidence,
        'xml' => EvidenceType::StructuralEvidence,
        'ipynb' => EvidenceType::StructuralEvidence,

        // Documentary Evidence: written explanatory content.
        'md' => EvidenceType::DocumentaryEvidence,
        'txt' => EvidenceType::DocumentaryEvidence,
        'pdf' => EvidenceType::DocumentaryEvidence,
        'docx' => EvidenceType::DocumentaryEvidence,
        'doc' => EvidenceType::DocumentaryEvidence,
        'rtf' => EvidenceType::DocumentaryEvidence,

        // Behavioral/Execution Evidence: recorded execution output.
        'log' => EvidenceType::BehavioralExecutionEvidence,
    ];

    public function classify(SubmissionArtifact $artifact): ?EvidenceType
    {
        $filename = basename($artifact->relativePath);

        foreach (self::FILENAME_PATTERN_RULES as $rule) {
            if (preg_match($rule['pattern'], $filename) === 1) {
                return $rule['type'];
            }
        }

        return self::EXTENSION_RULES[$artifact->extension] ?? null;
    }
}
