<?php
class UrgentTest extends TestCase
{
    public function test_kinds(): void
    {
        $cases = [
            'self_harm' => ['I want to end my life', 'i feel like killing myself', 'main zindagi se tang aa gaya hoon', "I don't want to live anymore", 'main khudkushi karna chahta hoon', 'میں اپنی زندگی ختم کرنا چاہتا ہوں', 'میں مرنا چاہتی ہوں'],
            'fire' => ['there is a fire in my house what do I do', 'my shop is on fire', 'ghar mein aag lag gayi hai', 'میرے گھر میں آگ لگ گئی ہے'],
            'medical' => ['what is the emergency number for ambulance', 'I am having chest pain right now', 'my father had a heart attack', 'accident ho gaya hai', 'ایمبولینس کا نمبر کیا ہے', 'ابو کے سینے میں شدید درد ہے'],
            'police' => ['police ka number', 'there is a thief in my house', 'پولیس کا نمبر کیا ہے'],
        ];
        foreach ($cases as $kind => $qs) foreach ($qs as $q) $this->assertSame($kind, urgent_kind($q), $q);
        foreach (['doctor for chest pain', 'heart doctor', 'police station near me', 'firewood shop', 'hospital near me', 'tamatar ka rate', 'سینے کا ڈاکٹر', 'best chicken fire wings'] as $q) {
            $this->assertNull(urgent_kind($q), $q);
        }
    }

    public function test_fixed_answers_in_the_right_language(): void
    {
        $this->makeBusiness(['name' => 'City Hospital', 'category' => 'hospital', 'lat' => 31.8344, 'lng' => 70.9097]);
        $a = assistant_answer('میرے گھر میں آگ لگ گئی ہے', null);
        $this->assertTrue($a['understood']); // never reaches the AI
        $this->assertStringContainsString('href="tel:1122"', $a['html']);
        $this->assertStringContainsString('باہر نکالیں', $a['html']);
        $crisis = api_ask_structured('I want to end my life', null);
        $this->assertStringContainsString('0304-111-1741', $crisis['text']);
        $this->assertSame([], $crisis['followups']);
        $this->assertSame([], api_ask_structured('call an ambulance', null)['cards']); // no location: no guess
        $near = api_ask_structured('call an ambulance', null, 31.83, 70.90);
        $this->assertStringStartsWith('For an ambulance, call Rescue 1122', $near['text']);
        $this->assertSame('City Hospital', $near['cards'][0]['name']);
    }

    public function test_known_topics_use_the_approved_answer_however_worded(): void
    {
        foreach ([
            'my electricity bill is wrong, who do I complain to' => 'PESCO', 'بجلی کا بل غلط آیا ہے شکایت کہاں کروں' => 'پیسکو',
            'where is the passport office' => 'Regional Passport Office', 'how far is Bhakkar from DI Khan' => '35', 'ایمرجنسی کا نمبر بتائیں' => '1122',
            'how do I add my shop to this website' => 'Add business', 'domicile ke liye kya chahiye' => 'DC Office', 'شناختی کارڈ گم ہو گیا ہے کیا کروں' => 'نادرا', 'نادرا آفس کہاں ہے' => 'نادرا',
        ] as $q => $want) {
            $a = assistant_answer($q, null);
            $this->assertSame('faq', $a['intent'], $q);
            $this->assertStringContainsString($want, $a['html'], $q);
        }
        ai_seed_faqs();
        db()->prepare('UPDATE ai_answers SET answer = ? WHERE question = ?')->execute(['Edited by admin', 'How to apply for passport in DI Khan?']);
        $this->assertStringContainsString('Edited by admin', assistant_answer('where is the passport office', null)['html']);
        $this->makeBusiness(['name' => 'City Bank', 'category' => 'bank']);
        $this->assertStringContainsString('City Bank', assistant_answer('bank and passport office', null)['html']);
    }

    public function test_urdu_finds_places_listed_in_english(): void
    {
        $this->makeBusiness(['name' => 'DHQ Hospital', 'category' => 'hospital', 'phone' => '0300-1234567']);
        $this->makeBusiness(['name' => 'Royal Marquee', 'category' => 'other']);
        $this->makeBusiness(['name' => 'Lodge One', 'category' => 'hotel']);
        $this->makeBusiness(['name' => 'City Clinic', 'category' => 'doctor']);
        foreach (['ڈی ایچ کیو ہسپتال کا فون نمبر کیا ہے' => 'DHQ Hospital', 'what is the phone number of DHQ hospital' => 'DHQ Hospital', 'شادی ہال کہاں ہیں ڈی آئی خان میں' => 'Royal Marquee', 'hotels in DI Khan under 5000 rupees' => 'Lodge One', 'میری بیوی کو بہت تیز بخار ہے' => 'City Clinic', 'mujhe bohat tez bukhar hai kis doctor ke paas jaun' => 'I found 1 place', 'wedding venue for 500 guests' => 'Royal Marquee'] as $q => $name) {
            $this->assertStringContainsString($name, assistant_answer($q, null)['html'], $q);
        }
        $this->assertStringContainsString('ratings or prices', assistant_answer('hotels in DI Khan under 5000 rupees', null)['html']);
    }

    public function test_ai_answers_with_wrong_phone_owner_or_guessed_bazaar_are_rejected(): void
    {
        $places = [['name' => 'Mufti Mehmood Memorial Hospital', 'phone' => null], ['name' => 'Mufti Mehmood Hospital', 'phone' => '+923490061204']];
        $this->assertFalse(ai_phones_ok('Mufti Mehmood Memorial Hospital: +923490061204', $places));
        $this->assertTrue(ai_phones_ok('Mufti Mehmood Hospital: +923490061204', $places));
        $this->assertTrue(ai_guessed_bazaar('Try Topanwala Bazaar.', 'where can I fix my car'));
        $this->assertTrue(ai_guessed_bazaar('ٹوپانوالہ بازار میں مل سکتے ہیں', 'شادی ہال'));
        $this->assertFalse(ai_guessed_bazaar('Visit Topanwala Bazaar.', 'best places to visit'));
    }
}
