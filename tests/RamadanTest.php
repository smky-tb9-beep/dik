<?php
class RamadanTest extends TestCase
{
    private array $urls = [];
    /** Months (Y/n) whose download fails. */
    private array $down = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (glob(CACHE_DIR . '/*.json') ?: [] as $f) unlink($f);
        $this->urls = $this->down = [];
    }

    /** Fajr is 05:DD and Maghrib 18:DD on day DD, an hour later for Jafaria. */
    private function fake(): callable
    {
        return function (string $url): ?string {
            $this->urls[] = $url;
            preg_match('~/calendar/(\d+)/(\d+)\?.*method=(\d)~', $url, $m);
            if (in_array("$m[1]/$m[2]", $this->down, true)) return null;
            $data = [];
            for ($d = 1; $d <= (int)date('t', strtotime("$m[1]-$m[2]-01")); $d++) {
                $h = $m[3] === '0' ? 1 : 0;
                $data[] = ['timings' => ['Fajr' => sprintf('%02d:%02d (PKT)', 5 + $h, $d), 'Maghrib' => sprintf('%02d:%02d (PKT)', 18 + $h, $d)],
                    'date' => ['gregorian' => ['date' => sprintf('%02d-%02d-%d', $d, $m[2], $m[1])]]];
            }
            return json_encode(['data' => $data]);
        };
    }

    public function test_table_runs_over_two_months(): void
    {
        hijri_confirm(1448, 9, '2027-02-08');
        $t = ramadan_table(1448, 'hanafi', $this->fake());
        $this->assertCount(30, $t);
        $this->assertSame(['day' => 1, 'date' => '2027-02-08', 'sehri' => '05:08', 'iftar' => '18:08'], $t[0]);
        $this->assertSame(['day' => 22, 'date' => '2027-03-01', 'sehri' => '05:01', 'iftar' => '18:01'], $t[21]);
        $this->assertSame('2027-03-09', $t[29]['date']);
        $this->assertCount(2, $this->urls);
    }

    public function test_29_rows_once_eid_is_confirmed(): void
    {
        hijri_confirm(1448, 9, '2027-02-09');
        $this->assertCount(30, ramadan_table(1448, 'hanafi', $this->fake()));
        hijri_confirm(1448, 10, '2027-03-10');
        $this->assertCount(29, ramadan_table(1448, 'hanafi', $this->fake()));
    }

    public function test_minutes_and_fiqh(): void
    {
        setting_set('prayer_adj.jafaria.Maghrib', '5');
        setting_set('prayer_adj.ahle_hadith.Fajr', '-2');
        $this->assertSame(['06:08', '19:13'], array_slice(array_values(ramadan_table(1448, 'jafaria', $this->fake())[0]), 2));
        $this->urls = [];
        $this->assertSame('05:08', ramadan_table(1448, 'hanafi', $this->fake())[0]['sehri']);
        $this->assertSame('05:06', ramadan_table(1448, 'ahle_hadith', $this->fake())[0]['sehri']);
        $this->assertCount(2, $this->urls); // the same two months serve both
    }

    public function test_no_half_table(): void
    {
        $this->down = ['2027/3'];
        $this->assertNull(ramadan_table(1448, 'hanafi', $this->fake()));
        $this->down = ['2027/2', '2027/3'];
        $this->urls = [];
        unlink(CACHE_DIR . '/times_down.json');
        $this->assertNull(ramadan_table(1448, 'jafaria', $this->fake()));
        $this->assertCount(1, $this->urls); // one wait, not two
    }

    public function test_strange_answer_is_no_answer(): void
    {
        foreach (['{"data":"error"}', '{"data":[{"timings":{}}]}', '{"code":200}'] as $body) {
            foreach (glob(CACHE_DIR . '/*.json') ?: [] as $f) unlink($f);
            $this->assertNull(prayer_month('2027-02', 'hanafi', function () use ($body) { return $body; }));
        }
    }

    public function test_a_broken_answer_is_not_kept(): void
    {
        $this->assertNull(prayer_month('2027-02', 'hanafi', function () { return '{"data":[]}'; }));
        unlink(CACHE_DIR . '/times_down.json');
        $this->assertCount(28, prayer_month('2027-02', 'hanafi', $this->fake()));
    }

    public function test_a_dead_source_is_asked_once_in_five_minutes(): void
    {
        $this->down = ['2027/2', '2027/3'];
        foreach (['hanafi', 'jafaria', 'ahle_hadith'] as $f) $this->assertNull(ramadan_table(1448, $f, $this->fake()));
        $this->assertCount(1, $this->urls);
        $this->down = [];
        touch(CACHE_DIR . '/times_down.json', time() - 301);
        $this->assertNotNull(ramadan_table(1448, 'hanafi', $this->fake()));
    }

    public function test_unconfirmed_ramadan_may_last_a_day_longer(): void
    {
        $t = ramadan_table(1448, 'hanafi', $this->fake());
        $this->assertSame([31, '2027-03-10', null, '05:10'], [count($t), $t[30]['date'], $t[30]['day'], $t[30]['sehri']]);
        $w = ramadan_window('2027-03-10');
        $this->assertSame([1448, true, '2027-03-10', false], [$w['hy'], $w['open'], $w['ends'], $w['eid']]);
        $this->assertFalse(ramadan_window('2027-03-11')['open']);
        hijri_confirm(1448, 9, '2027-02-08');
        $this->assertTrue(ramadan_window('2027-03-10')['eid']);
    }

    public function test_window(): void
    {
        hijri_confirm(1448, 9, '2027-02-09');
        $this->assertFalse(ramadan_window('2027-01-09')['open']);
        foreach (['2027-01-10', '2027-02-09', '2027-03-11'] as $d) $this->assertSame([1448, true, true], [ramadan_window($d)['hy'], ramadan_window($d)['open'], ramadan_window($d)['confirmed']], $d);
        $after = ramadan_window('2027-03-12');
        $this->assertSame([1449, false, false], [$after['hy'], $after['open'], $after['confirmed']]);
    }

    public function test_next_fast_time(): void
    {
        $t = ['sehri' => '05:30', 'iftar' => '18:07'];
        $this->assertSame(['what' => 'sehri', 'minutes' => 30], fast_next($t, $t, '05:00'));
        $this->assertSame(['what' => 'iftar', 'minutes' => 757], fast_next($t, $t, '05:30'));
        $this->assertSame(['what' => 'sehri', 'minutes' => 682], fast_next($t, ['sehri' => '05:29'] + $t, '18:07'));
        $this->assertNull(fast_next($t, null, '20:00'));
    }

    public function test_equals_the_daily_times(): void
    {
        setting_set('prayer_adj.hanafi.Maghrib', '3');
        $today = date('d');
        $daily = prayer_today('hanafi', function () use ($today) {
            return json_encode(['data' => ['timings' => ['Fajr' => "05:$today", 'Sunrise' => '07:00', 'Dhuhr' => '12:00', 'Asr' => '15:00', 'Maghrib' => "18:$today", 'Isha' => '19:30']]]);
        });
        $this->assertSame(['sehri' => $daily['Fajr'], 'iftar' => $daily['Maghrib']], fast_times(date('Y-m-d'), 'hanafi', $this->fake()));
    }
}
