<?php
/** Pure: normalized question with Urdu / Roman words swapped for the English ones used in listing names; amounts of money and guest counts dropped. */
function assistant_alias(string $text): string
{
    static $map = [
        'ڈی ایچ کیو' => 'dhq', 'سی ایم ایچ' => 'combined military', 'cmh' => 'combined military', 'مفتی محمود' => 'mufti mehmood', 'mufti mahmood' => 'mufti mehmood',
        'گومل' => 'gomal', 'روز ہوٹل' => 'rose hotel', 'بریانی' => 'restaurant biryani', 'پیزا' => 'pizza', 'سوہن حلوہ' => 'sohan halwa',
        'blood test' => 'lab', 'lab test' => 'lab', 'khoon ka test' => 'lab', 'خون کا ٹیسٹ' => 'lab', 'خون ٹیسٹ' => 'lab', 'بلڈ ٹیسٹ' => 'lab', 'medical laboratory' => 'lab', 'medical lab' => 'lab', 'laboratory' => 'lab', 'لیبارٹری' => 'lab', 'solar panels' => 'solar', 'solar panel' => 'solar', 'سولر' => 'solar', 'advocate lawyer' => 'lawyer', 'lawyers' => 'lawyer', 'wakeel' => 'lawyer', 'وکیل' => 'lawyer',
        'fm radio station' => 'fm', 'radio station' => 'fm', 'fm radio' => 'fm', 'کرائے پر' => 'rent', 'کرایہ پر' => 'rent', 'kiraye par' => 'rent',
        'مکینک' => 'mechanic', 'مکینیک' => 'mechanic', 'مستری' => 'mechanic', 'لڑکیوں' => 'girls', 'larkiyon' => 'girls',
    ];
    foreach ($map as $from => $to) $text = preg_replace('/(?<![\p{L}\p{N}])' . $from . '(?![\p{L}\p{N}])/u', $to, $text);
    return trim(preg_replace('/(?<![\p{L}\p{N}])(?:rs )?\d+ ?(?:rupees|rupee|rs|rupay|rupaye|guests?|people|persons|روپے|روپیے|مہمان|مہمانوں|افراد)(?![\p{L}\p{N}])/u', ' ', $text));
}

/**
 * Pure: [name pattern to keep, name pattern to drop] for a category, so "fever" does not list labs and "petrol" no bus stands.
 * Nothing is dropped when the question itself asks for it ("medical lab"). Works in both PHP and MariaDB regex.
 * shortcut: covers names that were imported under the wrong category; not needed once the admin has moved those listings.
 */
function assistant_kind(string $q, ?string $cat): array
{
    $norm = assistant_normalize($q);
    if ($cat === 'transport') {
        if (preg_match('/petrol|fuel|diesel|پٹرول|پیٹرول|ڈیزل/u', $norm)) return ['petrol|pso|state oil|shell|filling', null];
        if (preg_match('/\\b(?:bus|buses|adda)\\b|بس|اڈہ|اڈے/u', $norm)) return ['bus|adda|daewoo|deawoo', null];
        if (preg_match('/\btravel|ticket|ٹریول/u', $norm)) return ['travel|tour', null];
        return [null, null];
    }
    if ($cat === 'college' && preg_match('/universit|یونیورسٹی/u', $norm)) return ['university', null];
    if (preg_match('/(?<!\p{L})(?:government|govt|sarkari|سرکاری)(?!\p{L})/u', $norm)) {
        $public = ['hospital' => 'dhq|mufti mehmood', 'school' => 'government|govt|ghss?\\b|gps\\b|gms\\b|boys', 'college' => 'government|govt|ggdc|degree|gomal'][$cat] ?? null;
        if ($public !== null) return [$public, null];
    }
    $drop = [
        'doctor' => 'labs?\\b|excellab|diagnostic|x ray|ct scan|radiology|blood|\\brbc|institute|marriage',
        'hotel' => '\\bfm|hostel|khanqah|خانقاہ',
        'restaurant' => 'fabric|super market|guest house',
        'clothing' => 'jewel|optical|craft',
        'government' => 'photo|composing|enterprises|colony',
        'college' => 'hearing|society|inside|ruiner',
    ][$cat] ?? null;
    if ($cat === 'doctor' && preg_match('/fever|bukhar|bimar|sick|بخار|بیمار/u', $norm)) $drop .= '|dental|physio|fertility|hearing|skin|\\beye'; // a sick person needs a general doctor
    return [null, $drop !== null && !preg_match("/$drop/iu", $norm) ? $drop : null];
}

