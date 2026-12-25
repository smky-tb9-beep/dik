#!/usr/bin/env php
<?php
// Seeds verified D.I. Khan civic & landmark FAQs as pinned 0-token answers in ai_answers.
// Run: php bin/seed_faqs.php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
require __DIR__ . '/../src/app.php';
$added = ai_seed_faqs();
echo "Seeded $added new pinned D.I. Khan FAQ answer(s) (total pack size: " . count(ai_faq_pack()) . ").\n";
