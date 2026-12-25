<?php
/** Topic => [pattern, second pattern that must also match or '', question in ai_faq_pack() per language]. */
const FAQ_TOPICS = [
    'emergency' => ['(?:emergency|urgent|helpline|rescue) (?:phone |contact )?(?:numbers?|contacts?)|numbers? for emergency|ایمرجنسی (?:کا |کے )?نمبر\p{L}*|ریسکیو (?:کا )?نمبر', '',
        ['en' => 'Emergency numbers in DI Khan', 'ur' => 'ایمرجنسی نمبرز', 'roman_ur' => 'emergency numbers kya hain']],
    'pesco' => ['bijli|electricity|pesco|wapda|load ?shedding|transformer|light (?:nahi|nahin|nhi|chali|gayi|gai)|ٹرانسفارمر|بجلی|پیسکو|واپڈا|لوڈ ?شیڈنگ', 'complain\w*|shikayat|bill|wrong|fault|helpline|numbers?|شکایت|بل|نمبر|ہیلپ لائن|kharab|jal|ghante|خراب|جل',
        ['en' => 'How to complain about PESCO electricity bill or load shedding in DI Khan?', 'ur' => 'بجلی کی شکایت کہاں درج کروائیں؟', 'roman_ur' => 'bijli ki shikayat kahan karein']],
    'lost_cnic' => ['cnic|(?:id|identity|shanakhti) card|شناختی کارڈ', 'lost|gum\w*|kho\w*|stolen|chori|گم|کھو|چوری',
        ['en' => 'I lost my CNIC', 'ur' => 'شناختی کارڈ گم ہو گیا ہے', 'roman_ur' => 'CNIC gum ho gaya hai']],
    'cnic' => ['cnic|nadra|(?:id|identity|shanakhti) card|نادرا|شناختی کارڈ', '',
        ['en' => 'How to renew CNIC in DI Khan?', 'ur' => 'شناختی کارڈ کی تجدید کیسے کروائیں؟', 'roman_ur' => 'CNIC renew karwane ka tarika']],
    'domicile' => ['domicile|ڈومیسائل', '',
        ['en' => 'How to apply for domicile certificate in DI Khan?', 'ur' => 'ڈی آئی خان میں ڈومیسائل کیسے بنوائیں؟', 'roman_ur' => 'domicile banwane ka tarika']],
    'license' => ['driving licen[cs]e|ڈرائیونگ لائسنس', '',
        ['en' => 'How to get a driving license in DI Khan?', 'ur' => 'ڈرائیونگ لائسنس کیسے بنوائیں؟', 'roman_ur' => 'driving license banwane ka tarika']],
    'passport' => ['passport(?! (?:size|photo))|پاسپورٹ(?! (?:سائز|تصویر))', '',
        ['en' => 'How to apply for passport in DI Khan?', 'ur' => 'پاسپورٹ کیسے بنوائیں؟', 'roman_ur' => 'passport banwane ka tarika']],
    'bhakkar' => ['bhakkar|بھکر', 'far|distance|near|kms?|door|dur|fasla|دور|فاصلہ|قریب',
        ['en' => 'Are Bhakkar and Dera Ismail Khan near each other?', 'ur' => 'بھکر ڈی آئی خان سے کتنی دور ہے؟', 'roman_ur' => 'bhakkar DI Khan se kitna door hai']],
    'add_business' => ['(?:add|list|register|put) (?:my|our|a) (?:\w+ )?(?:shop|business|clinic|store|restaurant|school)|(?:apn[aiy]|mer[aiy]) (?:dukan|karobar|business|shop|clinic)|(?:اپن[ایے]|میر[ایے]) (?:دکان|کاروبار|کلینک)',
        'add|list|register|put|daal\w*|dal\w*|shamil|darj|درج|شامل|رجسٹر|ڈال\p{L}*',
        ['en' => 'How do I add my business to this website?', 'ur' => 'اپنا کاروبار یہاں کیسے درج کروں؟', 'roman_ur' => 'apna karobar yahan kaise add karoon']],
];

/** The admin-approved answer for a well-known topic however it is worded, or null. An edited pinned answer wins over the pack. */
function faq_answer(string $q): ?string
{
    $norm = assistant_normalize($q);
    $has = function (string $re) use ($norm): bool { return (bool)preg_match('/(?<![\p{L}\p{N}])(?:' . $re . ')(?![\p{L}\p{N}])/u', $norm); };
    foreach (FAQ_TOPICS as [$re, $also, $keys]) {
        if (!$has($re) || ($also !== '' && !$has($also))) continue;
        $key = $keys[ai_detect_lang($q)];
        $st = db()->prepare('SELECT answer FROM ai_answers WHERE q_hash = ? AND pinned = 1');
        $st->execute([hash('sha256', assistant_normalize(ai_scrub($key)))]);
        $saved = $st->fetchColumn();
        return $saved !== false ? $saved : (array_column(ai_faq_pack(), 1, 0)[$key] ?? null);
    }
    return null;
}
