<?php
/** The public pages, run in this process against the test database. */
class CalendarPagesTest extends TestCase
{
    protected function tearDown(): void
    {
        foreach (glob(CACHE_DIR . '/*.json') ?: [] as $f) unlink($f);
        $_GET = $_COOKIE = [];
        set_lang('en');
    }

    private function page(string $file, array $get = [], array $cookie = []): string
    {
        [$_GET, $_COOKIE] = [$get, $cookie];
        $_SERVER['REQUEST_URI'] = "/$file";
        ob_start();
        try {
            (function () use ($file) { require __DIR__ . "/../public/$file"; })();
        } finally {
            $html = ob_get_clean();
        }
        return $html;
    }

    private function selected(string $html): string
    {
        return preg_match('~<a[^>]*aria-current="true"[^>]*href="[^"]*d=(\d+)|<a[^>]*href="[^"]*d=(\d+)[^"]*"[^>]*aria-current="true"~', $html, $m) ? end($m) : '';
    }

    /** Cached months for the real dates around today, so no page test goes to the internet. */
    private function times(string $from, int $months, string $iftar = '18:07'): void
    {
        if (!is_dir(CACHE_DIR)) mkdir(CACHE_DIR, 0775, true);
        for ($i = 0; $i < $months; $i++) {
            $first = strtotime("$from +$i month");
            foreach ([0, 1] as $method) prayer_month(date('Y-m', $first), $method ? 'hanafi' : 'jafaria', function () use ($first, $iftar) {
                return json_encode(['data' => array_fill(0, (int)date('t', $first), ['timings' => ['Fajr' => '05:32 (PKT)', 'Maghrib' => "$iftar (PKT)"]])]);
            });
        }
    }

    /** Moves the Islamic calendar so that Ramadan started $days ago. */
    private function ramadanBegan(int $days): void
    {
        $w = ramadan_window(date('Y-m-d'));
        db()->prepare('INSERT INTO hijri_months VALUES (?, 9, ?)')->execute([$w['hy'], date('Y-m-d', strtotime("-$days days"))]);
        hijri_rows(true);
    }

    public function test_chosen_day(): void
    {
        holiday_save(null, ['name_en' => 'Kashmir Day', 'name_ur' => 'یوم کشمیر', 'starts_on' => '2027-02-05', 'ends_on' => '']);
        $html = $this->page('calendar.php', ['m' => '2027-02', 'd' => '20']);
        $this->assertSame('20', $this->selected($html));
        $this->assertStringContainsString('Saturday', $html);
        $this->assertStringContainsString('13 Ramadan 1448', $html);
        $this->assertSame('5', $this->selected($this->page('calendar.php', ['m' => '2027-02']))); // the first day with something on it
        $this->assertSame('1', $this->selected($this->page('calendar.php', ['m' => '2027-04'])));
    }

    public function test_bad_address_opens_today(): void
    {
        foreach ([[], ['m' => '2027-13', 'd' => '4'], ['m' => 'x'], ['m' => '2027-02', 'd' => '30'], ['m' => '2027-02', 'd' => 'a']] as $get) {
            $html = $this->page('calendar.php', $get);
            $this->assertSame(date('j'), $this->selected($html), json_encode($get));
            $this->assertStringContainsString('m=' . date('Y-m') . '&amp;d=' . date('j') . '"', $html);
        }
    }

    public function test_events_are_escaped_and_linked(): void
    {
        $u = $this->makeUser();
        $day = date('Y-m-d');
        db()->prepare("INSERT INTO notices (user_id, title, body, type, status, place, starts_at, expires_at) VALUES (?, '<script>x</script>', 'b', 'event', 'approved', 'A & B', ?, ?)")->execute([$u, "$day 00:00:00", $day]);
        $html = $this->page('calendar.php');
        $this->assertStringNotContainsString('<script>x', $html);
        $this->assertStringContainsString('notice.php?id=', $html);
        $this->assertStringContainsString('A &amp; B', $html);
    }

    public function test_every_day_is_a_link_that_says_what_is_on_it(): void
    {
        $html = $this->page('calendar.php', ['m' => '2027-02']);
        $this->assertSame(28, preg_match_all('~<td[^>]*><a [^>]*aria-label="[^"]+"~', $html));
        $this->assertMatchesRegularExpression('~aria-label="[^"]*8 Feb 2027[^"]*1 Ramadan 1448[^"]*Ramadan begins[^"]*"~', $html);
    }

    public function test_only_days_to_come_are_called_expected(): void
    {
        $this->assertStringNotContainsString('Expected', explode('Coming up', $this->page('calendar.php', ['m' => '2020-02', 'd' => '2']))[0]);
        $this->assertStringContainsString('Expected', explode('Coming up', $this->page('calendar.php', ['m' => date('Y-m', strtotime('first day of +2 months')), 'd' => '2']))[0]);
    }

