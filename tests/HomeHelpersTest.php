<?php
class HomeHelpersTest extends TestCase
{
    private array $times = ['Fajr' => '05:40', 'Sunrise' => '07:07', 'Dhuhr' => '12:10', 'Asr' => '15:36', 'Maghrib' => '17:13', 'Isha' => '18:40'];

    public function test_next_prayer(): void
    {
        $this->assertSame('Fajr', next_prayer($this->times, '04:00'));
        $this->assertSame('Dhuhr', next_prayer($this->times, '07:30')); // sunrise is not a prayer
        $this->assertSame('Asr', next_prayer($this->times, '15:35'));
        $this->assertSame('Fajr', next_prayer($this->times, '21:00')); // after Isha -> tomorrow's Fajr
    }

    public function test_soonest_across_fiqh(): void
    {
        $ahl = array_merge($this->times, ['Asr' => '14:55']);
        $s = prayer_soonest(['hanafi' => $this->times, 'jafaria' => null, 'ahle_hadith' => $ahl], '14:00');
        $this->assertSame(['fiqh' => 'ahle_hadith', 'prayer' => 'Asr', 'minutes' => 55], $s);
    }

    public function test_soonest_after_isha_is_fajr_tomorrow(): void
    {
        $jaf = array_merge($this->times, ['Fajr' => '05:50']);
        $s = prayer_soonest(['hanafi' => $this->times, 'jafaria' => $jaf, 'ahle_hadith' => null], '23:00');
        $this->assertSame(['fiqh' => 'hanafi', 'prayer' => 'Fajr', 'minutes' => 400], $s);
    }

    public function test_soonest_skips_missing_fiqh(): void
    {
        $this->assertSame('hanafi', prayer_soonest(['hanafi' => $this->times, 'jafaria' => null], '12:00')['fiqh']);
        $this->assertNull(prayer_soonest(['hanafi' => null, 'jafaria' => null, 'ahle_hadith' => null], '12:00'));
    }

    public function test_asset_url_carries_file_time(): void
    {
        $this->assertSame('style.css?v=' . filemtime(__DIR__ . '/../public/style.css'), asset('style.css'));
        $this->assertSame('missing.js', asset('missing.js'));
    }

    public function test_countdown_text(): void
    {
        $this->assertSame('Next: Asr in 1 h 12 min (Hanafi)', prayer_countdown_text(['fiqh' => 'hanafi', 'prayer' => 'Asr', 'minutes' => 72]));
        $this->assertSame('Next: Isha in 5 min (Jafaria)', prayer_countdown_text(['fiqh' => 'jafaria', 'prayer' => 'Isha', 'minutes' => 5]));
        $d = prayer_countdown_data(['hanafi' => $this->times, 'jafaria' => null]);
        $this->assertSame($this->times, $d['times']['hanafi']);
        $this->assertArrayNotHasKey('jafaria', $d['times']);
    }

    public function test_category_counts_only_approved(): void
    {
        $this->makeBusiness(['category' => 'pharmacy']);
        $this->makeBusiness(['category' => 'pharmacy']);
        $this->makeBusiness(['category' => 'bank', 'status' => 'pending']);
        $c = listing_category_counts();
        $this->assertSame(2, $c['pharmacy']);
        $this->assertArrayNotHasKey('bank', $c);
    }

    public function test_recent_listings_newest_first_approved_only(): void
    {
        $a = $this->makeBusiness(['name' => 'Old']);
        $this->makeBusiness(['name' => 'Hidden', 'status' => 'pending']);
        $this->makeBusiness(['name' => 'New']);
        db()->exec("UPDATE businesses SET created_at = created_at - INTERVAL 1 DAY WHERE id = $a");
        $this->assertSame(['New', 'Old'], array_column(listings_recent(5), 'name'));
    }

    public function test_icon_inlines_svg_and_rejects_unknown(): void
    {
        $svg = icon('search');
        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringContainsString('aria-hidden="true"', $svg);
        $this->assertStringNotContainsString('<!--', $svg);
        $this->assertSame('', icon('../config'));
        $this->assertStringStartsWith('<svg', category_icon('pharmacy'));
        $this->assertStringStartsWith('<svg', category_icon('unknown-cat'));
    }
}
