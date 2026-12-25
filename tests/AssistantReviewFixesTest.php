<?php
class AssistantReviewFixesTest extends TestCase
{
    /** @dataProvider parses */
    public function test_parse(string $q, array $expect): void
    {
        $p = assistant_parse($q);
        foreach ($expect as $k => $v) $this->assertSame($v, $p[$k], "$k for: $q");
    }

    public function parses(): array
    {
        return [
            // I-1 Arabic heh and two-character madda
            'arabic heh' => ["\u{0647}سپتال", ['intent' => 'listings', 'category' => 'hospital']],
            'arabic heh in area' => ["میڈیکل اسٹور ٹوپانوال\u{0647}", ['terms' => 'ٹوپانوالہ']],
            'split madda' => ["\u{0627}\u{0653}لو کی قیمت", ['intent' => 'mandi', 'item' => 'Potato']],
            // I-2 blood groups: +ve spelling yes, false positives no
            'o+ve' => ['O+ve blood', ['intent' => 'donors', 'blood_group' => 'O+']],
            'b-ve' => ['b-ve donor', ['intent' => 'donors', 'blood_group' => 'B-']],
            'ab+ve alone' => ['ab+ve', ['intent' => 'donors', 'blood_group' => 'AB+']],
            'grade school' => ['a+ grade school', ['intent' => 'listings', 'category' => 'school']],
            'sector a -' => ['school in sector a - saddar', ['intent' => 'listings', 'category' => 'school']],
            'pos machine' => ['atm or a pos machine', ['intent' => 'listings', 'category' => 'bank']],
            // I-3 mixed: second category is reported, not searched
            'two categories' => ['pharmacy and doctor in saddar', ['category' => 'pharmacy', 'alt_category' => 'doctor', 'terms' => 'saddar']],
            // I-4 food words with a category stay listings; with a price word or alone they are mandi
            'chicken restaurant' => ['chicken restaurant', ['intent' => 'listings', 'category' => 'restaurant']],
            'urdu food restaurant' => ['دال چاول ریسٹورنٹ', ['intent' => 'listings', 'category' => 'restaurant']],
            'hotel rates' => ['hotel rates', ['intent' => 'listings', 'category' => 'hotel']],
            'chicken alone' => ['chicken', ['intent' => 'mandi', 'item' => 'Chicken']],
            'chicken rate' => ['chicken rate', ['intent' => 'mandi', 'item' => 'Chicken']],
            // lexicon clashes
            'medical college' => ['medical college', ['category' => 'college']],
            'nai dukan' => ['nai dukan saddar', ['category' => null]],
        ];
    }

    public function test_mixed_question_offers_the_other_category_and_keeps_area(): void
    {
        $this->makeBusiness(['name' => 'Saddar Pharmacy', 'category' => 'pharmacy', 'area' => 'Saddar']);
        $this->makeBusiness(['name' => 'Far Pharmacy', 'category' => 'pharmacy', 'area' => 'Topanwala']);
        $a = assistant_answer('pharmacy and doctor in saddar', null);
        $this->assertStringContainsString('Saddar Pharmacy', $a['html']);
        $this->assertStringNotContainsString('Far Pharmacy', $a['html']);
        $this->assertStringContainsString('Doctors &amp; Clinics', $a['html']); // both parts are answered
    }

    public function test_unknown_extra_word_is_dropped_per_word(): void
    {
        $this->makeBusiness(['name' => 'Saddar Pharmacy', 'category' => 'pharmacy', 'area' => 'Saddar']);
        $this->makeBusiness(['name' => 'Far Pharmacy', 'category' => 'pharmacy', 'area' => 'Topanwala']);
        $a = assistant_answer('cheap pharmacy saddar', null);
        $this->assertStringContainsString('Saddar Pharmacy', $a['html']);
        $this->assertStringNotContainsString('Far Pharmacy', $a['html']);
    }

    public function test_empty_category_has_no_contradictory_sentence(): void
    {
        $a = assistant_answer('dentist in xyz', null);
        $this->assertStringNotContainsString('Here are all of them', $a['html']);
    }

    public function test_examples_are_keyboard_buttons(): void
    {
        $a = assistant_answer('kya hai', null);
        $this->assertStringContainsString('<button type="button" class="chip">', $a['html']);
    }

    public function test_fab_has_accessible_name_and_targets_are_44px(): void
    {
        $view = file_get_contents(__DIR__ . '/../src/view.php');
        $this->assertMatchesRegularExpression('/class="ask-fab"[^>]*aria-label=/', $view);
        $css = file_get_contents(__DIR__ . '/../public/style.css');
        $this->assertStringNotContainsString('min-height:32px', $css);
        $this->assertStringContainsString('.ask-close{min-height:44px;width:44px', $css);
    }
}