/**
 * Words the Ask DIS assistant understands, in English, Roman Urdu and Urdu (already normalised:
 * lower-case, Urdu letter forms). Add synonyms here when the admin's "unanswered questions" list shows gaps.
 */
function assistant_lexicon(): array
{
    if (isset($GLOBALS['__lexicon_cache']) && is_array($GLOBALS['__lexicon_cache'])) return $GLOBALS['__lexicon_cache'];
    $lex = [
        'categories' => [
            'doctor' => ['doctor', 'dr', 'clinic', 'dentist', 'hakeem', 'hakim', 'fever', 'bukhar', 'bimar', 'sick', 'ڈاکٹر', 'کلینک', 'حکیم', 'بخار', 'بیمار'],
            'hospital' => ['hospital', 'government hospital', 'govt hospital', 'sarkari hospital', 'سرکاری ہسپتال', 'haspatal', 'hasptal', 'aspatal', 'emergency', 'ہسپتال', 'اسپتال', 'ایمرجنسی'],
            'pharmacy' => ['pharmacy', 'farmacy', 'medical store', 'medical', 'chemist', 'dawai', 'dawa', 'dwai', 'medicine', 'میڈیکل', 'میڈیکل اسٹور', 'دوائی', 'دوا', 'فارمیسی'],
            'school' => ['school', 'government school', 'govt school', 'sarkari school', 'سرکاری اسکول', 'سرکاری سکول', 'sakool', 'iskool', 'اسکول', 'سکول'],
            'college' => ['college', 'government college', 'govt college', 'سرکاری کالج', 'university', 'uni', 'kalij', 'medical college', 'کالج', 'یونیورسٹی', 'میڈیکل کالج'],
            'bank' => ['bank', 'atm', 'بینک', 'بنک'],
            'restaurant' => ['restaurant', 'cafe', 'food', 'khana', 'dhaba', 'fast food', 'ریسٹورنٹ', 'کھانا', 'ڈھابہ'],
            'grocery' => ['grocery', 'kiryana', 'karyana', 'general store', 'supermarket', 'mart', 'کریانہ', 'جنرل اسٹور'],
            'clothing' => ['clothes', 'cloth', 'tailor', 'darzi', 'kapray', 'kapre', 'درزی', 'کپڑے'],
            'mobile' => ['mobile', 'mobile shop', 'موبائل'],
            'electronics' => ['electronics', 'electronic', 'الیکٹرانکس'],
            'hardware' => ['hardware', 'ہارڈویئر'],
            'beauty' => ['salon', 'parlour', 'parlor', 'barber', 'hajjam', 'حجام', 'پارلر', 'سیلون'],
            'mosque' => ['mosque', 'masjid', 'مسجد'],
            'government' => ['government', 'office', 'sarkari', 'daftar', 'police', 'thana', 'property tax', 'سرکاری', 'دفتر', 'پولیس', 'تھانہ'],
            'transport' => ['petrol', 'petrol pump', 'pump', 'fuel', 'bus', 'adda', 'bus adda', 'bus stand', 'bus station', 'پٹرول', 'پیٹرول', 'پٹرول پمپ', 'پیٹرول پمپ', 'travel agent', 'travel agency', 'travel agents', 'travels', 'air ticket', 'ٹریول ایجنسی', 'ٹریول ایجنٹ', 'اڈہ', 'بس', 'بسیں', 'بس اڈہ', 'بس اڈا'],
            'hotel' => ['hotel', 'guest house', 'ہوٹل', 'گیسٹ ہاؤس'],
            'hall' => ['marriage hall', 'wedding hall', 'wedding venue', 'shadi hall', 'shaadi hall', 'banquet hall', 'marquee', 'شادی ہال', 'شادی ہالز', 'میرج ہال', 'مارکی'],
            'vehicle' => ['mechanic', 'car mechanic', 'car repair', 'motorcycle', 'motorcycle repair', 'motorbike', 'bike repair', 'spare parts', 'auto parts', 'tyre', 'tyre shop', 'tire', 'car showroom', 'car dealer', 'موٹر سائیکل', 'اسپیئر پارٹس', 'ٹائر'],
            'property' => ['property', 'property dealer', 'real estate', 'estate agent', 'builder', 'architect', 'construction', 'construction company', 'پراپرٹی', 'پراپرٹی ڈیلر', 'جائیداد', 'تعمیرات'],
            'printing' => ['photo studio', 'photographer', 'photography', 'photostat', 'photo state', 'photocopy', 'photo copy', 'printing', 'printing press', 'composing', 'فوٹو اسٹوڈیو', 'فوٹو گرافر', 'فوٹو کاپی', 'فوٹو اسٹیٹ', 'پرنٹنگ'],
            'solar' => ['solar'],
            'fitness' => ['gym', 'body builder', 'body building', 'bodybuilding', 'fitness', 'fitness club', 'stadium', 'sports club', 'cricket academy', 'جم', 'اسٹیڈیم'],
        ],
        'donors' => ['blood', 'khoon', 'khun', 'donor', 'donors', 'خون', 'ڈونر', 'عطیہ', 'بلڈ گروپ', 'بلڈ', 'ڈونیٹ'], // بلڈ: spoken English as Whisper writes it
        'whole' => ['wholesale', 'whole sale', 'mandi', 'sabzi mandi', 'thok', 'thoke', 'crate', 'boli', 'منڈی', 'سبزی منڈی', 'تھوک', 'ہول سیل', 'کریٹ', 'بولی'], // prices at the Sabzi Mandi, not in shops
        'mandi' => ['rate', 'rates', 'price', 'prices', 'qeemat', 'keemat', 'bhao', 'bhaao', 'nirkh', 'mandi', 'قیمت', 'ریٹ', 'بھاؤ', 'نرخ', 'منڈی'],
        'prayer' => ['namaz', 'namaaz', 'prayer', 'prayers', 'azan', 'azaan', 'fajr', 'zuhr', 'zohar', 'dhuhr', 'asr', 'maghrib', 'isha', 'نماز', 'نمازوں', 'نمازیں', 'اذان', 'فجر', 'ظہر', 'عصر', 'مغرب', 'عشاء', 'عشا'],
        'fiqh' => [
            'hanafi' => ['hanafi', 'deobandi', 'barelvi', 'حنفی', 'دیوبندی', 'بریلوی'],
            'jafaria' => ['jafaria', 'jafria', 'jafri', 'shia', 'fiqh jafria', 'جعفریہ', 'جعفری', 'شیعہ'],
            'ahle_hadith' => ['ahle hadith', 'ahl e hadith', 'ahle hadees', 'ahl e hadees', 'salafi', 'wahabi', 'اہل حدیث', 'سلفی'],
        ],
        // Islamic day keys ("month-day", comma-separated when a word means several) => what people type
        'calendar_days' => [
            '10-1' => ['eid ul fitr', 'choti eid', 'meethi eid', 'عید الفطر', 'چھوٹی عید'],
            '12-10' => ['eid ul adha', 'bakra eid', 'baqra eid', 'bari eid', 'qurbani', 'عید الاضحی', 'بقرہ عید', 'بڑی عید', 'قربانی'],
            '10-1,12-10' => ['eid', 'عید'],
            '9-1' => ['ramzan', 'ramadan', 'roza', 'رمضان', 'روزہ'],
            '1-10' => ['muharram', 'ashura', 'محرم', 'عاشورہ'],
            '3-12' => ['rabi ul awwal', '12 rabi ul awwal', 'milad', 'ربیع الاول', 'میلاد'],
            '8-15' => ['shab e barat', 'shabe barat', 'شب برات'],
            '2-20' => ['chehlum', 'چہلم'],
        ],
        'calendar' => ['islami tareekh', 'islamic date', 'islamic calendar', 'islamic day', 'islamic month', 'calendar', 'hijri', 'chand ki tareekh', 'chand', 'اسلامی تاریخ', 'اسلامی کیلنڈر', 'اسلامی لینڈر', 'اسلامی دن', 'اسلامی مہینہ', 'ہجری تاریخ', 'کیلنڈر', 'ہجری', 'چاند'],
        'weather' => ['weather', 'mausam', 'temperature', 'garmi', 'sardi', 'barish', 'rain', 'موسم', 'بارش', 'گرمی', 'سردی'],
        'jobs' => ['job', 'jobs', 'naukri', 'nokri', 'vacancy', 'vacancies', 'ملازمت', 'ملازمتیں', 'نوکری', 'نوکریاں', 'آسامی', 'آسامیاں'],
        'notices' => ['notice', 'notices', 'announcement', 'elan', 'ilan', 'bijli', 'load shedding', 'loadshedding', 'power cut', 'power outage', 'water cut', 'pani band', 'gas cut', 'gas band', 'road closed', 'road band', 'rasta band', 'gumshuda', 'janaza', 'funeral', 'اعلان', 'بجلی', 'لوڈشیڈنگ', 'پانی بند', 'گیس بند', 'سڑک بند', 'راستہ بند', 'گمشدہ', 'جنازہ'],
        // mandi_items.name_en => what people type
        'items' => [
            'Tomato' => ['tomato', 'tomatoes', 'tamatar', 'ٹماٹر'],
            'Onion' => ['onion', 'onions', 'piyaz', 'pyaz', 'piaz', 'پیاز'],
            'Potato' => ['potato', 'potatoes', 'aloo', 'alu', 'آلو'],
            'Wheat flour' => ['flour', 'atta', 'aata', 'آٹا'],
            'Sugar' => ['sugar', 'cheeni', 'chini', 'چینی'],
            'Ghee' => ['ghee', 'گھی'],
            'Rice' => ['rice', 'chawal', 'چاول'],
            'Dal chana' => ['dal', 'daal', 'chana', 'دال'],
            'Chicken' => ['chicken', 'murgi', 'murghi', 'مرغی'],
            'Beef' => ['beef', 'gosht', 'bara gosht', 'گوشت'],
            'Mutton' => ['mutton', 'bakra', 'بکرا', 'بکرے'],
            'Milk' => ['milk', 'doodh', 'dudh', 'دودھ'],
            'Eggs' => ['egg', 'eggs', 'anday', 'ande', 'انڈے', 'انڈا'],
            'Apples' => ['apple', 'apples', 'saib', 'seb', 'سیب'],
            'Bananas' => ['banana', 'bananas', 'kela', 'kelay', 'کیلا', 'کیلے'],
            'Garlic' => ['garlic', 'lehsan', 'lahsan', 'lehsun', 'lahsun', 'لہسن'],
            'Ginger' => ['ginger', 'adrak', 'ادرک'],
            'Green chilli' => ['green chilli', 'green chilies', 'green chillies', 'green chili', 'hari mirch', 'sabz mirch', 'ہری مرچ', 'سبز مرچ'],
            'Lemon' => ['lemon', 'lemons', 'nimbu', 'nimboo', 'leemu', 'لیموں'],
            'Okra' => ['okra', 'bhindi', 'lady finger', 'بھنڈی'],
            'Cauliflower' => ['cauliflower', 'phool gobi', 'gobi', 'gobhi', 'پھول گوبھی', 'گوبھی'],
            'Carrot' => ['carrot', 'carrots', 'gajar', 'گاجر'],
            'Oranges' => ['orange', 'oranges', 'kinnow', 'kinno', 'kinoo', 'malta', 'کینو', 'مالٹا'],
            'Dhakki dates' => ['dhakki dates', 'dhakki', 'khajoor', 'khajur', 'ڈھکی کھجور', 'کھجور', 'کھجوریں'],
            'Cooking oil' => ['cooking oil', 'khane ka tel', 'کوکنگ آئل', 'کھانے کا تیل'],
        ],
        // words that carry no meaning for search
        'stop' => ['pe', 'in', 'at', 'near', 'me', 'my', 'nearby', 'the', 'a', 'an', 'is', 'are', 'of', 'for', 'to', 'and', 'or', 'where', 'what',
            'acha', 'achha', 'achay', 'achi', 'mujhe', 'اچھا', 'اچھے', 'اچھی', 'when', 'which', 'any', 'some', 'need', 'want', 'find', 'show', 'please', 'plz', 'today', 'now', 'open', 'best', 'good', 'shop',
            'tell', 'give', 'also', 'available', 'avalble', 'availble', 'much', 'cost', 'list', 'about', 'can', 'you', 'your',
            'store', 'dukan', 'ka', 'ki', 'ke', 'ko', 'hai', 'hain', 'kahan', 'kidhar', 'kya', 'kab', 'kaun', 'kon', 'kaisa', 'kaise', 'mein',
            'main', 'aaj', 'abhi', 'chahiye', 'chaiye', 'koi', 'waqt', 'time', 'timing', 'tak', 'band', 'batao', 'bataen', 'hy', 'he',
            'کا', 'کی', 'کے', 'کو', 'میں', 'ہے', 'ہیں', 'کہاں', 'کدھر', 'قریب', 'چاہیے', 'کیا', 'کب', 'کون', 'کیسا', 'اور', 'آج', 'ابھی',
            'کوئی', 'وقت', 'تک', 'بند', 'دکان', 'بتائیں', 'بتاؤ', 'پر',
            'مجھے', 'یہ', 'وہ', 'کہ', 'میرے', 'میرا', 'میری', 'تمام', 'ساری', 'سارے', 'ٹائم', 'حساب', 'سا', 'سی', 'دن', 'ذرا', 'بھی', 'تو', 'ہوں',
            // the city itself: every place here is in it, so these never narrow a search
            'dera', 'ismail', 'khan', 'di', 'dik', 'd', 'i', 'ڈیرہ', 'اسماعیل', 'خان', 'ڈی', 'آئی',
            // "nearest" words (spoken questions use them a lot)
            'سب', 'سے', 'sab', 'se', 'nearest', 'closest', 'next', 'اگلی', 'اگلا',
            // filler in long spoken questions; left in, they were searched as if they were a place name
            'rated', 'rating', 'ratings', 'highly', 'highest', 'right', 'suggest', 'recommend', 'mere', 'meri', 'mera', 'qareeb', 'qarib', 'kareeb', 'konsa', 'konsi', 'kaunsa', 'kaunsi', 'jo', 'bohat', 'bohot', 'bahut',
            'mojood', 'maujood', 'hota', 'hoti', 'hote', 'sa', 'liye', 'sath', 'saath', 'jahan', 'khula', 'khuli', 'khule', 'bata', 'dein', 'acchi', 'ache',
            'موجود', 'جو', 'بہت', 'ریٹڈ', 'ریٹنگ', 'ہوتا', 'ہوتی', 'ہوتے', 'بہترین', 'لیے', 'لئے', 'بتا', 'دیں', 'کھلا', 'کھلی', 'کھلے', 'ہوا', 'ہوئی', 'ہوئے', 'ساتھ', 'جہاں',
            'قریبی', 'نزدیک', 'نزدیکی', 'چاہئے',
            // asking about a place rather than naming one; prices and hours are answered with a note
            'phone', 'number', 'numbers', 'contact', 'address', 'buy', 'whats', 's', 'like', 'start', 'starts', 'begin', 'under', 'cheap', 'cheapest', 'sasta', 'sasti', 'saste', 'kis', 'kisi', 'paas', 'jaun', 'jaoon', 'tez', 'fever', 'bukhar', 'who', 'do', 'one', 'night', 'car', 'gari', 'has', 'have', 'with', 'top', 'aur', 'its', 'it', 'iska', 'unka', 'timing', 'timings', 'from', 'does', 'close', 'closes', 'closing', 'on', 'sunday', 'should', 'take', 'karwaun', 'karwana', 'dard', 'pain', 'takleef', 'kar', 'raha', 'rahi', 'wife', 'biwi', 'bivi', 'shuru', 'hoga', 'hogi',
            'فون', 'نمبر', 'رابطہ', 'پتہ', 'پتا', 'کس', 'کسی', 'پاس', 'جاؤں', 'تیز', 'شدید', 'بخار', 'بیٹے', 'بیٹی', 'بیوی', 'امی', 'ابو', 'سستا', 'سستی', 'سستے', 'رات', 'گزارنے', 'گزارنی', 'شروع', 'ہوگا', 'ہوگی', 'ملے', 'ملیں', 'ملتا', 'ملتی', 'گا', 'گی', 'گاڑی', 'کرایہ', 'کتنا', 'کتنی', 'کتنے', 'درد', 'تکلیف', 'کر', 'رہا', 'رہی', 'کروانا', 'کروانی', 'اتوار', 'خراب', 'ہو', 'گئی', 'گیا'],
        // Urdu blood group words: letter + sign
        'blood_letters' => ['اے بی' => 'AB', 'اے' => 'A', 'بی' => 'B', 'او' => 'O'],
        'blood_signs' => ['پازیٹو' => '+', 'پوزیٹو' => '+', 'پازیٹیو' => '+', 'پوزیٹیو' => '+', 'نیگیٹو' => '-', 'نیگیٹیو' => '-', 'نیگٹو' => '-'],
    ];
    // Items the admin added or renamed, by the names they have now
    $syn = $lex['items'];
    foreach (mandi_items() as $i) {
        $names = array_map('assistant_normalize', [$i['name_en'], $i['name_ur']]);
        $known = $syn[$i['name_en']] ?? null;
        foreach ($known ? [] : $syn as $key => $words) {
            if (!array_intersect($names, array_map('assistant_normalize', $words))) continue;
            $known = $words;
            unset($lex['items'][$key]); // renamed
        }
        $lex['items'][$i['name_en']] = array_values(array_unique(array_merge($known ?? [], $names)));
    }
    // Merge any admin-added custom categories so Ask DIS understands them automatically
    if (function_exists('categories_all')) {
        foreach (categories_all() as $slug => $c) {
            if ($slug === 'other' || isset($lex['categories'][$slug])) continue;
            $syn = array_values(array_unique(array_filter([
                str_replace('_', ' ', $slug),
                mb_strtolower($c['name_en'], 'UTF-8'),
                $c['name_ur'] !== '' ? assistant_normalize($c['name_ur']) : '',
            ])));
            if ($syn) $lex['categories'][$slug] = $syn;
        }
    }
    return $GLOBALS['__lexicon_cache'] = $lex;
}

