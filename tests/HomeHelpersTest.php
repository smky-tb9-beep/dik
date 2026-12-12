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
