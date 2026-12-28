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

    private function page(array $get = [], array $post = []): string
    {
        [$_GET, $_POST, $_SERVER['REQUEST_METHOD']] = [$get, $post, 'GET'];
        ob_start();
        try {
            (function () { require __DIR__ . '/../public/admin_prayer.php'; })();
        } finally {
            $html = ob_get_clean();
            unset($GLOBALS['__admin']);
            $_GET = $_POST = [];
        }
        return $html;
    }

    public function test_confirm_and_undo(): void
    {
        $q = hijri_question(date('Y-m-d'));
        $post = ['action' => 'month', 'hy' => (string)$q['hy'], 'hm' => (string)$q['hm'], 'starts_on' => $q['dates'][0]];
        $this->assertNotSame('', calendar_admin($post));
        $this->assertSame(['date' => $q['dates'][0], 'confirmed' => true], hijri_month_start($q['hy'], $q['hm']));
        calendar_admin(['action' => 'undo']);
        $this->assertSame([], hijri_rows());
        // only the month that is being asked about
        foreach ([['hm' => (string)($q['hm'] % 12 + 1)], ['starts_on' => '2027-13-01'], ['starts_on' => ''], ['hy' => '1']] as $bad) {
            try {
                calendar_admin($bad + $post);
                $this->fail('expected refusal of ' . json_encode($bad));
            } catch (FieldException $e) {
                $this->assertSame('starts_on', $e->field);
            }
        }
        $this->assertSame([], hijri_rows());
    }

    public function test_holiday_actions(): void
    {
        calendar_admin(['action' => 'holiday', 'id' => 'new', 'name_en' => 'Local holiday', 'name_ur' => 'مقامی چھٹی', 'starts_on' => '2027-04-01', 'ends_on' => '']);
        $id = (int)holidays_between('2027-04-01', '2027-04-01')[0]['id'];
        calendar_admin(['action' => 'holiday', 'id' => (string)$id, 'name_en' => 'Local holiday', 'name_ur' => 'مقامی چھٹی', 'starts_on' => '2027-04-02', 'ends_on' => '2027-04-03']);
        $this->assertSame(['2027-04-02'], array_column(holidays_between('2027-01-01', '2027-12-31'), 'starts_on'));
        calendar_admin(['action' => 'holiday_delete', 'id' => (string)$id]);
        $this->assertSame([], holidays_between('2027-01-01', '2027-12-31'));
    }

    public function test_usual_dates_are_added_once(): void
    {
        $post = ['action' => 'usual', 'year' => '2027', 'u_02-05' => '1', 'u_08-14' => '1', 'u_01-01' => '1'];
        calendar_admin($post);
        calendar_admin($post);
        $this->assertSame(['2027-02-05', '2027-08-14'], array_column(holidays_between('2027-01-01', '2027-12-31'), 'starts_on'));
        calendar_admin(['action' => 'usual', 'year' => '9999', 'u_02-05' => '1']);
        $this->assertCount(2, db()->query('SELECT id FROM public_holidays')->fetchAll());
    }

    public function test_page_shows_the_question_and_lists(): void
    {
        $_SESSION['uid'] = $this->makeUser('a@x.com', true);
        $_SESSION['pwv'] = password_version((string)db()->query('SELECT password_hash FROM users')->fetchColumn());
        $q = hijri_question(date('Y-m-d'));
        holiday_save(null, ['name_en' => '<b>Fair</b>', 'name_ur' => 'میلہ', 'starts_on' => date('Y') . '-12-30', 'ends_on' => '']);
        $html = $this->page();
        foreach ($q['dates'] as $d) $this->assertStringContainsString('value="' . $d . '"', $html);
        $this->assertStringNotContainsString('hijri_offset', $html);
        $this->assertStringNotContainsString('<b>Fair</b>', $html);
        $this->assertStringContainsString('&lt;b&gt;Fair&lt;/b&gt;', $html);
        $this->assertStringContainsString('name="u_08-14"', $this->page(['usual' => '2027']));
        $this->assertStringContainsString('name="name_ur"', $this->page(['holiday' => 'new']));
        $this->assertStringContainsString('Not found', $this->page(['holiday' => '999']));
    }
}
