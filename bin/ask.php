<?php
if (PHP_SAPI !== 'cli') exit; // command-line only, never via the web
// Usage: php bin/ask.php "question" ...   or   php bin/ask.php questions.txt (one per line, UTF-8; best for Urdu on Windows)
// Shows who answered each question (built-in or AI) and the answer text. Not rate-limited or logged.
require __DIR__ . '/../src/app.php';
$qs = array_slice($argv, 1);
if (count($qs) === 1 && is_file($qs[0])) $qs = file($qs[0], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
if (!$qs) exit("Usage: php bin/ask.php \"question\" ... | questions.txt\n");
foreach ($qs as $q) {
    $a = assistant_answer($q, null);
    $unanswered = $a['unanswered'] ?? [];
    if (!$a['understood']) {
        $who = 'AI';
        $text = ai_answer($q) ?? '[no AI answer: AI_TOKEN not set, or the request failed; see the PHP error log]';
    } elseif ($unanswered) {
        $aiQ = count($unanswered) === 1
            ? $unanswered[0]
            : implode("\n", array_map(function ($c, $i) { return ($i + 1) . ') ' . $c; }, $unanswered, array_keys($unanswered)));
        $aiPart = ai_answer($aiQ);
        $who = $aiPart !== null ? "built-in ({$a['intent']}) + AI" : "built-in ({$a['intent']})";
        $text = $a['html'] . ($aiPart !== null ? "\n--- AI ---\n" . $aiPart : '');
    } else {
        $who = "built-in ({$a['intent']})";
        $text = $a['html'];
    }
    $text = trim(preg_replace('/[ \t]+/u', ' ', html_entity_decode(strip_tags(str_replace(['</li>', '<hr class="a-sep">', '</p>'], ["\n", "\n---\n", "\n"], $text)), ENT_QUOTES, 'UTF-8')));
    echo "Q: $q\n[$who]\n$text\n\n";
}
