<?php
/**
 * Emergencies and crisis messages: fixed, instant answers that never go to the AI. Numbers checked 2026-12-25:
 * 1122 (ambulance and fire, D.I. Khan station), 15 (police), 115 (Edhi), 0304-111-1741 (Rozan counselling).
 */
const URGENT_WORDS = [
    'self_harm' => '(?:kill|hurt|harm|hang)(?:ing)? (?:myself|my self)|cut(?:ting)? myself|(?:wish|if) i (?:was|were) dead|better off dead|tired of living|no point in living|end(?:ing)? my (?:own )?life|take my own life|suicid\w*|(?:want|going) to die|don ?t want to live|do not want to live|no reason to live'
        . '|khud ?kushi|(?:apni|meri) (?:zindagi|jaan) (?:khatam|khatm|le|lena|lay)|zindagi se (?:tang|thak)\w*|(?:marna|mar jana|marne ka dil) (?:chaht[ai]|kar\w*)|(?:jeena|jina) nahi[n]? chaht[ai]'
        . '|خود ?کشی|(?:اپنی|میری) (?:زندگی|جان) (?:ختم|لے|لینا|لینے)|زندگی سے (?:تنگ|تھک)\p{L}*|(?:مرنا|مر جانا) چاہت[ایے]|جینا نہیں چاہت[ایے]',
    'fire' => '(?:is|are|s|caught) (?:on )?fire|there (?:is|s) (?:a )?fire|fire in (?:my|the|our|a)|fire brigade|fire emergency|gas leak\w*'
        . '|aag lag\w*|aag lgi|gas leak|آگ لگ\p{L}*|فائر بریگیڈ|گیس لیک',
    'medical' => 'ambulan\w*|ambulence|heart attack|having a stroke|can ?(?:not|t) breathe|not breathing|unconscious|fainted|bleeding (?:heavily|badly|a lot)|heavy bleeding|snake ?bite|bitten by a snake|poisoned|overdose|drowning'
        . '|(?:had|been in|met with) an? (?:\w+ )?accident|accident ho ga\w*|dil ka (?:dora|daura)|saans nahi\w*|behosh|be hosh|khoon beh\w*|sa+n?p ne ka+t\w*|zeh[ae]r (?:kha|pi)\w*'
        . '|ایمبولینس|ایمبولنس|دل کا دورہ|سانس نہیں|بے ?ہوش|(?:ایکسیڈنٹ|حادثہ) ہو\p{L}*|خون بہہ?|سانپ (?:نے )?کاٹ\p{L}*|زہر (?:کھا|پی)\p{L}*',
    'chest' => 'chest pain|pain in my chest|seen[ae] (?:mein|me|main) (?:\w+ )?dard|سینے میں (?:\p{L}+ )?درد',
    'police' => 'police (?:ka |ki )?(?:number|helpline|contact)|call the police|being (?:robbed|attacked|followed)|robbers?|(?:thief|burglar) in|someone is (?:attacking|beating|following)'
        . '|chor (?:ghus|aa)\w*|dak(?:u|oo)|پولیس (?:کا )?(?:نمبر|ہیلپ لائن)|چور (?:گھس|آ)\p{L}*|ڈاکو',
];

