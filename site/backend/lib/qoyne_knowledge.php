<?php
/**
 * utbn-backend/lib/qoyne_knowledge.php
 *
 * Loads every .md file in utbn-backend/knowledge/ and parses its simple
 * frontmatter (topic, title, keywords, related_files) plus body text.
 * Modular by design: dropping a new .md file into that folder makes it
 * available immediately -- nothing here needs to change.
 */

function qoyne_knowledge_dir(): string {
    return __DIR__ . '/../knowledge';
}

/**
 * Parses:
 *   ---
 *   key: value
 *   key: value
 *   ---
 *   markdown body...
 */
function qoyne_parse_doc(string $raw): array {
    $meta = ['topic' => '', 'title' => '', 'keywords' => [], 'related_files' => []];
    $body = $raw;

    if (preg_match('/^---\s*\n(.*?)\n---\s*\n(.*)$/s', $raw, $m)) {
        $frontmatter = $m[1];
        $body = trim($m[2]);

        foreach (explode("\n", $frontmatter) as $line) {
            if (strpos($line, ':') === false) continue;
            [$key, $value] = explode(':', $line, 2);
            $key = trim($key);
            $value = trim($value);
            if ($key === 'keywords') {
                $meta['keywords'] = array_values(array_filter(array_map('trim', explode(',', $value))));
            } elseif ($key === 'related_files') {
                $meta['related_files'] = array_values(array_filter(array_map('trim', explode(',', $value))));
            } elseif ($key === 'topic' || $key === 'title') {
                $meta[$key] = $value;
            }
        }
    }

    $meta['body'] = $body;
    return $meta;
}

/**
 * Returns an array of docs: [ ['topic','title','keywords'[],'related_files'[],'body','file'] , ... ]
 * Cached per-request only (no cross-request cache -- the knowledge base is
 * small enough that re-reading it every request keeps things simple and
 * always fresh when a .md file is edited).
 */
function qoyne_load_knowledge(): array {
    $dir = qoyne_knowledge_dir();
    $docs = [];
    if (!is_dir($dir)) return $docs;

    foreach (glob($dir . '/*.md') as $path) {
        $raw = file_get_contents($path);
        if ($raw === false) continue;
        $doc = qoyne_parse_doc($raw);
        $doc['file'] = basename($path);
        if ($doc['topic'] === '') $doc['topic'] = pathinfo($path, PATHINFO_FILENAME);
        $docs[] = $doc;
    }

    return $docs;
}
