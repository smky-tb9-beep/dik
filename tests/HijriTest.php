<?php
class HijriTest extends TestCase
{
    protected function tearDown(): void
    {
        set_lang('en');
    }

    /** Pakistani (Ruet-e-Hilal) dates; offset 0 matches these. */
    public function test_matches_pakistan_dates(): void
    {
        $pairs = ['2024-04-10' => [1, 10, 1445], '2024-06-17' => [10, 12, 1445], '2024-07-08' => [1, 1, 1446],
            '2024-07-17' => [10, 1, 1446], '2025-03-31' => [1, 10, 1446], '2025-06-07' => [10, 12, 1446], '2026-12-13' => [3, 7, 1448]];
        foreach ($pairs as $g => $h) $this->assertSame($h, hijri_from_date($g, 0), $g);
    }

    public function test_ramadan_needs_offset(): void
    {
        $this->assertSame([2, 9, 1445], hijri_from_date('2024-03-12', 0));
        $this->assertSame([1, 9, 1445], hijri_from_date('2024-03-12', -1));
        $this->assertSame([1, 9, 1446], hijri_from_date('2025-03-02', -1));
    }

    public function test_offset_crosses_year(): void
    {
        $h = hijri_from_date('2024-07-08', -1);
        $this->assertSame([12, 1445], [$h[1], $h[2]]);
    }

    public function test_offset_from_setting_is_clamped(): void
    {
        setting_set('hijri_offset', '9');
        $this->assertSame(hijri_from_date('2024-07-08', 2), hijri_from_date('2024-07-08'));
        setting_set('hijri_offset', 'abc');
        $this->assertSame(hijri_from_date('2024-07-08', 0), hijri_from_date('2024-07-08'));
    }

    public function test_next_today_is_zero(): void
    {
        $this->assertSame(['date' => '2024-07-17', 'days' => 0], hijri_next('1-10', '2024-07-17'));
    }

    public function test_next_rolls_to_next_year(): void
    {
        $d = hijri_next('1-10', '2024-07-18')['days'];
        $this->assertGreaterThanOrEqual(340, $d);
        $this->assertLessThanOrEqual(360, $d);
    }

    public function test_upcoming(): void
    {
        $u = hijri_upcoming('2024-07-12');
        $this->assertSame('1-9', $u['key']);
        $this->assertSame(4, $u['days']);
        $this->assertSame('2024-07-16', $u['date']);
    }

    public function test_format_en_ur(): void
    {
        $this->assertSame('3 Rajab 1448', hijri_format([3, 7, 1448]));
        set_lang('ur');
        $this->assertSame('3 رجب 1448', hijri_format([3, 7, 1448]));
    }

    public function test_names_have_urdu(): void
    {
        $ur = require __DIR__ . '/../lang/ur.php';
        foreach (array_merge(HIJRI_MONTHS, array_values(ISLAMIC_DAYS)) as $name) $this->assertArrayHasKey($name, $ur);
    }
}
