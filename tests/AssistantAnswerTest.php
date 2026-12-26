<?php
class AssistantAnswerTest extends TestCase
{
    public function test_small_talk_is_answered_in_its_own_language(): void
    {
        foreach ([
            'Hi, how are you?' => 'I am doing well', 'hello Lehar' => 'Hello!', 'hi' => 'Hello!', 'What is your name?' => 'I am Lehar',
            'salam kya haal hai' => 'Main theek hoon', 'aap kaise hain' => 'Main theek hoon',
            'آپ کیسے ہیں؟' => 'میں ٹھیک ہوں', 'السلام علیکم، کیا حال ہے؟' => 'میں ٹھیک ہوں', 'thanks' => 'You are welcome',
        ] as $q => $reply) {
            $a = assistant_answer($q, null);
            $this->assertSame('greeting', $a['intent'], $q);
            $this->assertStringContainsString($reply, $a['html'], $q);
        }
        foreach (['Hi, where is a pharmacy?', 'how are you open today pharmacy', 'salam, NADRA kahan hai'] as $q) {
            $this->assertNotSame('greeting', assistant_answer($q, null)['intent'], $q);
        }
    }

    protected function tearDown(): void
    {
        set_lang('en');
    }

    public function test_listings_answer_has_name_and_call_link(): void
    {
        $this->makeBusiness(['name' => 'Shifa Medical Store', 'category' => 'pharmacy', 'area' => 'Topanwala', 'phone' => '0300-1234567']);
        $a = assistant_answer('pharmacy in topanwala', null);
        $this->assertSame('listings', $a['intent']);
        $this->assertTrue($a['understood']);
        $this->assertStringContainsString('Shifa Medical Store', $a['html']);
        $this->assertStringContainsString('href="tel:03001234567"', $a['html']);
        $this->assertStringContainsString('directory.php?', $a['html']);
    }

    /** Reported 2026-12-25: long everyday questions skipped the listings and the AI said it was "not allowed" to help. */
    public function test_long_everyday_questions_still_list_places(): void
    {
        $this->makeBusiness(['name' => 'City Hospital', 'category' => 'hospital', 'area' => 'Saddar']);
        $this->makeBusiness(['name' => 'City School', 'category' => 'school', 'area' => 'Saddar']);
        foreach ([
            'مجھے یہ بتاؤ کہ میرے قریب ابھی ہسپتال کون سا موجود ہے جو کہ بہت اچھے ریٹڈ ہوتے ہیں۔' => 'City Hospital',
            'mujhe batao mere qareeb abhi konsa hospital mojood hai jo bohat ache rated hote hain' => 'City Hospital',
            'tell me which highly rated hospital is available near me right now' => 'City Hospital',
            'بچوں کے لیے اچھا سکول بتا دیں' => 'City School',
        ] as $q => $name) {
            $a = assistant_answer($q, null);
            $this->assertTrue($a['understood'], $q);
            $this->assertStringContainsString($name, $a['html'], $q);
        }
    }

    public function test_rating_questions_say_we_have_no_ratings(): void
    {
        $this->makeBusiness(['name' => 'City Hospital', 'category' => 'hospital']);
        $this->assertStringContainsString('do not have ratings', assistant_answer('top rated hospital', null)['html']);
        $this->assertStringNotContainsString('do not have ratings', assistant_answer('hospital', null)['html']);
    }

    public function test_area_with_no_match_falls_back_to_whole_category(): void
    {
        $this->makeBusiness(['name' => 'City Pharmacy', 'category' => 'pharmacy', 'area' => 'Saddar']);
        $a = assistant_answer('pharmacy in nowhereville', null);
        $this->assertTrue($a['understood']);
        $this->assertStringContainsString('City Pharmacy', $a['html']);
        $this->assertStringContainsString('nowhereville', $a['html']); // says the area had no match
    }

    public function test_donor_phone_is_never_in_an_answer(): void
    {
        $u = $this->makeUser();
        donor_save($u, ['healthy' => '1', 'agree' => '1', 'blood_group' => 'O+', 'area' => 'Saddar', 'phone' => '0333-7654321', 'available' => '1']);
        $this->approveDonors();
        $guest = assistant_answer('O+ blood saddar', null);
        $this->assertSame('donors', $guest['intent']);
        $this->assertStringNotContainsString('7654321', $guest['html']);
        $member = assistant_answer('O+ blood saddar', ['id' => $u, 'is_admin' => 0]);
        $this->assertStringNotContainsString('7654321', $member['html']);
        $this->assertStringContainsString('donors.php?group=O%2B', $member['html']);
        $this->assertStringContainsString('hospital always tests', $member['html']);
    }

