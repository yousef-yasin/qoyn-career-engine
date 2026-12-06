<?php
/**
 * utbn-web/api/qoyne_chat.php
 *
 * QOYNE's chat endpoint. Pipeline:
 *   1. Auth check
 *   2. Language detection
 *   3. Retrieval ("semantic search"): score every doc in
 *      utbn-backend/knowledge/*.md against the question (with synonym
 *      expansion), rank them, take the top 3-5 above the relevance
 *      threshold -- no vector embeddings, no external call for this step.
 *   4. Build a grounded prompt: labeled general context + ranked, titled,
 *      deduplicated retrieved documents + the question.
 *   5. Send the prompt to Gemini, replaying the last few turns of this
 *      session's conversation as real multi-turn history so QOYNE has
 *      short-term memory.
 *   6. Return the answer, shaped exactly like before
 *      (ok/answer/lang/matched_files/current_page) so the existing chat UI
 *      (assets/js/qoyne-chat.js) needs no changes.
 *
 * Never sends the question to Gemini without QOYN context attached -- the
 * system instruction explicitly forbids answering outside the provided
 * documentation, and this is re-stated on every turn regardless of history.
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/auth.php';

require_once __DIR__ . '/../../utbn-backend/lib/qoyne_retrieval.php';
require_once __DIR__ . '/../../utbn-backend/lib/qoyne_knowledge.php';
require_once __DIR__ . '/../../utbn-backend/lib/gemini_client.php';

const QOYNE_HISTORY_LIMIT = 10; // last 10 messages (~5 exchanges)
const QOYNE_RETRIEVAL_LIMIT = 5; // top 3-5 relevant docs
const QOYNE_RETRIEVAL_MIN_SCORE = 3;

function qoyne_json_out($arr, int $code = 200) {
    http_response_code($code);
    echo json_encode($arr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    $lang = is_arabic_text(file_get_contents('php://input')) ? 'ar' : 'en';
    qoyne_json_out([
        'ok' => false,
        'answer' => $lang === 'ar'
            ? 'انتهت الجلسة الخاصة بك. سجّل الدخول مرة ثانية ثم اسألني من جديد.'
            : 'Your session has expired. Please sign in again and ask me once more.',
    ], 401);
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
$message = trim((string)($data['message'] ?? ''));
$currentPage = basename((string)($data['current_page'] ?? 'student-dashboard.php'));
$lang = is_arabic_text($message) ? 'ar' : 'en';

if ($message === '') {
    qoyne_json_out([
        'ok' => false,
        'answer' => $lang === 'ar' ? 'اكتب سؤالك أولًا.' : 'Please write a question first.',
    ]);
}

// ---------- Conversation memory (session-based, last N messages) ----------
if (!isset($_SESSION['qoyne_history']) || !is_array($_SESSION['qoyne_history'])) {
    $_SESSION['qoyne_history'] = [];
}
$priorTurns = $_SESSION['qoyne_history'];

// ---------- Retrieval (semantic search over the knowledge base) ----------
$allDocs = qoyne_load_knowledge();
if (empty($allDocs)) {
    qoyne_json_out([
        'ok' => false,
        'answer' => $lang === 'ar' ? 'قاعدة المعرفة غير موجودة حاليًا.' : 'The knowledge base is currently unavailable.',
    ]);
}

$q = norm_text($message);
$qExpanded = expand_query_synonyms($q, qoyne_synonym_map());

$retrieved = qoyne_retrieve_docs($qExpanded, $allDocs, QOYNE_RETRIEVAL_LIMIT, QOYNE_RETRIEVAL_MIN_SCORE);

// Dedup by topic (safety net -- prevents duplicate/overlapping context even
// if a future change to retrieval scoring could otherwise return the same
// document twice).
$seenTopics = [];
$dedupedRetrieved = [];
foreach ($retrieved as $doc) {
    $topic = $doc['topic'] ?? '';
    if ($topic !== '' && isset($seenTopics[$topic])) continue;
    if ($topic !== '') $seenTopics[$topic] = true;
    $dedupedRetrieved[] = $doc;
}
$retrieved = $dedupedRetrieved;

// The general overview doc is background/foundational context, not a
// ranked relevance match -- kept separate and clearly labeled rather than
// silently mixed into the "ranked by relevance" list.
$overviewDoc = null;
foreach ($allDocs as $doc) {
    if (($doc['topic'] ?? '') === 'overview') { $overviewDoc = $doc; break; }
}
$generalContextText = '';
if ($overviewDoc && !isset($seenTopics['overview'])) {
    $generalContextText = trim((string)($overviewDoc['body'] ?? ''));
}

// ---------- Build ranked, titled, deduplicated context blocks ----------
$contextBlocks = [];
$matchedFiles = [];
$rank = 1;
foreach ($retrieved as $doc) {
    $title = (string)($doc['title'] ?? $doc['topic'] ?? '');
    $body = (string)($doc['body'] ?? '');
    $contextBlocks[] = "[{$rank}] Source: {$title}\n{$body}";
    $rank++;
    foreach ((array)($doc['related_files'] ?? []) as $f) {
        if ($f !== '') $matchedFiles[] = $f;
    }
}
$matchedFiles = array_values(array_unique($matchedFiles));
$contextText = implode("\n\n", $contextBlocks);

$currentPageNote = $currentPage
    ? "The student is currently viewing the page: {$currentPage}.\n"
    : '';

$languageInstruction = $lang === 'ar'
    ? 'Respond entirely in Arabic, in a natural, friendly tone.'
    : 'Respond entirely in English, in a natural, friendly tone.';

$generalContextSection = $generalContextText !== ''
    ? "GENERAL PLATFORM CONTEXT (background only, not a specific-topic match):\n{$generalContextText}\n"
    : '';

$retrievedSection = $contextText !== ''
    ? "RETRIEVED DOCUMENTS (ranked by relevance to this question):\n{$contextText}"
    : "RETRIEVED DOCUMENTS (ranked by relevance to this question):\n(none matched this question closely enough)";

$prompt = <<<TXT
You are QOYNE, the AI assistant for the QOYN platform. You answer ONLY using the context provided below.

Strict rules:
- Never answer from your own general knowledge or memory. Never invent a feature, price, policy, or page that is not written in the context below.
- If the context below does not contain the answer, say so honestly and clearly (e.g. "I don't have documented information about that yet"). Do not guess, even if earlier turns in this conversation discussed a related topic.
- Do not claim to know a specific student's personal data (their coin balance, grades, results) -- you only know how features work, not any individual's live data.
- Keep answers concise and directly useful. Use short paragraphs, or a short list when it genuinely helps.
- You may use the recent conversation history for continuity: resolving references like "it" or "that plan", and treating your OWN earlier answers in this same conversation as already-grounded fact (they were grounded in retrieved QOYN context when you said them). Do not introduce a brand-new fact that appears in neither the context below nor your own earlier answers in this conversation. If a follow-up needs information that is in neither place, say so honestly rather than guessing.
- {$languageInstruction}

{$currentPageNote}
{$generalContextSection}
{$retrievedSection}

STUDENT QUESTION:
{$message}
TXT;

// ---------- Call Gemini, with recent conversation history as real multi-turn context ----------
$result = qoyne_gemini_ask($prompt, $priorTurns);

if (!$result['ok']) {
    $errorMessage = $lang === 'ar'
        ? 'تعذّر الوصول إلى خدمة الذكاء الاصطناعي الآن. حاول مرة أخرى بعد قليل.'
        : 'Could not reach the AI service right now. Please try again shortly.';

    if ($result['error'] === 'GEMINI_API_KEY_MISSING') {
        $errorMessage = $lang === 'ar'
            ? 'لم يتم إعداد مفتاح الذكاء الاصطناعي بعد.'
            : 'The AI assistant is not fully configured yet (missing API key).';
    }

    // Do not record failed turns into conversation memory.
    qoyne_json_out([
        'ok' => false,
        'answer' => $errorMessage,
        'lang' => $lang,
        'debug_error' => $result['error'],
    ]);
}

$answerText = trim((string)$result['text']);

// ---------- Update conversation memory (last N messages only) ----------
$_SESSION['qoyne_history'][] = ['role' => 'user', 'text' => $message];
$_SESSION['qoyne_history'][] = ['role' => 'model', 'text' => $answerText];
$_SESSION['qoyne_history'] = array_slice($_SESSION['qoyne_history'], -QOYNE_HISTORY_LIMIT);

qoyne_json_out([
    'ok' => true,
    'answer' => $answerText,
    'lang' => $lang,
    'matched_files' => $matchedFiles,
    'current_page' => $currentPage,
]);
