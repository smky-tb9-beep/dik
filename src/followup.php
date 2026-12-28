<?php
/**
 * Follow-up questions ("its phone number", "which one is cheapest", "کوئی اور") answered from the listings of the question
 * before them, never by guessing: that question is answered again and only the asked detail is shown.
 */
const FOLLOWUP_WORDS = [
    'phone' => 'phone number numbers contact call whatsapp fon nambar نمبر فون رابطہ',
    'address' => 'address location located where directions reach map route kahan kidhar pata rasta پتہ پتا کہاں کدھر لوکیشن راستہ',
    'hours' => 'open now close closes closed timing timings hours time when khula khuli khulta band kab sunday کھلا کھلی کھلتا بند ٹائم ٹائمنگ اوقات وقت کب ابھی',
    'price' => 'price prices fee fees cost costs rate rates charges charge fare fares ticket tickets rent cheap cheaper cheapest much long days din kitne kitni kitna qeemat keemat sasta sasti paise lagte lagta فیس قیمت کرایہ سستا سستی کتنے کتنی کتنا ٹکٹ لگتے لگتا',
    'best' => 'best better good acha achha achi behtareen بہترین اچھا اچھی بہتر',
    'closest' => 'closest nearest nearer near qareeb qareebi قریب قریبی نزدیک',
    'more' => 'more another other others else mazeed dusra doosra dusri مزید دوسرا دوسری دوسرے',
    'tomorrow' => 'tomorrow kal کل',
];
const FOLLOWUP_ORDER = ['first' => 0, '1st' => 0, 'pehla' => 0, 'pehle' => 0, 'پہلا' => 0, 'پہلے' => 0, 'second' => 1, '2nd' => 1, 'third' => 2, '3rd' => 2, 'teesra' => 2, 'تیسرا' => 2];
const FOLLOWUP_FILLER = 'it its their them they that this these those there one ones of for the a an is are was what whats which how many do does can could i me my you we get give tell send show please plz any some to in at on and also or not s per head person place places shop shops dukan'
    . ' iska iski iske uska uski uske unka unki unke inka inki inke is us in un ka ki ke ko se sab par pe wahan yahan kya hai hain ho hoga do dein de dena batao bata bataen koi aur bhi mujhe chahiye chaiye bhai konsa konsi kaunsa kaunsi hota hoti'
    . ' اس ان کا کی کے کو سے سب پر میں کیا ہے ہیں ہو ہوگا دیں دو دے بتائیں بتاؤ بتا کوئی اور بھی مجھے چاہیے وہاں یہاں کون سا سی کونسا کونسی یہ وہ دکان جگہ ہوتا ہوتی';

/** Pure: what a question with no subject of its own asks for: [aspect, position or null], or null when it stands alone. */
function followup_aspect(string $q): ?array
{
    static $words = null, $filler = null;
    if ($words === null) {
        $words = [];
        foreach (FOLLOWUP_WORDS as $aspect => $list) $words += array_fill_keys(explode(' ', $list), $aspect);
        $filler = array_flip(explode(' ', FOLLOWUP_FILLER));
    }
    $norm = assistant_normalize($q);
    $found = [];
    $pos = null;
    foreach (explode(' ', $norm) as $w) {
        if (isset(FOLLOWUP_ORDER[$w])) $pos = FOLLOWUP_ORDER[$w];
        elseif (isset($words[$w])) $found[$words[$w]] = true;
        elseif (!isset($filler[$w])) return null;
    }
    foreach (array_keys(FOLLOWUP_WORDS) as $aspect) if (isset($found[$aspect])) return [$aspect, $pos];
    if (preg_match('/^(?:aur koi|koi aur|کوئی اور|اور کوئی)(?: |$)/u', $norm)) return ['more', null];
    return $pos !== null ? ['details', $pos] : null;
}

