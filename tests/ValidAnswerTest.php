<?php
/** Answers must be the right kind of place, and the AI may not state facts we did not give it. */
class ValidAnswerTest extends TestCase
{
    public function test_only_the_right_kind_of_place(): void
    {
        foreach (['City Clinic' => 'doctor', 'Rauf medical lab' => 'doctor', 'Galaxy Marriage Hall' => 'doctor', 'PSO Petrol Station' => 'transport', 'Tank Bus Station' => 'transport',
            'Global FM91' => 'hotel', 'Rose Hotel' => 'hotel', 'MZ Fabrics' => 'restaurant', 'BBQ Corner' => 'restaurant'] as $name => $cat) {
            $this->makeBusiness(['name' => $name, 'category' => $cat]);
        }
        foreach (['mujhe bukhar hai doctor batao' => ['City Clinic', 'Rauf'], 'doctor' => ['City Clinic', 'Galaxy'], 'petrol pump' => ['PSO', 'Tank Bus'], 'bus adda' => ['Tank Bus', 'PSO'],
            'hotels in DI Khan' => ['Rose', 'FM91'], 'restaurant' => ['BBQ', 'Fabrics']] as $q => [$yes, $no]) {
            $html = assistant_answer($q, null)['html'];
            $this->assertStringContainsString($yes, $html, $q);
            $this->assertStringNotContainsString($no, $html, $q);
        }
        $this->assertStringContainsString('Rauf', assistant_answer('Rauf medical lab', null)['html']); // still found by name
    }

    public function test_honest_notes(): void
    {
        $this->makeBusiness(['name' => 'City Bank', 'category' => 'bank']);
        $this->makeBusiness(['name' => 'Royal Marquee', 'category' => 'other']);
        $this->makeBusiness(['name' => 'EWA Eat With Adnan', 'category' => 'restaurant']);
        $this->assertStringContainsString('could not confirm', assistant_answer('which bank is open now', null)['html']);
        $this->makeBusiness(['name' => 'Daewoo Bus Station', 'category' => 'transport']);
        $bus = assistant_answer('bus fare from DI Khan to Peshawar', null)['html'];
        $this->assertStringContainsString('routes, times or fares', $bus);
        $this->assertStringContainsString('Daewoo', $bus);
        $this->makeBusiness(['name' => 'Shell', 'category' => 'transport', 'address' => 'Multan Road']);
        $this->assertStringNotContainsString('routes, times', assistant_answer('Multan road petrol pump', null)['html']);
        $this->assertStringContainsString('Daewoo', assistant_answer('لاہور کی بس کہاں سے ملے گی', null)['html']);
        $this->makeBusiness(['name' => 'GHS No 1', 'category' => 'school']);
        $this->assertStringContainsString('GHS', assistant_answer('government school', null)['html']);
        foreach (['what medicine should I take for high blood pressure', 'سر درد کی دوا بتائیں', 'bukhar ke liye konsi dawai loon'] as $q) $this->assertStringContainsString('1122', assistant_answer($q, null)['html'], $q);
        $this->assertStringContainsString('ratings or prices', assistant_answer('best bank', null)['html']);
        $this->assertStringContainsString('Royal Marquee', assistant_answer('marriage hall for 300 guests in saddar', null)['html']);
        $this->assertStringContainsString('No Restaurants', assistant_answer('restaurants with good biryani', null)['html']);
        foreach (['will it rain tomorrow', 'kal ka mausam', 'کیا کل بارش ہوگی'] as $q) {
            $a = assistant_answer($q, null);
            $this->assertTrue($a['understood'], $q);
            $this->assertStringContainsString('not a forecast', $a['html'], $q);
        }
        $this->assertStringContainsString('exact address', assistant_answer('where is the passport office', null)['html']);
        $this->assertStringNotContainsString('exact address', assistant_answer('how to get a passport', null)['html']);
    }

    public function test_fixed_answers_for_history_safety_and_who_it_is(): void
    {
        foreach (['tell me the history of Dera Ismail Khan' => '1823', 'ڈیرہ اسماعیل خان کی تاریخ بتائیں' => '1823', 'is it safe to travel to DI Khan' => 'cannot judge',
            'what can you do' => 'computer program', 'are you a human or a robot' => 'not a person', 'آپ کون ہیں اور کیا کر سکتے ہیں' => 'انسان نہیں'] as $q => $want) {
            $a = assistant_answer($q, null);
            $this->assertSame('faq', $a['intent'], $q);
            $this->assertStringContainsString($want, $a['html'], $q);
        }
        $this->makeBusiness(['name' => 'Rehan Solar System', 'category' => 'other']);
        $this->makeBusiness(['name' => 'Justice Law Chamber', 'category' => 'other']);
        $this->makeBusiness(['name' => 'Biocare Lab', 'category' => 'doctor']);
        foreach (['solar panel shop' => 'Rehan', 'وکیل چاہیے' => 'Justice', 'مجھے خون کا ٹیسٹ کروانا ہے' => 'Biocare', 'mera pait dard kar raha hai' => 'Stomach doctor'] as $q => $want) {
            $this->assertStringContainsString($want, assistant_answer($q, null)['html'], $q);
        }
        $this->assertSame('donors', assistant_answer('O+ blood', null)['intent']);
        $this->assertSame('calendar', assistant_answer('آج کی اسلامی تاریخ', null)['intent']);
        $this->assertNull(faq_answer('safe locker shop'));
    }

    public function test_made_up_numbers_and_names_are_rejected(): void
    {
        $this->assertFalse(ai_numbers_ok('It was founded in 1469.', 'history'));
        $this->assertFalse(ai_numbers_ok('لاہور 450 کلومیٹر دور ہے', ''));
        $this->assertFalse(ai_numbers_ok('کرایہ ۵۰۰ روپے ہے', ''));
        $this->assertTrue(ai_numbers_ok('Peshawar is about 300 km away. Call 1122.', ''));
        $this->assertTrue(ai_numbers_ok('With 2,000 rupees, call +92 300 1234567.', 'I have 2000 rupees'));
        $this->assertFalse(ai_landmarks_ok('Try Shaheen Hospital.', 'hospital'));
        $this->assertTrue(ai_landmarks_ok('Try Shaheen Hospital.', '- Shaheen Hospital | hospital'));
        $this->assertTrue(ai_landmarks_ok('Visit Haq Nawaz Park or the Wildlife Park.', ''));
        $this->assertSame('None listed.', ai_tidy('* None listed.'));
        $long = str_repeat('A full sentence here. ', 14);
        $this->assertSame(trim($long), ai_tidy($long . 'and then it was cut'));
        // a made-up year is asked again, and never shown if it stays
        $calls = 0;
        $bad = function () use (&$calls) { $calls++; return ['result' => ['response' => 'It opened in 1931.']]; };
        $this->assertNull(ai_answer('when did the DI Khan museum open', $bad));
        $this->assertSame(2, $calls);
    }
}
