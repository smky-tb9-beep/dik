<?php
class AdminPrayerTest extends TestCase
{
    public function test_save_valid(): void
    {
        setting_set('hijri_offset', '-1');
        prayer_settings_save(['hijri_offset' => '2', 'adj_jafaria_Maghrib' => '3']);
        $this->assertSame('-1', setting_get('hijri_offset')); // months are confirmed one by one now (src/hijri.php)
        $this->assertSame('3', setting_get('prayer_adj.jafaria.Maghrib'));
        $this->assertSame('0', setting_get('prayer_adj.hanafi.Fajr')); // missing field counts as 0
    }

    public function test_out_of_range_writes_nothing(): void
    {
        try {
            prayer_settings_save(['adj_hanafi_Fajr' => '2', 'adj_hanafi_Asr' => '31']);
            $this->fail('expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
        }
        $this->assertSame('unset', setting_get('prayer_adj.hanafi.Fajr', 'unset'));
    }

    public function test_non_integer_rejected(): void
    {
        foreach (['2.5', 'abc'] as $bad) {
            $post = ['adj_ahle_hadith_Isha' => $bad];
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
        prayer_settings_save(['adj_hanafi_Isha' => ' ']);
        $this->assertSame('0', setting_get('prayer_adj.hanafi.Isha'));
    }

    public function test_reset(): void
    {
        setting_set('hijri_offset', '2');
        prayer_settings_save(['adj_jafaria_Fajr' => '-5']);
        prayer_settings_reset();
        $this->assertSame('2', setting_get('hijri_offset'));
        $this->assertSame('0', setting_get('prayer_adj.jafaria.Fajr'));
    }
}
