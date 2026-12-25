<?php
final class SpecialtyTest extends TestCase
{
    /** @dataProvider questions */
    public function test_parse(string $q, ?string $specialty, string $terms = ''): void
    {
        $p = assistant_parse($q);
        $this->assertSame($specialty, $p['specialty'], $q);
        if ($specialty !== null) {
            $this->assertSame('listings', $p['intent']);
            $this->assertSame($terms, $p['terms']);
        }
    }

    public function questions(): array
    {
        return [
            ['heart doctor', 'heart'], ['dil ka doctor kahan hai', 'heart'], ['ڈی آئی خان میں دل کا ڈاکٹر کون سا ہے', 'heart'], ['cardiologist', 'heart'],
            ['skin specialist in saddar', 'skin', 'saddar'], ['sugar ka acha doctor', 'diabetes'], ['bachon ka doctor', 'child'], ['eye surgeon', 'eye'],
            ['dentist', 'dental'], ['lady doctor', 'women'], ['aankhon ka hospital', 'eye'], ['mehmood eye hospital', 'eye', 'mehmood'],
            // not a specialty question
            ['doctor', null], ['جلدی ڈاکٹر چاہیے', null], ['sugar rate', null], ['kids school', null], ['skin cream shop', null], ['baby clothes', null],
        ];
    }

    public function test_every_label_is_understood_as_its_own_specialty(): void
    {
        foreach (SPECIALTIES as $slug => [$en, $ur]) {
            $this->assertSame($slug, assistant_parse($en)['specialty'], $en);
            $this->assertSame($slug, assistant_parse($ur)['specialty'], $ur);
        }
    }

    public function test_search_finds_only_that_specialty_by_name_or_description(): void
    {
        $this->makeBusiness(['name' => 'Rauf Medical Lab', 'category' => 'doctor']);
        $this->makeBusiness(['name' => 'City Dental Clinic', 'category' => 'doctor', 'area' => 'Saddar']);
        $this->makeBusiness(['name' => 'Dr. Khan', 'category' => 'doctor', 'description' => 'Heart specialist']);
        $this->makeBusiness(['name' => 'Dr. Rizwan Skin Laser', 'category' => 'beauty']);
        $this->makeBusiness(['name' => 'Heart Beauty Salon', 'category' => 'beauty']);
        $names = function (string $q): array { return array_column(listing_search($q, null)['items'], 'name'); };
        $this->assertSame(['Dr. Khan'], $names('heart doctor'));
        $this->assertSame(['Dr. Khan'], $names('دل کا ڈاکٹر'));
        $this->assertSame(['City Dental Clinic'], $names('dentist saddar'));
        $this->assertSame(['Dr. Rizwan Skin Laser'], $names('skin specialist'));
        $this->assertSame([], $names('dentist topanwala'));
    }

    public function test_answer_when_none_is_listed_points_to_general_hospitals(): void
    {
        $this->makeBusiness(['name' => 'Rauf Medical Lab', 'category' => 'doctor']);
        $this->makeBusiness(['name' => 'Mehmood Eye Hospital', 'category' => 'hospital']);
        $this->makeBusiness(['name' => 'DHQ Hospital', 'category' => 'hospital']);
        $a = assistant_answer('heart doctor', null);
        $this->assertTrue($a['understood']);
        $this->assertStringContainsString('none listed yet', $a['html']);
        $this->assertStringContainsString('DHQ Hospital', $a['html']);
        $this->assertStringNotContainsString('Rauf Medical Lab', $a['html']);
        $this->assertStringNotContainsString('Mehmood Eye', $a['html']);
    }

    public function test_answer_says_so_when_the_area_has_none(): void
    {
        $this->makeBusiness(['name' => 'City Dental Clinic', 'category' => 'doctor', 'area' => 'Topanwala']);
        $a = assistant_answer('dentist in saddar', null);
        $this->assertStringContainsString('None found in Saddar', $a['html']);
        $this->assertStringContainsString('City Dental Clinic', $a['html']);
    }
}