    public function test_link_on_the_home_page_only_near_ramadan(): void
    {
        $this->ramadanBegan(-60);
        $this->assertStringNotContainsString('ramadan.php', $this->page('index.php'));
        $this->assertStringNotContainsString('ramadan.php', $this->page('calendar.php'));
        $this->assertStringContainsString('Ramadan is expected', $this->page('ramadan.php'));
        db()->exec('DELETE FROM hijri_months');
        $this->ramadanBegan(3);
        $this->times(date('Y-m-01'), 2);
        $this->times(date('Y-m-01', strtotime('-3 days')), 1);
        $this->assertStringContainsString('ramadan.php', $this->page('index.php'));
        $this->assertStringContainsString('ramadan.php', $this->page('calendar.php'));
    }

    public function test_table_and_choice_of_fiqh(): void
    {
        $this->ramadanBegan(3);
        $this->times(date('Y-m-01', strtotime('-3 days')), 3);
        setting_set('prayer_adj.jafaria.Fajr', '9');
        $html = $this->page('ramadan.php');
        $this->assertSame(31, substr_count($html, '<tr'));
        $this->assertStringContainsString('5:32', $html);
        $this->assertStringContainsString('Please follow your local mosque or imambargah if it differs.', $html);
        $this->assertStringContainsString('5:41', $this->page('ramadan.php', ['f' => 'jafaria']));
        $this->assertStringContainsString('5:41', $this->page('ramadan.php', [], ['fiqh' => 'jafaria']));
        $this->assertStringContainsString('5:32', $this->page('ramadan.php', ['f' => 'nonsense'], ['fiqh' => 'x']));
    }

    /** The part of the page about one fast, or '' when it is hidden. */
    private function fastDay(string $html, string $ymd): string
    {
        return preg_match('~<div class="fast-day" data-date="' . $ymd . '">(.*?)</div></div>~s', $html, $m) ? $m[1] : '';
    }

    public function test_after_iftar_the_card_shows_tomorrow(): void
    {
        [$today, $tomorrow] = [date('Y-m-d'), date('Y-m-d', strtotime('+1 day'))];
        $this->ramadanBegan(3);
        $this->times(date('Y-m-01', strtotime('-3 days')), 3, '23:59');
        $html = $this->page('ramadan.php');
        $this->assertStringContainsString('Today, 4 Ramadan', $this->fastDay($html, $today));
        $this->assertSame('', $this->fastDay($html, $tomorrow));
        foreach (glob(CACHE_DIR . '/*.json') as $f) unlink($f);
        $this->times(date('Y-m-01', strtotime('-3 days')), 3, '00:00');
        $html = $this->page('ramadan.php');
        $this->assertStringContainsString('Tomorrow, 5 Ramadan', $this->fastDay($html, $tomorrow));
        $this->assertSame('', $this->fastDay($html, $today));
        $this->assertStringContainsString('data-day="' . $today . '"', $html); // ramadan.js hides an old saved page by it
    }

    public function test_no_eid_mubarak_before_the_moon_is_confirmed(): void
    {
        $hy = ramadan_window(date('Y-m-d'))['hy'];
        $rajab = db()->prepare('INSERT INTO hijri_months VALUES (?, 7, ?)');
        $rajab->execute([$hy, date('Y-m-d', strtotime('-89 days'))]); // Ramadan was expected 30 days ago
        hijri_rows(true);
        $this->times(date('Y-m-01', strtotime('-31 days')), 3, '23:59');
        $html = $this->page('ramadan.php');
        $this->assertStringNotContainsString('Eid Mubarak', $html);
        $this->assertStringContainsString('Expected', $this->fastDay($html, date('Y-m-d')));
        $this->assertStringContainsString('5:32am', $this->fastDay($html, date('Y-m-d')));
        $this->assertStringContainsString('The last day depends on the moon.', $html);
        db()->exec('DELETE FROM hijri_months');
        $this->ramadanBegan(30);
        $this->assertStringContainsString('Eid Mubarak', $this->page('ramadan.php'));
    }

    public function test_no_times_no_guess(): void
    {
        $this->ramadanBegan(3);
        foreach (glob(CACHE_DIR . '/*.json') ?: [] as $f) unlink($f);
        // an old, empty answer: cached_json() keeps it, prayer_month() refuses it
        foreach ([0, 1] as $m) for ($i = -1; $i < 3; $i++) {
            $first = strtotime(date('Y-m-01') . " $i month");
            cached_json('https://api.aladhan.com/v1/calendar/' . date('Y/n', $first) . '?latitude=' . DIK_LAT . '&longitude=' . DIK_LNG . "&method=$m", 9, function () { return '{"data":[]}'; });
        }
        $html = $this->page('ramadan.php');
        $this->assertStringContainsString('The times are not available right now', $html);
        $this->assertStringNotContainsString('<table', $html);
    }
}
