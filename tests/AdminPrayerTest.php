<?php
class AdminPrayerTest extends TestCase
{
    public function test_save_valid(): void
    {
        prayer_settings_save(['hijri_offset' => '-1', 'adj_jafaria_Maghrib' => '3']);
        $this->assertSame('-1', setting_get('hijri_offset'));
        $this->assertSame('3', setting_get('prayer_adj.jafaria.Maghrib'));
        $this->assertSame('0', setting_get('prayer_adj.hanafi.Fajr')); // missing field counts as 0
    }

    public function test_out_of_range_writes_nothing(): void
    {
        try {
            prayer_settings_save(['hijri_offset' => '1', 'adj_hanafi_Fajr' => '2', 'adj_hanafi_Asr' => '31']);
            $this->fail('expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
        }
        $this->assertSame('unset', setting_get('prayer_adj.hanafi.Fajr', 'unset'));
        $this->assertSame('unset', setting_get('hijri_offset', 'unset'));
    }

    public function test_non_integer_rejected(): void
    {
        foreach (['2.5', 'abc', '3'] as $i => $bad) {
            $post = $i === 2 ? ['hijri_offset' => $bad] : ['adj_ahle_hadith_Isha' => $bad];
            try {
                prayer_settings_save($post);
                $this->fail("expected rejection of $bad");
            } catch (InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function test_blank_counts_as_zero(): void
    {
        prayer_settings_save(['hijri_offset' => '', 'adj_hanafi_Isha' => ' ']);
        $this->assertSame('0', setting_get('prayer_adj.hanafi.Isha'));
    }

    public function test_reset(): void
    {
        prayer_settings_save(['hijri_offset' => '2', 'adj_jafaria_Fajr' => '-5']);
        prayer_settings_reset();
        $this->assertSame('0', setting_get('hijri_offset'));
        $this->assertSame('0', setting_get('prayer_adj.jafaria.Fajr'));
    }
}
