<?php
/** Topic => [pattern, second pattern that must also match or '', question in ai_faq_pack() per language]. */
const FAQ_TOPICS = [
    'gas' => ['gas|sngpl|گیس', 'complain\w*|shikayat|bill|helpline|number|pressure|nahi|شکایت|بل|نمبر|ہیلپ لائن|پریشر|نہیں',
        ['en' => 'How do I complain about gas?', 'ur' => 'گیس کی شکایت کہاں کروں؟', 'roman_ur' => 'gas ki shikayat kahan karein']],
    'birth' => ['birth certificate|janam (?:parchi|certificate)|برتھ سرٹیفکیٹ|پیدائش(?:ی)? (?:کا )?سرٹیفکیٹ', '',
        ['en' => 'How to get a birth certificate in DI Khan?', 'ur' => 'پیدائش کا سرٹیفکیٹ کیسے بنوائیں؟', 'roman_ur' => 'birth certificate kaise banwayen']],
    'marriage' => ['marriage (?:certificate|registration)|nikah ?nama|نکاح ?نامہ|شادی کا سرٹیفکیٹ|میرج سرٹیفکیٹ', '',
        ['en' => 'How do I get a marriage certificate?', 'ur' => 'نکاح نامہ یا میرج سرٹیفکیٹ کیسے بنوائیں؟', 'roman_ur' => 'marriage certificate kaise banwayen']],
    'emergency' => ['(?:emergency|urgent|rescue) (?:phone |contact )?(?:numbers?|contacts?)|numbers? for emergency|ایمرجنسی (?:کا |کے )?نمبر\p{L}*|ریسکیو (?:کا )?نمبر', '',
        ['en' => 'Emergency numbers in DI Khan', 'ur' => 'ایمرجنسی نمبرز', 'roman_ur' => 'emergency numbers kya hain']],
    'pesco' => ['bijli|electricity|pesco|wapda|load ?shedding|transformer|light (?:nahi|nahin|nhi|chali|gayi|gai)|ٹرانسفارمر|بجلی|پیسکو|واپڈا|لوڈ ?شیڈنگ', 'complain\w*|shikayat|bill|wrong|fault|helpline|numbers?|شکایت|بل|نمبر|ہیلپ لائن|kharab|jal|ghante|خراب|جل',
        ['en' => 'How to complain about PESCO electricity bill or load shedding in DI Khan?', 'ur' => 'بجلی کی شکایت کہاں درج کروائیں؟', 'roman_ur' => 'bijli ki shikayat kahan karein']],
    'lost_cnic' => ['cnic|(?:id|identity|shanakhti) card|شناختی کارڈ', 'lost|gum\w*|kho\w*|stolen|chori|گم|کھو|چوری',
        ['en' => 'I lost my CNIC', 'ur' => 'شناختی کارڈ گم ہو گیا ہے', 'roman_ur' => 'CNIC gum ho gaya hai']],
    'cnic' => ['cnic|nadra|(?:id|identity|shanakhti) card|نادرا|شناختی کارڈ', '',
        ['en' => 'How to renew CNIC in DI Khan?', 'ur' => 'شناختی کارڈ کی تجدید کیسے کروائیں؟', 'roman_ur' => 'CNIC renew karwane ka tarika']],
    'medicine' => ['(?:what|which) (?:medicines?|tablets?|dose)|medicine should i|should i take|(?:kon ?si|kaun ?si|kya) (?:dawai|dawa|dwai|goli)|(?:کون سی|کونسی|کیا) (?:دوا|دوائی|گولی)|(?:دوا|دوائی) (?:بتائیں|بتاؤ|بتا دیں)', '',
        ['en' => 'What medicine should I take?', 'ur' => 'کون سی دوا لوں؟', 'roman_ur' => 'konsi dawai loon']],
    'history' => ['how old is (?:the city|di khan|dik|dera)|history of (?:the |this )?(?:city|dera|di khan|dik)|(?:city|di khan|dera ismail khan|dik|shehr) (?:ki |ka |s )?(?:history|tareekh|tarikh)|(?:ڈیرہ اسماعیل خان|ڈی آئی خان|شہر) کی (?:تاریخ|ہسٹری)', '',
        ['en' => 'History of Dera Ismail Khan', 'ur' => 'ڈیرہ اسماعیل خان کی تاریخ', 'roman_ur' => 'DI Khan ki tareekh']],
    'safety' => ['safe|safety|security situation|محفوظ|mehfooz', 'di khan|dik|dera ismail khan|travel|city|safar|shehr|ڈی آئی خان|ڈیرہ اسماعیل خان|سفر|شہر',
        ['en' => 'Is it safe to travel to DI Khan?', 'ur' => 'کیا ڈی آئی خان کا سفر محفوظ ہے؟', 'roman_ur' => 'kya DI Khan ka safar safe hai']],
    'about' => ['who are you|what can you do|what do you do|are you (?:a |an )?(?:human|robot|bot|ai|real)|(?:aap|tum) (?:kaun|kon) (?:ho|hain|hai)|(?:aap|tum) kya kar sakt\w*|(?:آپ|تم) کون (?:ہیں|ہو)|(?:آپ|تم) کیا کر سکت\p{L}*', '',
        ['en' => 'Who are you and what can you do?', 'ur' => 'آپ کون ہیں اور کیا کر سکتے ہیں؟', 'roman_ur' => 'aap kaun hain aur kya kar sakte hain']],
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

/** Added when someone asks where an office is: the answers say what to do there, not the street. */
const FAQ_NO_ADDRESS = [
    'en' => 'We do not have the exact address of this office yet.',
    'ur' => 'اس دفتر کا درست پتہ ابھی ہمارے پاس موجود نہیں۔',
    'roman_ur' => 'Is daftar ka durust pata abhi hamare paas nahi hai.',
];

/** Added when someone asks what a document costs or how long it takes. */
const FAQ_NO_FEE = [
    'en' => 'We do not have the current fee or how long it takes. Please ask the office.',
    'ur' => 'موجودہ فیس یا لگنے والا وقت ہمارے پاس نہیں ہے۔ دفتر سے پوچھ لیں۔',
    'roman_ur' => 'Maujooda fees ya lagne wala waqt hamare paas nahi hai. Daftar se pooch lein.',
];

/** The admin-approved answer for a well-known topic however it is worded, or null. An edited pinned answer wins over the pack. */
function faq_answer(string $q): ?string
{
    $norm = assistant_normalize($q);
    $has = function (string $re) use ($norm): bool { return (bool)preg_match('/(?<![\p{L}\p{N}])(?:' . $re . ')(?![\p{L}\p{N}])/u', $norm); };
    foreach (FAQ_TOPICS as $topic => [$re, $also, $keys]) {
        if (!$has($re) || ($also !== '' && !$has($also))) continue;
        $lang = ai_detect_lang($q);
        $key = $keys[$lang];
        $st = db()->prepare('SELECT answer FROM ai_answers WHERE q_hash = ? AND pinned = 1');
        $st->execute([hash('sha256', assistant_normalize(ai_scrub($key)))]);
        $saved = $st->fetchColumn();
        $answer = $saved !== false ? $saved : (array_column(ai_faq_pack(), 1, 0)[$key] ?? null);
        $where = in_array($topic, ['passport', 'cnic', 'license', 'domicile'], true) && $has('where|address|location|kahan|kidhar|کہاں|کدھر|پتہ');
        if ($answer !== null && in_array($topic, ['passport', 'cnic', 'lost_cnic', 'license', 'domicile', 'birth', 'marriage'], true) && $has('fees?|cost|how much|how long|how many days|kitne din|فیس|کتنے دن')) return $answer . "\n" . FAQ_NO_FEE[$lang];
        return $answer !== null && $where ? $answer . "\n" . FAQ_NO_ADDRESS[$lang] : $answer;
    }
    return null;
}
