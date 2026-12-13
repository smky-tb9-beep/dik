<?php
class PrayerFiqhTest extends TestCase
{
    private array $urls = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (glob(CACHE_DIR . '/*.json') ?: [] as $f) unlink($f);
        $this->urls = [];
    }

    private function fake(array $times): callable
    {
        return function (string $url) use ($times) {
            $this->urls[] = $url;
            return json_encode(['data' => ['timings' => $times]]);
        };
    }

    private function times(): array
    {
        return ['Fajr' => '05:50 (PKT)', 'Sunrise' => '07:07 (PKT)', 'Dhuhr' => '12:10 (PKT)', 'Asr' => '14:55 (PKT)',
            'Maghrib' => '17:30 (PKT)', 'Isha' => '18:21 (PKT)'];
    }

    public function test_url_per_fiqh(): void
    {
        $this->assertStringContainsString('method=1&school=1', prayer_url('13-12-2026', 'hanafi'));
        $this->assertStringContainsString('method=0&school=0', prayer_url('13-12-2026', 'jafaria'));
        $this->assertStringContainsString('method=1&school=0', prayer_url('13-12-2026', 'ahle_hadith'));
        $this->assertSame(prayer_url('13-12-2026'), prayer_url('13-12-2026', 'hanafi'));
    }

    public function test_fetch_uses_fiqh_url(): void
    {
        $t = prayer_today('jafaria', $this->fake($this->times()));
        $this->assertSame('05:50', $t['Fajr']);
        $this->assertStringContainsString('method=0', $this->urls[0]);
    }

    public function test_adjustment_applied(): void
    {
        setting_set('prayer_adj.jafaria.Maghrib', '3');
        $this->assertSame('17:33', prayer_today('jafaria', $this->fake($this->times()))['Maghrib']);
        $this->assertSame('17:30', prayer_today('hanafi', $this->fake($this->times()))['Maghrib']);
    }

    public function test_adjustment_wraps_midnight(): void
    {
        $this->assertSame('00:05', prayer_shift('23:50', 15));
        $this->assertSame('23:40', prayer_shift('00:10', -30));
        $this->assertSame('12:10', prayer_shift('12:10', 0));
    }

    public function test_bad_setting_ignored(): void
    {
        setting_set('prayer_adj.hanafi.Fajr', 'abc');
        $this->assertSame('05:50', prayer_today('hanafi', $this->fake($this->times()))['Fajr']);
        setting_set('prayer_adj.hanafi.Asr', '99');
        $this->assertSame('15:25', prayer_today('hanafi', $this->fake($this->times()))['Asr']);
    }

    public function test_sunrise_never_adjusted(): void
    {
        setting_set('prayer_adj.hanafi.Sunrise', '10');
        $this->assertSame('07:07', prayer_today('hanafi', $this->fake($this->times()))['Sunrise']);
    }

    public function test_all_returns_three_fiqh(): void
    {
        $all = prayer_all($this->fake($this->times()));
        $this->assertSame(['hanafi', 'jafaria', 'ahle_hadith'], array_keys($all));
        $this->assertCount(3, array_unique($this->urls));
    }

    public function test_api_down_costs_one_call_per_request(): void
    {
        $calls = 0;
        $all = prayer_all(function () use (&$calls) { $calls++; return null; });
        $this->assertSame(['hanafi' => null, 'jafaria' => null, 'ahle_hadith' => null], $all);
        $this->assertSame(1, $calls);
    }

    public function test_fiqh_labels_have_urdu(): void
    {
        $ur = require __DIR__ . '/../lang/ur.php';
        foreach (array_keys(PRAYER_FIQH) as $f) {
            set_lang('en');
            $this->assertArrayHasKey(fiqh_label($f), $ur);
        }
    }
}
