<?php
/** Pure: normalized question with Urdu / Roman words swapped for the English ones used in listing names; amounts of money and guest counts dropped. */
function assistant_alias(string $text): string
{
    static $map = [
        'ڈی ایچ کیو' => 'dhq', 'سی ایم ایچ' => 'combined military', 'cmh' => 'combined military', 'مفتی محمود' => 'mufti mehmood', 'mufti mahmood' => 'mufti mehmood',
        'گومل' => 'gomal', 'بریانی' => 'restaurant biryani', 'پیزا' => 'pizza', 'سوہن حلوہ' => 'sohan halwa',
        'شادی ہالز' => 'marriage', 'شادی ہال' => 'marriage', 'میرج ہال' => 'marriage', 'marriage halls' => 'marriage', 'marriage hall' => 'marriage',
        'wedding venues' => 'marriage', 'wedding venue' => 'marriage', 'wedding halls' => 'marriage', 'wedding hall' => 'marriage', 'shadi hall' => 'marriage', 'shaadi hall' => 'marriage',
        'مکینک' => 'mechanic', 'مکینیک' => 'mechanic', 'مستری' => 'mechanic', 'لڑکیوں' => 'girls', 'larkiyon' => 'girls',
    ];
    foreach ($map as $from => $to) $text = preg_replace('/(?<![\p{L}\p{N}])' . $from . '(?![\p{L}\p{N}])/u', $to, $text);
    return trim(preg_replace('/(?<![\p{L}\p{N}])(?:rs )?\d+ ?(?:rupees|rupee|rs|rupay|rupaye|guests?|people|persons|روپے|روپیے|مہمان|مہمانوں|افراد)(?![\p{L}\p{N}])/u', ' ', $text));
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
            'hospital' => ['hospital', 'haspatal', 'hasptal', 'aspatal', 'emergency', 'ہسپتال', 'اسپتال', 'ایمرجنسی'],
            'pharmacy' => ['pharmacy', 'farmacy', 'medical store', 'medical', 'chemist', 'dawai', 'dawa', 'dwai', 'medicine', 'میڈیکل', 'میڈیکل اسٹور', 'دوائی', 'دوا', 'فارمیسی'],
            'school' => ['school', 'sakool', 'iskool', 'اسکول', 'سکول'],
            'college' => ['college', 'university', 'uni', 'kalij', 'medical college', 'کالج', 'یونیورسٹی', 'میڈیکل کالج'],
            'bank' => ['bank', 'atm', 'بینک', 'بنک'],
            'restaurant' => ['restaurant', 'cafe', 'food', 'khana', 'dhaba', 'fast food', 'ریسٹورنٹ', 'کھانا', 'ڈھابہ'],
            'grocery' => ['grocery', 'kiryana', 'karyana', 'general store', 'supermarket', 'mart', 'کریانہ', 'جنرل اسٹور'],
            'clothing' => ['clothes', 'cloth', 'tailor', 'darzi', 'kapray', 'kapre', 'درزی', 'کپڑے'],
            'mobile' => ['mobile', 'mobile shop', 'موبائل'],
            'electronics' => ['electronics', 'electronic', 'الیکٹرانکس'],
            'hardware' => ['hardware', 'ہارڈویئر'],
            'beauty' => ['salon', 'parlour', 'parlor', 'barber', 'hajjam', 'حجام', 'پارلر', 'سیلون'],
            'mosque' => ['mosque', 'masjid', 'مسجد'],
            'government' => ['government', 'office', 'sarkari', 'daftar', 'police', 'thana', 'سرکاری', 'دفتر', 'پولیس', 'تھانہ'],
            'transport' => ['petrol', 'petrol pump', 'pump', 'fuel', 'bus', 'adda', 'bus adda', 'پٹرول', 'پیٹرول', 'اڈہ'],
            'hotel' => ['hotel', 'guest house', 'ہوٹل', 'گیسٹ ہاؤس'],
        ],
        'donors' => ['blood', 'khoon', 'khun', 'donor', 'donors', 'خون', 'ڈونر', 'عطیہ', 'بلڈ گروپ', 'بلڈ', 'ڈونیٹ'], // بلڈ: spoken English as Whisper writes it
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
        'notices' => ['notice', 'notices', 'announcement', 'elan', 'ilan', 'bijli', 'load shedding', 'loadshedding', 'اعلان', 'بجلی', 'لوڈشیڈنگ'],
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
            'phone', 'number', 'numbers', 'contact', 'address', 'buy', 'whats', 's', 'like', 'start', 'starts', 'begin', 'under', 'cheap', 'cheapest', 'sasta', 'sasti', 'saste', 'kis', 'kisi', 'paas', 'jaun', 'jaoon', 'tez', 'fever', 'bukhar', 'who', 'do', 'one', 'night', 'car', 'gari', 'has', 'have', 'wife', 'biwi', 'bivi', 'shuru', 'hoga', 'hogi',
            'فون', 'نمبر', 'رابطہ', 'پتہ', 'پتا', 'کس', 'کسی', 'پاس', 'جاؤں', 'تیز', 'شدید', 'بخار', 'بیٹے', 'بیٹی', 'بیوی', 'امی', 'ابو', 'سستا', 'سستی', 'سستے', 'رات', 'گزارنے', 'گزارنی', 'شروع', 'ہوگا', 'ہوگی', 'ملے', 'ملیں', 'ملتا', 'ملتی', 'گا', 'گی', 'گاڑی', 'خراب', 'ہو', 'گئی', 'گیا'],
        // Urdu blood group words: letter + sign
        'blood_letters' => ['اے بی' => 'AB', 'اے' => 'A', 'بی' => 'B', 'او' => 'O'],
        'blood_signs' => ['پازیٹو' => '+', 'پوزیٹو' => '+', 'پازیٹیو' => '+', 'پوزیٹیو' => '+', 'نیگیٹو' => '-', 'نیگیٹیو' => '-', 'نیگٹو' => '-'],
    ];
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
