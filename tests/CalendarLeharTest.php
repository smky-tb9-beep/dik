<?php
/** Lehar answers calendar questions from our own dates, holidays and events, and leaves business searches alone. */
class CalendarLeharTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (glob(CACHE_DIR . '/*.json') ?: [] as $f) unlink($f);
        foreach ([0, 1] as $i) foreach (['hanafi' => 32, 'jafaria' => 42] as $f => $min) {
            $first = strtotime(date('Y-m-01') . " +$i month");
            prayer_month(date('Y-m', $first), $f, function () use ($first, $min) {
                return json_encode(['data' => array_fill(0, (int)date('t', $first), ['timings' => ['Fajr' => "05:$min (PKT)", 'Maghrib' => '18:07 (PKT)']])]);
            });
        }
    }

    protected function tearDown(): void
    {
        foreach (glob(CACHE_DIR . '/*.json') ?: [] as $f) unlink($f);
        set_lang('en');
    }

    private function ask(string $q): string
    {
        return html_entity_decode(strip_tags(str_replace('<', ' <', assistant_answer($q, null)['html'])), ENT_QUOTES, 'UTF-8');
    }

    private function day(string $when): string
    {
        return date('Y-m-d', strtotime($when));
    }

    public function test_sehri_and_iftar(): void
    {
        foreach (['aaj iftar kab hai', 'sehri ka waqt', 'iftar time', 'sehri aur iftar ka waqt', 'when does sehri end today', 'kal sehri kab khatam hogi', 'آج افطار کب ہے', 'سحری کا وقت'] as $q) {
            $a = $this->ask($q);
            $this->assertStringContainsString('5:32am', $a, $q);
            $this->assertStringContainsString('6:07pm', $a, $q);
            $this->assertStringContainsString('5:42am', $a, $q);
            $this->assertStringContainsString('Please follow your local mosque or imambargah if it differs.', $a, $q);
        }
        $a = $this->ask('jafaria iftar time');
        $this->assertStringContainsString('5:42am', $a);
        $this->assertStringNotContainsString('5:32am', $a);
    }

    public function test_no_times_no_guess(): void
    {
        foreach (glob(CACHE_DIR . '/*.json') ?: [] as $f) file_put_contents($f, '{"data":[]}');
        $a = $this->ask('aaj iftar kab hai');
        $this->assertStringContainsString('Prayer times are not available right now.', $a);
        $this->assertStringNotContainsString('pm', $a);
    }

    public function test_holidays(): void
    {
        holiday_save(null, ['name_en' => 'Local Day', 'name_ur' => 'مقامی دن', 'starts_on' => $this->day('+1 day'), 'ends_on' => '']);
        foreach (['kal chutti hai?', 'is tomorrow a holiday', 'next holiday', 'agli chutti kab hai', 'is hafte koi chutti hai', 'public holidays'] as $q) $this->assertStringContainsString('Local Day', $this->ask($q), $q);
        set_lang('ur');
        $this->assertStringContainsString('مقامی دن', $this->ask('کل چھٹی ہے؟'));
        set_lang('en');
        $a = $this->ask('parson chutti hai');
        $this->assertStringContainsString('I have no holiday listed for that day.', $a);
        $this->assertStringNotContainsString('Local Day', $a);
        $this->assertDoesNotMatchRegularExpression('/working day/i', $a);
    }

    public function test_sunday_is_named(): void
    {
        $this->assertStringContainsString('is a Sunday', $this->ask('sunday ko chutti hai'));
        $this->assertStringContainsString('is a Sunday', $this->ask('اتوار کو چھٹی ہے'));
    }

    public function test_dates_by_name(): void
    {
        $next = $this->day(date('Y') . '-08-14') >= date('Y-m-d') ? date('Y') : date('Y') + 1;
        foreach (['14 august', '14 اگست', 'independence day kab hai', 'august 14 ko kya hai', 'یوم آزادی'] as $q) {
            $a = $this->ask($q);
            $this->assertStringContainsString("14 Aug $next", $a, $q);
            $this->assertStringContainsString('Independence Day', $a, $q);
        }
        $this->assertStringContainsString('I have no holiday listed for that day.', $this->ask('kya 14 august ko chutti hai'));
    }

    public function test_islamic_days_say_expected_or_confirmed(): void
    {
        $this->assertStringContainsString('Ramadan is expected in', $this->ask('ramzan kab hai'));
        $this->assertStringContainsString('Eid ul-Fitr is expected in', $this->ask('eid kab hai'));
        $w = ramadan_window(date('Y-m-d'));
        hijri_confirm($w['hy'], 9, $w['starts']);
        $a = $this->ask('ramzan kab hai');
        $this->assertStringNotContainsString('expected', $a);
        $this->assertStringContainsString(fmt_date($w['starts']), $a);
        $this->assertStringContainsString('expected', $this->ask('eid ki chutti kab hai'));
    }

    public function test_events(): void
    {
        $this->assertStringContainsString('No events listed for those days.', $this->ask('is hafte koi event hai?'));
        $u = $this->makeUser();
        db()->prepare("INSERT INTO notices (user_id, title, body, type, status, place, starts_at, expires_at) VALUES (?, 'Book fair', 'b', 'event', 'approved', 'Town Hall', ?, ?)")
            ->execute([$u, $this->day('+2 days') . ' 10:00:00', $this->day('+2 days')]);
        foreach (['is hafte koi event hai?', 'events this week', 'parson koi program hai', 'اس ہفتے کوئی تقریب ہے'] as $q) $this->assertStringContainsString('Book fair', $this->ask($q), $q);
        $this->assertStringNotContainsString('Book fair', $this->ask('kal koi event hai'));
        $this->assertCount(1, api_ask_structured('events this week', null)['notices']);
    }

    public function test_two_part_questions_get_both_answers(): void
    {
        holiday_save(null, ['name_en' => 'Local Day', 'name_ur' => 'مقامی دن', 'starts_on' => $this->day('+1 day'), 'ends_on' => '']);
        foreach (['kal chutti hai aur aaj iftar kab hai', 'iftar time today and next holiday'] as $q) {
            $a = $this->ask($q);
            foreach (['Local Day', 'Today:', '6:07pm'] as $s) $this->assertStringContainsString($s, $a, $q);
        }
        $a = $this->ask('aaj iftar kab hai aur kal koi event hai');
        foreach (['Today:', 'No events listed'] as $s) $this->assertStringContainsString($s, $a);
        foreach (['aaj ki iftar aur kal ki sehri', 'aaj aur kal iftar ka waqt'] as $q) {
            $a = $this->ask($q);
            foreach (['Today:', 'Tomorrow:'] as $s) $this->assertStringContainsString($s, $a, $q);
        }
        $this->assertStringContainsString('is a Sunday', $this->ask('is hafte sunday ko chutti hai'));
        $this->assertNotNull(town_questions('کل چھٹی ہے یا نہیں'));
        $this->assertSame([], town_questions('aaj iftar kab hai aur pharmacy'));
    }

    public function test_fast_times_of_the_occasion_asked_about(): void
    {
        $w = ramadan_window(date('Y-m-d'));
        foreach (['9' => ['ramzan mein sehri ka waqt', 'رمضان کی سحری', 'pehli sehri kab hai'], '10' => ['eid ke din iftar']] as $hm => $qs) {
            $date = hijri_month_start($w['hy'], $hm)['date'];
            $first = strtotime(substr($date, 0, 7) . '-01');
            foreach (['hanafi', 'jafaria'] as $f) prayer_month(date('Y-m', $first), $f, function () use ($first) {
                return json_encode(['data' => array_fill(0, (int)date('t', $first), ['timings' => ['Fajr' => '04:44 (PKT)', 'Maghrib' => '18:33 (PKT)']])]);
            });
            foreach ($qs as $q) foreach ([fmt_date($date), 'expected', '4:44am'] as $s) $this->assertStringContainsString($s, $this->ask($q), $q);
        }
        $n = date('Y-m-d', strtotime('-5 days'));
        db()->prepare('INSERT INTO hijri_months VALUES (?, 9, ?)')->execute([$w['hy'], $n]);
        hijri_rows(true);
        $this->assertStringContainsString('5:32am', $this->ask('ramzan mein sehri ka waqt')); // it is Ramadan: these days, not next year
    }

    public function test_eid_holiday_is_the_nearest_eid_and_a_running_one(): void
    {
        $hy = ramadan_window(date('Y-m-d'))['hy'];
        $add = db()->prepare('INSERT INTO hijri_months VALUES (?, ?, ?)');
        $add->execute([$hy, 10, $this->day('-1 day')]);
        hijri_rows(true);
        holiday_save(null, ['name_en' => 'Eid holidays', 'name_ur' => 'عید', 'starts_on' => $this->day('-1 day'), 'ends_on' => $this->day('+1 day')]);
        $this->assertStringContainsString('Eid holidays', $this->ask('eid ki chutti kab tak hai'));
        db()->exec('DELETE FROM public_holidays');
        $adha = hijri_next('12-10', date('Y-m-d'))['date'];
        holiday_save(null, ['name_en' => 'Big Eid', 'name_ur' => 'بڑی عید', 'starts_on' => $adha, 'ends_on' => '']);
        $a = $this->ask('eid ki chutti kab hai');
        $this->assertStringContainsString('Big Eid', $a);
        $this->assertStringNotContainsString('no holiday listed', $a);
        $this->assertLessThan(strpos($a, 'Eid ul-Fitr'), strpos($a, 'Eid ul-Adha'));
    }

    public function test_business_searches_stay(): void
    {
        $this->makeBusiness(['name' => 'Sample Kabab House', 'category' => 'restaurant']);
        $this->makeBusiness(['name' => 'Sample Pharmacy', 'category' => 'pharmacy']);
        $this->makeBusiness(['name' => 'Chand Medical Store', 'category' => 'pharmacy']);
        $this->makeBusiness(['name' => 'Sample Event Hall', 'category' => 'hall']);
        foreach (['iftar ke liye restaurant' => 'Sample Kabab House', 'eid pe pharmacy' => 'Sample Pharmacy', 'chand medical store' => 'Chand Medical Store', 'event hall' => 'Sample Event Hall'] as $q => $name) $this->assertStringContainsString($name, $this->ask($q), $q);
        foreach (['kal mausam kaisa hoga', 'next prayer', 'tomatar ka rate', 'latest jobs'] as $q) $this->assertSame([], town_questions($q), $q);
    }

    public function test_follow_up_questions_do_not_take_it(): void
    {
        $history = [['role' => 'user', 'content' => 'pharmacy in Saddar'], ['role' => 'assistant', 'content' => 'Sample Pharmacy, 0300-1234567']];
        $this->assertNull(followup_answer('kal chutti hai?', null, null, null, $history));
        $this->assertNull(shop_answer('kal chutti hai?', null, null, $history));
        $this->assertStringContainsString('no holiday', api_ask_structured('parson chutti hai', null, null, null, $history)['text']);
    }

    public function test_app_month_and_ramadan(): void
    {
        holiday_save(null, ['name_en' => 'Kashmir Day', 'name_ur' => 'یوم کشمیر', 'starts_on' => '2027-02-05', 'ends_on' => '']);
        $m = api_calendar_month('2027-02');
        $this->assertSame(['2027-02', 'February 2027', 28], [$m['month'], $m['title'], count($m['days'])]);
        $this->assertSame(['date' => '2027-02-05', 'hijri_day' => 27, 'hijri' => '27 Shaban 1448', 'tag' => 'expected', 'islamic' => null, 'holidays' => ['Kashmir Day'], 'events' => []], $m['days'][4]);
        $this->assertSame(date('Y-m-d'), $m['today']);
        $this->assertNotEmpty($m['coming']);
        $this->assertSame(date('Y-m'), api_calendar_month('2027-13')['month']);
        set_lang('ur');
        $this->assertSame(['یوم کشمیر'], api_calendar_month('2027-02')['days'][4]['holidays']);
        set_lang('en');
        $r = api_ramadan();
        $w = ramadan_window(date('Y-m-d'));
        $this->assertSame([$w['open'], $w['starts'], $w['confirmed']], [$r['open'], $r['starts'], $r['confirmed']]);
        $this->assertSame(['hanafi', 'jafaria', 'ahle_hadith'], array_keys($r['tables']));
        $this->assertSame($w['open'], api_bootstrap_data(false)['prayer']['ramadan_open']);
    }
}