    public function test_mandi_item_without_rates(): void
    {
        $a = assistant_answer('tamatar ka rate', null);
        $this->assertSame('mandi', $a['intent']);
        $this->assertStringContainsString('not', strtolower($a['html']));
    }

    public function test_mandi_item_with_rate(): void
    {
        $id = (int)db()->query("SELECT id FROM mandi_items WHERE name_en = 'Tomato'")->fetchColumn();
        mandi_save_day(date('Y-m-d'), [$id => ['min' => '80', 'max' => '100']]);
        $a = assistant_answer('ٹماٹر کی قیمت', null);
        $this->assertStringContainsString('80 – 100', $a['html']);
    }

    public function test_unknown_is_not_understood_and_offers_examples(): void
    {
        $a = assistant_answer('kya hai', null);
        $this->assertSame('unknown', $a['intent']);
        $this->assertFalse($a['understood']);
        $this->assertStringContainsString('O+', $a['html']);
    }

    /** A known category with no listings is understood: our "none listed yet, add one" beats a vague AI answer. */
    public function test_empty_category_is_understood(): void
    {
        $a = assistant_answer('grocery', null);
        $this->assertSame('listings', $a['intent']);
        $this->assertTrue($a['understood']);
        $this->assertStringContainsString('add.php', $a['html']);
        $this->assertStringContainsString('directory.php', $a['html']);
    }

    public function test_no_results_for_free_text_is_not_understood(): void
    {
        $a = assistant_answer('zzqqxx', null);
        $this->assertFalse($a['understood']);
        $this->assertStringContainsString('add.php', $a['html']);
    }

    public function test_output_is_escaped(): void
    {
        $this->makeBusiness(['name' => '<b>Bold</b> Shop', 'category' => 'grocery']);
        $a = assistant_answer('bold', null);
        $this->assertStringContainsString('&lt;b&gt;Bold&lt;/b&gt;', $a['html']);
        $this->assertStringNotContainsString('<b>Bold', $a['html']);
        $x = assistant_answer('<img src=x onerror=alert(1)>', null);
        $this->assertStringNotContainsString('<img', $x['html']);
    }

    public function test_answers_in_urdu(): void
    {
        set_lang('ur');
        $a = assistant_answer('kya hai', null);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $a['html']);
    }

    private function primePrayerCache(): void
    {
        $times = json_encode(['data' => ['timings' => ['Fajr' => '05:40', 'Sunrise' => '07:07', 'Dhuhr' => '12:10',
            'Asr' => '15:36', 'Maghrib' => '17:13', 'Isha' => '18:40']]]);
        foreach (array_keys(PRAYER_FIQH) as $f) cached_json(prayer_url(date('d-m-Y'), $f), 86400, function () use ($times) { return $times; });
    }

    public function test_prayer_answer_all_fiqh(): void
    {
        $this->primePrayerCache();
        $html = assistant_answer('namaz ka waqt', null)['html'];
        foreach (['Hanafi', 'Jafaria', 'Ahl-e-Hadith'] as $f) $this->assertStringContainsString($f, $html);
        $this->assertSame(1, substr_count($html, '<table')); // one table, a column per fiqh
    }

    public function test_prayer_answer_one_fiqh(): void
    {
        $this->primePrayerCache();
        $html = assistant_answer('namaz jafaria', null)['html'];
        $this->assertStringContainsString('Jafaria', $html);
        $this->assertStringNotContainsString('Hanafi', $html);
    }

    public function test_calendar_answer(): void
    {
        $a = assistant_answer('aaj islami tareekh', null);
        $this->assertSame('calendar', $a['intent']);
        $this->assertTrue($a['understood']);
        $this->assertStringContainsString(e(hijri_format(hijri_from_date(date('Y-m-d')))), $a['html']);
        $this->assertStringContainsString('calendar.php', $a['html']);
        $this->assertStringContainsString('moon sighting', $a['html']);
    }

    public function test_eid_answer_names_both(): void
    {
        $html = assistant_answer('eid kab hai', null)['html'];
        $this->assertStringContainsString('Eid ul-Fitr', $html);
        $this->assertStringContainsString('Eid ul-Adha', $html);
    }

    public function test_jobs_and_notices_intents(): void
    {
        $this->assertSame('jobs', assistant_answer('naukri', null)['intent']);
        $this->assertSame('notices', assistant_answer('bijli', null)['intent']);
    }
}
