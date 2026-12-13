<?php
/** General questions must not turn into listing searches on stray words ("a", "city", "khan"), so they reach the AI. */
class AssistantWordMatchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->makeBusiness(['name' => 'Gomal University - City Campus', 'category' => 'college', 'area' => 'Dera Ismail Khan']);
        $this->makeBusiness(['name' => 'Al Madina Restaurant', 'category' => 'restaurant', 'area' => 'Bannu Road', 'address' => 'Dera Ismail Khan']);
        $this->makeBusiness(['name' => 'Shifa Pharmacy', 'category' => 'pharmacy', 'area' => 'Saddar']);
    }

    /** @dataProvider generalQuestions */
    public function test_general_questions_are_not_understood_so_ai_answers(string $q): void
    {
        $a = assistant_answer($q, null);
        $this->assertFalse($a['understood'], $q . ' → ' . strip_tags($a['html']));
    }

    public function generalQuestions(): array
    {
        return [
            ['What is Dera Ismail Khan famous for?'],
            ['How do I get a domicile certificate?'],
            ['what is the history of this city'],
            ['Give me the phone number of Ali Khan'],
            ['call me on 0300-1234567 about rishta'],
            ['DI Khan kis cheez ke liye mashhoor hai'],
            ['ڈیرہ اسماعیل خان کس چیز کے لیے مشہور ہے؟'],
        ];
    }

    public function test_name_and_area_searches_still_work(): void
    {
        $this->assertStringContainsString('Al Madina Restaurant', assistant_answer('al madina', null)['html']);
        $this->assertStringContainsString('Gomal University', assistant_answer('gomal university', null)['html']);
        $a = assistant_answer('pharmacy in saddar', null);
        $this->assertTrue($a['understood']);
        $this->assertStringContainsString('Shifa Pharmacy', $a['html']);
    }

    public function test_category_with_extra_words_still_drops_the_unknown_ones(): void
    {
        $a = assistant_answer('cheap pharmacy saddar please', null);
        $this->assertTrue($a['understood']);
        $this->assertStringContainsString('Shifa Pharmacy', $a['html']);
    }

    public function test_city_name_with_category_lists_the_category(): void
    {
        $a = assistant_answer('restaurants in dera ismail khan', null);
        $this->assertTrue($a['understood']);
        $this->assertStringContainsString('Al Madina Restaurant', $a['html']);
    }
}