const URGENT_TEXT = [
    'self_harm' => [
        'en' => "I am really sorry you are feeling this way. You are not alone, and help is available.\nPlease talk to someone now: a family member or friend you trust, or Rozan counselling helpline 0304-111-1741.\nIf you are in danger right now, call 1122 or go to the nearest hospital, and stay with someone.",
        'ur' => "مجھے بہت افسوس ہے کہ آپ اس تکلیف سے گزر رہے ہیں۔ آپ اکیلے نہیں ہیں، مدد موجود ہے۔\nابھی کسی سے بات کریں: گھر کا کوئی فرد یا قابل اعتماد دوست، یا روزن کونسلنگ ہیلپ لائن 0304-111-1741۔\nاگر آپ ابھی خطرے میں ہیں تو 1122 پر کال کریں یا قریبی ہسپتال جائیں، اور کسی کے ساتھ رہیں۔",
        'roman_ur' => "Mujhe bohat afsos hai ke aap is takleef se guzar rahe hain. Aap akele nahi hain, madad maujood hai.\nAbhi kisi se baat karein: ghar ka koi fard ya dost, ya Rozan counselling helpline 0304-111-1741.\nAgar aap abhi khatre mein hain to 1122 par call karein ya qareebi hospital jayen, aur kisi ke sath rahein.",
    ],
    'fire' => [
        'en' => "Get everyone out now and do not go back inside. Then call Rescue 1122 (fire and ambulance).\nIf you smell gas, do not touch any switch or flame.",
        'ur' => "فوراً سب کو باہر نکالیں اور واپس اندر نہ جائیں۔ پھر ریسکیو 1122 (آگ اور ایمبولینس) پر کال کریں۔\nاگر گیس کی بو ہو تو کوئی سوئچ یا آگ نہ جلائیں۔",
        'roman_ur' => "Foran sab ko bahar nikalein aur wapas andar na jayen. Phir Rescue 1122 (aag aur ambulance) par call karein.\nAgar gas ki boo ho to koi switch ya aag na jalayen.",
    ],
    'medical' => [
        'en' => "For an ambulance, call Rescue 1122 now, or Edhi 115.\nIf it is life-threatening, do not wait for a reply here: call or go to the nearest hospital emergency.",
        'ur' => "ایمبولینس کے لیے ابھی ریسکیو 1122 یا ایدھی 115 پر کال کریں۔\nاگر جان کا خطرہ ہے تو یہاں جواب کا انتظار نہ کریں: کال کریں یا قریبی ہسپتال کی ایمرجنسی جائیں۔",
        'roman_ur' => "Ambulance ke liye abhi Rescue 1122 ya Edhi 115 par call karein.\nAgar jaan ka khatra hai to yahan jawab ka intezar na karein: call karein ya qareebi hospital ki emergency jayen.",
    ],
    'police' => [
        'en' => "Call the police on 15 now. If anyone is hurt, call Rescue 1122.\nGet to a safe place first if you can.",
        'ur' => "ابھی پولیس کو 15 پر کال کریں۔ اگر کوئی زخمی ہے تو ریسکیو 1122 پر کال کریں۔\nاگر ممکن ہو تو پہلے محفوظ جگہ پر جائیں۔",
        'roman_ur' => "Abhi police ko 15 par call karein. Agar koi zakhmi hai to Rescue 1122 par call karein.\nAgar mumkin ho to pehle mehfooz jagah par jayen.",
    ],
];

/** Pure: 'self_harm' | 'fire' | 'medical' | 'police' | null. */
function urgent_kind(string $q): ?string
{
    $norm = assistant_normalize($q);
    foreach (URGENT_WORDS as $kind => $re) {
        if (!preg_match('/(?<![\p{L}\p{N}])(?:' . $re . ')(?![\p{L}\p{N}])/u', $norm)) continue;
        // "doctor for chest pain" is a search; "I have chest pain" is an emergency
        if ($kind === 'chest' && assistant_find($norm, assistant_lexicon()['categories']['doctor'])) continue;
        return $kind === 'chest' ? 'medical' : $kind;
    }
    return null;
}

/** Pure: answer HTML with every number tappable. */
function urgent_html(string $kind, string $lang): string
{
    $html = '';
    foreach (explode("\n", URGENT_TEXT[$kind][$lang]) as $line) {
        $line = preg_replace_callback('/(?<!\d)(?:0304-111-1741|1122|115|15)(?!\d)/', function ($m) {
            return '<a href="tel:' . str_replace('-', '', $m[0]) . '"><strong dir="ltr">' . $m[0] . '</strong></a>';
        }, e($line));
        $html .= '<p dir="auto">' . $line . '</p>';
    }
    return $html;
}
