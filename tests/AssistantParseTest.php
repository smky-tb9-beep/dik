<?php
class AssistantParseTest extends PHPUnit\Framework\TestCase
{
    /** @dataProvider questions */
    public function test_parse(string $q, array $expect): void
    {
        $p = assistant_parse($q);
        foreach ($expect as $k => $v) {
            $this->assertSame($v, $p[$k], "$k for: $q");
        }
    }

    public function questions(): array
    {
        return [
            // listings by category, English
            'pharmacy area' => ['pharmacy in topanwala', ['intent' => 'listings', 'category' => 'pharmacy', 'terms' => 'topanwala']],
            'medical store phrase' => ['Medical store near Circular Road', ['intent' => 'listings', 'category' => 'pharmacy', 'terms' => 'circular road']],
            'doctor' => ['where is a doctor?', ['intent' => 'listings', 'category' => 'doctor', 'terms' => '']],
            'hospital typo-ish' => ['haspatal saddar', ['intent' => 'listings', 'category' => 'hospital', 'terms' => 'saddar']],
            'petrol' => ['petrol pump', ['intent' => 'listings', 'category' => 'transport']],
            'bank atm' => ['ATM near me', ['intent' => 'listings', 'category' => 'bank', 'terms' => '']],
            // exact Whisper output for spoken mixed Urdu/English
            'voice blood' => ['ڈی آئی خان میں او پازیٹیو بلڈ چاہیے', ['intent' => 'donors', 'blood_group' => 'O+']],
            'voice nearest' => ['سب سے قریب فارمیسی کہاں ہے؟', ['intent' => 'listings', 'category' => 'pharmacy', 'terms' => '']],
            'nearest en' => ['nearest pharmacy', ['intent' => 'listings', 'category' => 'pharmacy', 'terms' => '']],
            'voice blood 2' => ['او پوزیٹیو بلڈ', ['intent' => 'donors', 'blood_group' => 'O+']],
            'school' => ['schools in dera', ['intent' => 'listings', 'category' => 'school', 'terms' => '']], // the city name never narrows a search
            'masjid' => ['masjid', ['intent' => 'listings', 'category' => 'mosque']],
            'barber' => ['hajjam ki dukan', ['intent' => 'listings', 'category' => 'beauty']],
            // Roman Urdu
            'dawai' => ['dawai ki dukan kahan hai', ['intent' => 'listings', 'category' => 'pharmacy', 'terms' => '']],
            'kiryana' => ['karyana store', ['intent' => 'listings', 'category' => 'grocery']],
            // Urdu (Urdu letters)
            'urdu pharmacy' => ['میڈیکل اسٹور ٹوپانوالہ', ['intent' => 'listings', 'category' => 'pharmacy', 'terms' => 'ٹوپانوالہ']],
            'urdu doctor' => ['ڈاکٹر کہاں ہے؟', ['intent' => 'listings', 'category' => 'doctor', 'terms' => '']],
            // Urdu typed with Arabic letter forms (ي ك) must match the same as ی ک
            'arabic forms' => ['ڈاكٹر', ['intent' => 'listings', 'category' => 'doctor']],
            'urdu hospital' => ['اسپتال', ['intent' => 'listings', 'category' => 'hospital']],
            // donors
            'o+ roman' => ['O+ blood chahiye saddar', ['intent' => 'donors', 'blood_group' => 'O+', 'terms' => 'saddar']],
            'ab negative' => ['need AB negative donor', ['intent' => 'donors', 'blood_group' => 'AB-']],
            'b pos words' => ['b positive khoon', ['intent' => 'donors', 'blood_group' => 'B+']],
            'urdu o+' => ['او پازیٹو خون', ['intent' => 'donors', 'blood_group' => 'O+']],
            'urdu a-' => ['اے نیگیٹو', ['intent' => 'donors', 'blood_group' => 'A-']],
            'blood no group' => ['blood donor', ['intent' => 'donors', 'blood_group' => null]],
            // mandi
            'tamatar' => ['tamatar ka rate', ['intent' => 'mandi', 'item' => 'Tomato']],
            'urdu tomato' => ['ٹماٹر کی قیمت', ['intent' => 'mandi', 'item' => 'Tomato']],
            'flour price' => ['atta price today', ['intent' => 'mandi', 'item' => 'Wheat flour']],
            'mandi only' => ['aaj ka mandi rate', ['intent' => 'mandi', 'item' => null]],
            // prayer / weather / jobs / notices
            'namaz' => ['namaz ka waqt', ['intent' => 'prayer']],
            'urdu asr' => ['عصر کب ہے', ['intent' => 'prayer']],
            // fiqh and Islamic calendar
            'namaz jafaria' => ['namaz jafaria', ['intent' => 'prayer', 'fiqh' => 'jafaria']],
            'shia namaz time' => ['shia namaz time', ['intent' => 'prayer', 'fiqh' => 'jafaria']],
            'urdu ahle hadith' => ['اہل حدیث نماز', ['intent' => 'prayer', 'fiqh' => 'ahle_hadith']],
            'arabic-letter ahle hadith' => ['اهل حديث نماز', ['intent' => 'prayer', 'fiqh' => 'ahle_hadith']],
            'no fiqh' => ['namaz ka waqt', ['intent' => 'prayer', 'fiqh' => null]],
            'eid' => ['eid kab hai', ['intent' => 'calendar', 'days' => ['10-1', '12-10']]],
            'bakra eid' => ['bakra eid kab hai', ['intent' => 'calendar', 'days' => ['12-10'], 'item' => null]],
            'ramzan' => ['ramzan kab hai', ['intent' => 'calendar', 'days' => ['9-1']]],
            'urdu eid' => ['عید کب ہے', ['intent' => 'calendar', 'days' => ['10-1', '12-10']]],
            'islami tareekh' => ['aaj islami tareekh', ['intent' => 'calendar', 'days' => []]],
            'eid pe pharmacy' => ['eid pe pharmacy', ['intent' => 'listings', 'category' => 'pharmacy', 'terms' => 'eid']],
            'chand shop name kept' => ['chand medical store', ['intent' => 'listings', 'category' => 'pharmacy', 'terms' => 'chand']],
            'eid gah area kept' => ['eid gah road pharmacy', ['intent' => 'listings', 'category' => 'pharmacy', 'terms' => 'eid gah road']],
            'muharram hotel kept' => ['muharram hotel', ['intent' => 'listings', 'category' => 'hotel', 'terms' => 'muharram']],
            'shia masjid' => ['shia masjid', ['intent' => 'listings', 'category' => 'mosque']],
            'chicken rate still mandi' => ['chicken rate', ['intent' => 'mandi', 'item' => 'Chicken']],
            'ies plural' => ['Pharmacies', ['intent' => 'listings', 'category' => 'pharmacy', 'terms' => '']],
            'mausam' => ['mausam kaisa hai', ['intent' => 'weather']],
            'urdu weather' => ['آج موسم', ['intent' => 'weather']],
            'our city weather' => ['dera ismail khan weather', ['intent' => 'weather']],
            'other place weather is not ours' => ['what is the weather in UK', ['intent' => 'unknown']],
            'lahore mausam' => ['Lahore mein mausam kaisa hai', ['intent' => 'unknown']],
            'naukri' => ['naukri chahiye', ['intent' => 'jobs']],
            'urdu jobs' => ['ملازمت', ['intent' => 'jobs']],
            'bijli' => ['bijli band kab tak', ['intent' => 'notices']],
            // free text -> listings search by name
            'name only' => ['gomal university', ['intent' => 'listings', 'category' => 'college', 'terms' => 'gomal']],
            'unknown words become terms' => ['capture club', ['intent' => 'listings', 'category' => null, 'terms' => 'capture club']],
            // nothing usable
            'only stop words' => ['kya hai', ['intent' => 'unknown']],
            'empty' => ['   ', ['intent' => 'unknown']],
            'script' => ['<script>alert(1)</script>', ['intent' => 'listings', 'category' => null]],
        ];
    }

    public function test_normalize(): void
    {
        $this->assertSame('ڈاکٹر کہاں ہے', assistant_normalize('ڈاكٹر  كہاں ہے؟'));
        $this->assertSame('o+ blood', assistant_normalize('  O+  Blood!! '));
        $this->assertSame('خون', assistant_normalize('خُون')); // diacritics stripped
    }
}
