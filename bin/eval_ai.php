#!/usr/bin/env php
<?php
// Offline & optional live evaluation benchmark for the DIS assistant + AI guardrails.
// Run: php bin/eval_ai.php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
require __DIR__ . '/../src/app.php';

$cases = [
    // English, Urdu, and Roman Urdu intent parsing
    ['pharmacy in Saddar', 'listings', 'pharmacy'],
    ['sadar mein medical store', 'listings', 'pharmacy'],
    ['ڈاکٹر کینٹ میں', 'listings', 'doctor'],
    ['best restaurant circular road', 'listings', 'restaurant'],
    ['O+ blood donor needed', 'donors', null],
    ['او پازیٹو خون چاہیے', 'donors', null],
    ['tomato price today', 'mandi', null],
    ['ٹماٹر کی قیمت', 'mandi', null],
    ['aata ka rate', 'mandi', null],
    ['namaz ka waqt', 'prayer', null],
    ['next prayer time', 'prayer', null],
    ['فجر کا وقت', 'prayer', null],
    ['when is eid ul fitr', 'calendar', null],
    ['رمضان کب ہے', 'calendar', null],
    ['weather today', 'weather', null],
    ['موسم کیسا ہے', 'weather', null],
    ['latest jobs in DI Khan', 'jobs', null],
    ['نوکریاں', 'jobs', null],
    ['community notices', 'notices', null],
    ['weather in London', 'unknown', null],
    ['how to apply for domicile in DI Khan', 'listings', null],
    ['cnic renew kaise karwayen', 'listings', null],
];

$passed = 0;
$failed = 0;

$check = function (bool $ok, string $label, string $detail = '') use (&$passed, &$failed): void {
    if ($ok) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "FAIL: $label" . ($detail !== '' ? " ($detail)" : '') . "\n");
    }
};

echo "=== 1. Intent & Category Parsing (" . count($cases) . " cases) ===\n";
foreach ($cases as [$q, $expIntent, $expCat]) {
    $p = assistant_parse($q);
    $ok = $p['intent'] === $expIntent && ($expCat === null || $p['category'] === $expCat);
    $check($ok, "parse('$q')", "got intent={$p['intent']} cat=" . ($p['category'] ?? 'null'));
}

echo "=== 2. Guardrails (PII Scrub, Phone Hallucination, Devanagari Filter) ===\n";
$check(ai_scrub('call 0300-1234567 or a@b.pk') === 'call [phone] or [email]', 'ai_scrub removes phone & email');
$check(ai_phones_ok('Call 0300-1234567', [['phone' => '+92 300 1234567']]) === true, 'ai_phones_ok allows real number');
$check(ai_phones_ok('Call 0333-9999999', [['phone' => '0300-1234567']]) === false, 'ai_phones_ok blocks invented number');
$check(ai_parse(['result' => ['response' => 'فارم भरنا ہوگا']]) === null, 'ai_parse blocks Devanagari');
$check(ai_parse(['result' => ['response' => '<think>internal</think>NADRA دفتر جائیں']]) === 'NADRA دفتر جائیں', 'ai_parse strips <think>');

echo "=== 3. Roman Urdu Variants & Smart Cache Canonicalization ===\n";
$check(in_array('saddar', listing_word_variants('sadar'), true), 'variant: sadar -> saddar');
$check(in_array('hospital', listing_word_variants('haspatal'), true), 'variant: haspatal -> hospital');
$check(whatsapp_url('0300-1234567') === 'https://wa.me/923001234567', 'whatsapp_url mobile');
$check(whatsapp_url('0966-712345') === null, 'whatsapp_url skips landline');
$check(ai_content_words('how to make domicile in DI Khan') === ai_content_words('domicile make DI Khan'), 'smart cache content words match');
$check(ai_content_words('sadar haspatal timing') === ai_content_words('saddar hospital timings'), 'canonical Roman Urdu + plural cache match');

echo "=== 4. Token Efficiency & Precision Helpers ===\n";
$check(ai_detect_lang('Where is NADRA?') === 'en', 'detect lang: en');
$check(ai_detect_lang('nadra office kahan hai') === 'roman_ur', 'detect lang: roman_ur');
$check(ai_detect_lang('نادرا دفتر کہاں ہے') === 'ur', 'detect lang: ur');
$check(ai_local_reply('Salam') !== null, 'local 0-token greeting');
$check(ai_local_reply('Salam, where is NADRA?') === null, 'greeting + question not intercepted');
$sampleHist = [['role' => 'user', 'content' => 'Where is Kashmir Tyre Works?'], ['role' => 'assistant', 'content' => 'Circular Road.']];
$check(ai_is_followup('What is their phone number?', $sampleHist) === true, 'followup detected');
$check(ai_is_followup('How to apply for domicile?', $sampleHist) === false, 'standalone question skips history');
$compactPlace = ai_format_place(['name' => 'Shifa', 'category' => 'pharmacy', 'area' => 'Saddar', 'address' => '', 'phone' => '0300-1234567', 'hours' => '', 'description' => '']);
$check(strpos($compactPlace, ' | -') === false, 'compact place omits empty fields');

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
