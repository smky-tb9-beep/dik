<?php
class HijriMonthsTest extends TestCase
{
    private function length(int $y, int $m): int
    {
        [$ny, $nm] = $m === 12 ? [$y + 1, 1] : [$y, $m + 1];
        return (int)round((strtotime(hijri_month_start($ny, $nm)['date']) - strtotime(hijri_month_start($y, $m)['date'])) / 86400);
    }

    private function assertRefused(int $y, int $m, string $ymd): void
    {
        $n = db()->query('SELECT COUNT(*) FROM hijri_months')->fetchColumn();
        try {
            hijri_confirm($y, $m, $ymd);
            $this->fail("expected $ymd to be refused");
        } catch (FieldException $e) {
            $this->assertSame('starts_on', $e->field);
        }
        $this->assertSame($n, db()->query('SELECT COUNT(*) FROM hijri_months')->fetchColumn());
    }

    public function test_month_starts_match_the_plain_calculation(): void
    {
        foreach ([1445, 1446, 1447, 1448, 1449, 1460] as $y) {
            foreach (range(1, 12) as $m) $this->assertSame([1, $m, $y], hijri_from_date(hijri_month_start($y, $m)['date'], 0));
        }
        for ($i = 0; $i < 800; $i++) {
            $d = date('Y-m-d', strtotime("2026-01-01 +$i day"));
            $this->assertSame(hijri_from_date($d, 0), hijri_from_date($d), $d);
        }
    }

    public function test_confirmed_month_moves_later_ones(): void
    {
        hijri_confirm(1448, 9, '2027-02-09');
        $this->assertSame([1, 9, 1448], hijri_from_date('2027-02-09'));
        $this->assertSame([29, 8, 1448], hijri_from_date('2027-02-08'));
        $this->assertSame(['date' => '2027-03-11', 'confirmed' => false], hijri_month_start(1448, 10));
        $this->assertSame('2027-03-11', hijri_next('10-1', '2027-02-10')['date']);
    }

    public function test_confirmed_month_stays(): void
    {
        hijri_confirm(1448, 9, '2027-02-09');
        hijri_confirm(1448, 10, '2027-03-10');
        $this->assertSame([1, 9, 1448], hijri_from_date('2027-02-09'));
        $this->assertSame([29, 9, 1448], hijri_from_date('2027-03-09'));
        $this->assertSame([1, 10, 1448], hijri_from_date('2027-03-10'));
    }

    public function test_skipped_month_keeps_29_or_30_days(): void
    {
        foreach (['2027-02-07', '2027-02-08', '2027-02-09'] as $ramadan) {
            db()->exec('DELETE FROM hijri_months');
            hijri_rows(true);
            hijri_confirm(1448, 7, '2026-12-11');
            hijri_confirm(1448, 9, $ramadan);
            foreach ([7, 8, 9] as $m) $this->assertContains($this->length(1448, $m), [29, 30], "$ramadan month $m");
            $this->assertFalse(hijri_month_start(1448, 8)['confirmed']);
        }
    }

    public function test_many_skipped_months(): void
    {
        hijri_confirm(1448, 1, '2026-06-17');
        hijri_confirm(1449, 1, '2027-06-07');
        foreach (range(1, 12) as $m) $this->assertContains($this->length(1448, $m), [29, 30], "month $m");
    }

    public function test_refuses_impossible_dates(): void
    {
        hijri_confirm(1448, 8, '2027-01-10');
        $this->assertRefused(1448, 9, '2027-02-07');  // 28 days
        $this->assertRefused(1448, 9, '2027-02-10');  // 31 days
        $this->assertRefused(1448, 11, '2027-04-11'); // 3 days from the calculated date
        $this->assertRefused(1448, 9, '2027-02-30');
        $this->assertRefused(1448, 9, 'soon');
        $this->assertRefused(1448, 13, '2027-02-08');
        $this->assertRefused(1448, 8, '2027-01-10');  // already answered
        hijri_confirm(1448, 10, '2027-03-10');
        $this->assertRefused(1448, 7, '2026-12-13');  // would leave Rajab 28 days
    }

    public function test_question_from_29th(): void
    {
        hijri_confirm(1448, 8, '2027-01-10');
        $this->assertNull(hijri_question('2027-02-06')); // the 28th
        $q = ['hy' => 1448, 'hm' => 9, 'dates' => ['2027-02-08', '2027-02-09']];
        foreach (['2027-02-07', '2027-02-08', '2027-02-12'] as $day) $this->assertSame($q, hijri_question($day), $day);
        hijri_confirm(1448, 9, '2027-02-09');
        $this->assertNull(hijri_question('2027-02-08'));
        $this->assertNull(hijri_question('2027-02-12'));
    }

    public function test_first_question_is_the_current_month(): void
    {
        $q = hijri_question('2026-12-28');
        $this->assertSame([1448, 7], [$q['hy'], $q['hm']]);
        $this->assertSame(['2026-12-10', '2026-12-11', '2026-12-12'], $q['dates']);
    }

    public function test_thirtieth_is_expected(): void
    {
        hijri_confirm(1448, 9, '2027-02-08');
        $this->assertTrue(hijri_confirmed('2027-03-08'));
        $this->assertSame([30, 9, 1448], hijri_from_date('2027-03-09'));
        $this->assertFalse(hijri_confirmed('2027-03-09'));
        $this->assertFalse(hijri_confirmed('2027-03-10'));
        hijri_confirm(1448, 10, '2027-03-10');
        $this->assertTrue(hijri_confirmed('2027-03-09'));
    }

    public function test_undo_latest_only(): void
    {
        hijri_undo();
        hijri_confirm(1448, 9, '2027-02-09');
        hijri_confirm(1448, 10, '2027-03-10');
        hijri_undo();
        $this->assertTrue(hijri_month_start(1448, 9)['confirmed']);
        $this->assertSame(['date' => '2027-03-11', 'confirmed' => false], hijri_month_start(1448, 10));
    }

    public function test_year_change(): void
    {
        hijri_confirm(1449, 1, '2027-06-07');
        $this->assertSame([1, 1, 1449], hijri_from_date('2027-06-07'));
        $h = hijri_from_date('2027-06-06');
        $this->assertSame([12, 1448], [$h[1], $h[2]]);
    }

    public function test_old_offset_until_first_answer(): void
    {
        setting_set('hijri_offset', '-1');
        $this->assertSame([1, 9, 1448], hijri_from_date('2027-02-09'));
        hijri_confirm(1448, 9, '2027-02-08');
        $this->assertSame([1, 9, 1448], hijri_from_date('2027-02-08'));
        $this->assertSame([1, 10, 1448], hijri_from_date('2027-03-10'));
    }

    public function test_today_for_the_app(): void
    {
        $t = hijri_today();
        $this->assertSame(hijri_format(hijri_from_date(date('Y-m-d'))), $t['label']);
        $this->assertFalse($t['confirmed']);
        $this->assertSame($t, api_bootstrap_data(false)['prayer']['hijri_today']);
    }
}