/** Same shape as assistant_answer(), or null when $q is not a follow-up we can answer from our own data. */
function followup_answer(string $q, ?array $user, ?float $lat, ?float $lng, array $history): ?array
{
    if (town_questions($q)) return null; // a calendar question is never about the last shop
    if (($ask = followup_aspect($q)) === null) return null;
    [$aspect, $pos] = $ask;
    $subject = null;
    $lastReply = '';
    foreach (array_reverse($history) as $turn) {
        $text = is_string($turn['content'] ?? null) ? $turn['content'] : '';
        if (($turn['role'] ?? '') === 'assistant') { $lastReply .= ' ' . $text; continue; }
        if (($turn['role'] ?? '') !== 'user' || assistant_question_error($text) !== null || followup_aspect($text) !== null) continue;
        $subject = $text;
        break;
    }
    if ($subject === null) { // the app sends only the last few messages: ask rather than let the AI guess
        return $history && in_array($aspect, ['phone', 'address', 'hours', 'price', 'details'], true)
            ? ['intent' => 'followup', 'category' => null, 'understood' => true, 'html' => '<p dir="auto">' . e(t('Which place do you mean? Please write its name.')) . '</p>'] : null;
    }

    $base = assistant_answer($subject, $user, true, $lat, $lng);
    if ($base['intent'] === 'weather' && $aspect === 'tomorrow') return assistant_answer('weather tomorrow', $user, true, $lat, $lng);
    if ($aspect === 'tomorrow') return null;
    if (!in_array($base['intent'], ['listings', 'faq', 'multi', 'unknown', 'followup'], true)) return $base; // "eid" then "when"

    $places = [];
    if (!$base['understood']) { // the AI answered: only places it really named
        $places = ai_matched_places($lastReply, ai_context($subject));
    } elseif (preg_match_all('/data-biz-id="(\d+)"/', $base['html'], $m)) {
        $places = array_values(array_filter(array_map('listing_get', array_map('intval', array_unique($m[1])))));
    }
    $say = function (string $text): string { return '<p dir="auto">' . e($text) . '</p>'; };
    $done = function (string $html, array $cards = []) use ($base, $subject, $lat, $lng): array {
        $cards = $cards ? assistant_attach_distances($cards, $subject, $lat, $lng) : [];
        return ['intent' => 'followup', 'category' => $base['category'], 'understood' => true,
            'html' => $html . ($cards ? '<ul class="list">' . implode('', array_map('assistant_card', $cards)) . '</ul>' : '')];
    };
    if ($pos !== null) {
        if (!isset($places[$pos])) return null;
        $places = [$places[$pos]];
    }

    switch ($aspect) {
        case 'phone':
        case 'address':
        case 'details':
            if (!$places) return $done($say(t('We do not have that information yet.')));
            $html = '';
            $missing = [];
            foreach ($places as $b) {
                $address = (string)($b['address'] ?: $b['area']);
                $parts = array_filter($aspect === 'phone' ? [$b['phone']] : ($aspect === 'address' ? [$address] : [$b['phone'], $address, $b['hours']]));
                if ($parts) $html .= $say($b['name'] . ': ' . implode(' · ', $parts));
                else $missing[] = $b['name'];
            }
            if ($missing) {
                $names = implode(lang() === 'ur' ? '، ' : ', ', $missing);
                $html .= $say($aspect === 'phone' ? t('No phone number listed yet for: {names}', ['names' => $names]) : t('No address listed yet for: {names}', ['names' => $names]));
            }
            return $done($html, $places);
        case 'hours':
            if (!$places) return $done($say(t('We do not have that information yet.')));
            $html = '';
            foreach ($places as $b) if ($b['hours']) $html .= $say($b['name'] . ': ' . $b['hours']);
            return $done($html ?: $say(t('We do not have their opening hours yet. Please call before you go.')), $places);
        case 'price':
            $html = '';
            foreach ($places as $b) if (($line = details_price_line($b)) !== null) $html .= $say($b['name'] . ': ' . $line);
            return $done($html ?: $say(t('We do not have prices, fees or how long it takes. Please ask them directly.')), $places);
        case 'best':
            return $places ? $done($say(t('We do not have ratings or prices yet, so these are in no special order.')), $places) : null;
        case 'closest':
            if (!$places) return $done($say(t('We do not have that information yet.')));
            if ($lat === null || $lng === null) return $done($say(t('Turn on your location to see which is closest.')), $places);
            $places = assistant_attach_distances($places, '', $lat, $lng);
            usort($places, function ($a, $b) { return ($a['distance_km'] ?? INF) <=> ($b['distance_km'] ?? INF); });
            return $done($say(t('Closest first:')), $places);
        case 'more':
            $p = assistant_parse($subject);
            if (!$base['understood']) return $done($say(t('We do not have that information yet.')));
            if ($p['intent'] !== 'listings' || $p['specialty'] !== null) return null;
            $near = $p['terms'] === '' && $p['category'] !== null;
            $r = listing_search($p['terms'], $p['category'], 2, 5, $near ? $lat : null, $near ? $lng : null, assistant_kind($subject, $p['category']));
            return $r['items'] ? $done($say(t('Here are more:')), $r['items']) : $done($say(t('That is all we have listed for this.')));
    }
    return null;
}
