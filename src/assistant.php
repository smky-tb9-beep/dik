<?php
/** Lower-case, unify Arabic letter forms to Urdu, drop diacritics/tatweel and punctuation (keeps + and - for blood groups). */
function assistant_normalize(string $q): string
{
    $q = mb_strtolower($q, 'UTF-8');
    $q = strtr($q, ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', 'ة' => 'ہ', 'ۀ' => 'ہ', 'أ' => 'ا', 'إ' => 'ا']);
    $q = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $q);          // harakat, superscript alef, tatweel
    $q = preg_replace('/[^\p{L}\p{N}\s+\-]/u', ' ', $q);                         // punctuation incl. ؟ ۔ ،
    return trim(preg_replace('/\s+/u', ' ', $q));
}

/** Does $phrase occur in $text as whole word(s)? Unicode-aware (no \b, which fails for Urdu). */
function assistant_has(string $text, string $phrase): bool
{
    return (bool)preg_match('/(?<![\p{L}\p{N}])' . preg_quote($phrase, '/') . '(?![\p{L}\p{N}])/u', $text);
}

function assistant_remove(string $text, string $phrase): string
{
    return trim(preg_replace('/\s+/u', ' ', preg_replace('/(?<![\p{L}\p{N}])' . preg_quote($phrase, '/') . '(?![\p{L}\p{N}])/u', ' ', $text)));
}

/** First synonym (longest phrases first) from $words found in $text, or null. */
function assistant_find(string $text, array $words): ?string
{
    usort($words, function ($a, $b) { return mb_strlen($b) <=> mb_strlen($a); });
    foreach ($words as $w) {
        if (assistant_has($text, $w)) return $w;
    }
    return null;
}

/**
 * Pure: question -> ['intent', 'category', 'blood_group', 'item', 'terms'].
 * intent: listings | donors | mandi | prayer | weather | jobs | notices | unknown.
 */
function assistant_parse(string $q): array
{
    $lex = assistant_lexicon();
    $text = assistant_normalize($q);
    $out = ['intent' => 'unknown', 'category' => null, 'blood_group' => null, 'item' => null, 'terms' => ''];

    // Blood group: "o+", "ab -", "b positive", or Urdu "او پازیٹو"
    if (preg_match('/(?<![\p{L}])(ab|a|b|o)\s*(\+|-|positive|pos|negative|neg)(?![\p{L}])/u', $text, $m)) {
        $out['blood_group'] = strtoupper($m[1]) . (in_array($m[2], ['+', 'positive', 'pos'], true) ? '+' : '-');
        $text = trim(str_replace($m[0], ' ', $text));
    } else {
        foreach ($lex['blood_signs'] as $signWord => $sign) {
            foreach ($lex['blood_letters'] as $letterWord => $letter) {
                $phrase = $letterWord . ' ' . $signWord;
                if (assistant_has($text, $phrase)) {
                    $out['blood_group'] = $letter . $sign;
                    $text = assistant_remove($text, $phrase);
                    break 2;
                }
            }
        }
    }

    $hit = function (string $key) use (&$text, $lex): bool {
        $w = assistant_find($text, $lex[$key]);
        if ($w === null) return false;
        $text = assistant_remove($text, $w);
        return true;
    };

    $donorWord = $hit('donors');
    $item = null;
    foreach ($lex['items'] as $name => $syn) {
        $w = assistant_find($text, $syn);
        if ($w !== null) {
            $item = $name;
            $text = assistant_remove($text, $w);
            break;
        }
    }
    $priceWord = $hit('mandi');
    $prayer = $hit('prayer');
    $weather = $hit('weather');
    $jobs = $hit('jobs');
    $notices = $hit('notices');

    // category: longest synonym across all categories wins ("medical store" beats "store")
    $best = null;
    foreach ($lex['categories'] as $cat => $syn) {
        foreach ($syn as $w) {
            $cands = [$w];
            if (!preg_match('/\p{Arabic}/u', $w)) $cands[] = $w . 's';   // simple English/Roman plural
            foreach ($cands as $c) {
                if (assistant_has($text, $c) && ($best === null || mb_strlen($c) > mb_strlen($best[1]))) $best = [$cat, $c];
            }
        }
    }
    if ($best) {
        $out['category'] = $best[0];
        $text = assistant_remove($text, $best[1]);
    }

    // what is left (minus stop words and stray +/-) becomes free search terms, e.g. an area or a name
    $words = array_filter(explode(' ', $text), function ($w) use ($lex) {
        return $w !== '' && !in_array($w, $lex['stop'], true) && !preg_match('/^[+\-]+$/', $w);
    });
    $out['terms'] = implode(' ', $words);

    if ($out['blood_group'] !== null || $donorWord) $out['intent'] = 'donors';
    elseif ($item !== null || $priceWord) $out['intent'] = 'mandi';
    elseif ($prayer) $out['intent'] = 'prayer';
    elseif ($weather) $out['intent'] = 'weather';
    elseif ($jobs) $out['intent'] = 'jobs';
    elseif ($notices) $out['intent'] = 'notices';
    elseif ($out['category'] !== null || $out['terms'] !== '') $out['intent'] = 'listings';
    $out['item'] = $item;
    return $out;
}
