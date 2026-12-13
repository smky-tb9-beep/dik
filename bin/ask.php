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
    $who = $a['understood'] ? "built-in ({$a['intent']})" : 'AI';
    $text = $a['understood'] ? $a['html'] : (ai_answer($q) ?? '[no AI answer: AI_TOKEN not set, or the request failed; see the PHP error log]');
    $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('</li>', "\n", $text)), ENT_QUOTES, 'UTF-8')));
    echo "Q: $q\n[$who] $text\n\n";
}
