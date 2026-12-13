<?php
/**
 * Words the Ask DIS assistant understands, in English, Roman Urdu and Urdu (already normalised:
 * lower-case, Urdu letter forms). Add synonyms here when the admin's "unanswered questions" list shows gaps.
 */
function assistant_lexicon(): array
{
    static $lex = null;
    if ($lex !== null) return $lex;
    return $lex = [
        'categories' => [
            'doctor' => ['doctor', 'dr', 'clinic', 'dentist', 'hakeem', 'hakim', 'ڈاکٹر', 'کلینک', 'حکیم'],
            'hospital' => ['hospital', 'haspatal', 'hasptal', 'aspatal', 'emergency', 'ہسپتال', 'اسپتال', 'ایمرجنسی'],
            'pharmacy' => ['pharmacy', 'medical store', 'medical', 'chemist', 'dawai', 'dawa', 'dwai', 'medicine', 'میڈیکل', 'میڈیکل اسٹور', 'دوائی', 'دوا', 'فارمیسی'],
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
        'prayer' => ['namaz', 'namaaz', 'prayer', 'prayers', 'azan', 'azaan', 'fajr', 'zuhr', 'zohar', 'dhuhr', 'asr', 'maghrib', 'isha', 'نماز', 'اذان', 'فجر', 'ظہر', 'عصر', 'مغرب', 'عشاء', 'عشا'],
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
        'calendar' => ['islami tareekh', 'islamic date', 'hijri', 'chand ki tareekh', 'chand', 'اسلامی تاریخ', 'ہجری', 'چاند'],
        'weather' => ['weather', 'mausam', 'temperature', 'garmi', 'sardi', 'barish', 'rain', 'موسم', 'بارش', 'گرمی', 'سردی'],
        'jobs' => ['job', 'jobs', 'naukri', 'nokri', 'vacancy', 'vacancies', 'ملازمت', 'نوکری', 'آسامی'],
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
            'when', 'which', 'any', 'some', 'need', 'want', 'find', 'show', 'please', 'plz', 'today', 'now', 'open', 'best', 'good', 'shop',
            'store', 'dukan', 'ka', 'ki', 'ke', 'ko', 'hai', 'hain', 'kahan', 'kidhar', 'kya', 'kab', 'kaun', 'kon', 'kaisa', 'kaise', 'mein',
            'main', 'aaj', 'abhi', 'chahiye', 'chaiye', 'koi', 'waqt', 'time', 'timing', 'tak', 'band', 'batao', 'bataen', 'hy', 'he',
            'کا', 'کی', 'کے', 'کو', 'میں', 'ہے', 'ہیں', 'کہاں', 'کدھر', 'قریب', 'چاہیے', 'کیا', 'کب', 'کون', 'کیسا', 'اور', 'آج', 'ابھی',
            'کوئی', 'وقت', 'تک', 'بند', 'دکان', 'بتائیں', 'بتاؤ', 'پر',
            // the city itself: every place here is in it, so these never narrow a search
            'dera', 'ismail', 'khan', 'di', 'dik', 'd', 'i', 'ڈیرہ', 'اسماعیل', 'خان', 'ڈی', 'آئی',
            // "nearest" words (spoken questions use them a lot)
            'سب', 'سے', 'sab', 'se', 'nearest', 'closest'],
        // Urdu blood group words: letter + sign
        'blood_letters' => ['اے بی' => 'AB', 'اے' => 'A', 'بی' => 'B', 'او' => 'O'],
        'blood_signs' => ['پازیٹو' => '+', 'پوزیٹو' => '+', 'پازیٹیو' => '+', 'پوزیٹیو' => '+', 'نیگیٹو' => '-', 'نیگیٹیو' => '-', 'نیگٹو' => '-'],
    ];
}