/** Words that show a category word means something else: "fridge mechanic" is no car mechanic, "property lawyer" no dealer. */
const CATEGORY_NOT = [
    'vehicle' => ['fridge', 'refrigerator', 'freezer', 'ac', 'air conditioner', 'washing machine', 'generator', 'geyser', 'computer', 'mobile', 'laptop', 'fan', 'فریج', 'اے سی', 'واشنگ مشین', 'جنریٹر'],
    'property' => ['lawyer', 'lawyers', 'advocate', 'wakeel', 'vakeel', 'court', 'وکیل', 'عدالت'],
];
const CAR_WORDS = ['car', 'cars', 'gari', 'gaari', 'auto', 'bike', 'motorcycle', 'motorbike', 'tractor', 'truck', 'tyre', 'گاڑی', 'موٹر سائیکل', 'ٹریکٹر'];

/** What people write for a checked detail ("field-option" of DETAILS). Only those of the category asked about are used. */
const DETAIL_WORDS = [
    'services-delivery' => ['home delivery', 'delivery', 'deliver', 'delivers', 'ghar tak', 'ہوم ڈیلیوری', 'ڈیلیوری', 'گھر تک'],
    'services-open24' => ['24 hours', '24 hour', '24 7', '24 ghante', '24 ghantay', 'raat ko', 'all night', '24 گھنٹے', 'چوبیس گھنٹے', 'رات کو'],
    'services-injections' => ['injection', 'injections', 'teeka', 'انجکشن', 'ٹیکہ'],
    'services-animals' => ['animal medicine', 'veterinary', 'janwar', 'janwaron', 'جانور', 'جانوروں'],
    'also-ambulance' => ['ambulance', 'ایمبولینس'],
    'also-sehat' => ['sehat card', 'sehat sahulat', 'health card', 'صحت کارڈ', 'صحت سہولت'],
    'for-girls' => ['girls', 'girl', 'larkiyon', 'larkiyan', 'لڑکیوں', 'لڑکیاں'],
    'for-boys' => ['boys', 'boy', 'larkon', 'larkay', 'لڑکوں', 'لڑکے'],
    'for-women' => ['women', 'ladies', 'female', 'khawateen', 'خواتین', 'عورتوں'],
    'for-men' => ['for men', 'mens', 'men s', 'gents', 'male', 'mard', 'mardon', 'مرد', 'مردوں'],
    'also-van' => ['van', 'school van', 'وین'],
    'also-bus' => ['bus', 'college bus', 'بس'],
    'also-hostel' => ['hostel', 'ہاسٹل'],
    'also-hifz' => ['hifz', 'حفظ'],
    'also-evening' => ['evening', 'evening classes', 'shaam', 'شام'],
    'food-bbq' => ['bbq', 'barbecue', 'tikka', 'باربی کیو', 'تکہ'],
    'food-fast' => ['burger', 'pizza', 'shawarma', 'برگر'],
    'food-chinese' => ['chinese', 'چائنیز'],
    'food-bakery' => ['bakery', 'cake', 'sweets', 'mithai', 'بیکری', 'کیک', 'مٹھائی'],
    'food-tea' => ['tea', 'chai', 'coffee', 'چائے', 'کافی'],
    'services-takeaway' => ['take away', 'takeaway', 'parcel', 'پارسل'],
    'services-family' => ['family hall', 'family', 'فیملی'],
    'services-parking' => ['parking', 'پارکنگ'],
    'also-parking' => ['parking', 'پارکنگ'],
    'also-ac' => ['ac', 'air conditioned', 'air conditioning', 'اے سی'],
    'also-family' => ['family room', 'family rooms', 'family', 'فیملی'],
    'also-power' => ['generator', 'ups', 'backup power', 'جنریٹر'],
    'also-wifi' => ['wifi', 'wi fi', 'internet', 'وائی فائی'],
    'also-catering' => ['catering', 'کیٹرنگ'],
    'also-women_hall' => ['separate hall', 'ladies hall', 'الگ ہال'],
    'kinds-cars' => ['car', 'cars', 'gari', 'gaari', 'گاڑی', 'گاڑیوں'],
    'kinds-motorcycles' => ['motorcycle', 'motorcycles', 'motorbike', 'bike', 'موٹر سائیکل'],
    'kinds-tractors' => ['tractor', 'tractors', 'ٹریکٹر'],
    'kinds-trucks' => ['truck', 'trucks', 'ٹرک'],
    'services-repair' => ['repair', 'repairing', 'mechanic', 'marammat', 'مرمت'],
    'services-parts' => ['spare parts', 'parts', 'پارٹس'],
    'services-tyres' => ['tyre', 'tyres', 'tire', 'puncture', 'ٹائر', 'پنکچر'],
    'services-wholesale' => ['wholesale', 'thok', 'تھوک', 'ہول سیل'],
    'services-installments' => ['installment', 'installments', 'instalments', 'qist', 'qiston', 'قسط', 'قسطوں'],
    'services-bridal' => ['bridal', 'bride', 'dulhan', 'دلہن', 'برائیڈل'],
    'services-home' => ['home service', 'گھر پر'],
    'pay-easypaisa' => ['easypaisa', 'easy paisa', 'jazzcash', 'jazz cash', 'ایزی پیسہ', 'جاز کیش'],
    'pay-card' => ['bank card', 'debit card', 'credit card', 'atm card', 'بینک کارڈ', 'اے ٹی ایم کارڈ', 'ڈیبٹ کارڈ', 'کریڈٹ کارڈ'],
    'also-trainer' => ['trainer', 'ٹرینر'],
];

/** Checked details named in normalized $norm, as filters for listing_search(). */
function assistant_detail_filters(string $norm, ?string $category): array
{
    $out = [];
    foreach (details_fields($category) as $field => $f) {
        foreach (array_keys($f['options']) as $k) if (assistant_find($norm, DETAIL_WORDS["$field-$k"] ?? []) !== null) $out[] = [$field, (string)$k];
    }
    return $out;
}

/** The search terms without the words that became filters or name the category: only an area or a name is left. */
function assistant_detail_strip(string $terms, array $filters, ?string $category): string
{
    $drop = explode(' ', 'with having has wali wala walay wale sath saath jis jahan karne karta karti service والی والا والے ساتھ جس جہاں');
    foreach ($filters as [$field, $k]) foreach (DETAIL_WORDS["$field-$k"] as $w) $drop = array_merge($drop, explode(' ', $w));
    foreach (assistant_lexicon()['categories'][$category] ?? [] as $w) $drop = array_merge($drop, explode(' ', $w));
    return implode(' ', array_diff(explode(' ', $terms), $drop));
}
