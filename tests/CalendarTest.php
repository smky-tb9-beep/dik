<?php
class CalendarTest extends TestCase
{
    private function holiday(array $over = []): int
    {
        return holiday_save(null, $over + ['name_en' => 'Pakistan Day', 'name_ur' => 'یوم پاکستان', 'starts_on' => '2027-03-23', 'ends_on' => '2027-03-23']);
    }

    private function notice(array $over = []): int
    {
        $row = $over + ['user_id' => $this->makeUser(uniqid() . '@x.com'), 'title' => 'Book fair', 'body' => 'Books for everyone', 'type' => 'event', 'status' => 'approved',
            'place' => 'Town Hall', 'starts_at' => date('Y-m-d', strtotime('+2 days')) . ' 10:00:00', 'ends_at' => date('Y-m-d', strtotime('+4 days')) . ' 17:00:00', 'expires_at' => date('Y-m-d', strtotime('+4 days'))];
        db()->prepare('INSERT INTO notices (' . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
        return (int)db()->lastInsertId();
    }

    private function eventDays(): array
    {
        $days = calendar_days(date('Y-m-d', strtotime('-3 days')), date('Y-m-d', strtotime('+8 days')));
        return array_keys(array_filter($days, function (array $d): bool { return (bool)$d['events']; }));
    }

    public function test_long_holiday_crosses_months(): void
    {
        $this->holiday(['name_en' => 'Eid holidays', 'name_ur' => 'عید کی چھٹیاں', 'starts_on' => '2027-03-30', 'ends_on' => '2027-04-01']);
        $this->assertSame(['Eid holidays'], calendar_days('2027-04-01', '2027-04-30')['2027-04-01']['holidays']);
        $march = calendar_days('2027-03-01', '2027-03-31');
        $this->assertCount(31, $march);
        $this->assertSame([[], ['Eid holidays'], ['Eid holidays']], [$march['2027-03-29']['holidays'], $march['2027-03-30']['holidays'], $march['2027-03-31']['holidays']]);
        set_lang('ur');
        $name = calendar_days('2027-04-01', '2027-04-01')['2027-04-01']['holidays'];
        set_lang('en');
        $this->assertSame(['عید کی چھٹیاں'], $name);
    }

    public function test_bad_holidays_refused(): void
    {
        foreach ([['name_en', ['name_en' => ' ']], ['name_ur', ['name_ur' => '']], ['name_en', ['name_en' => str_repeat('a', 81)]], ['starts_on', ['starts_on' => '2027-02-30']],
            ['ends_on', ['ends_on' => '2027-03-22']], ['ends_on', ['ends_on' => '2027-04-07']]] as [$field, $over]) {
            try {
                $this->holiday($over);
                $this->fail("expected $field to be refused");
            } catch (FieldException $e) {
                $this->assertSame($field, $e->field);
            }
        }
        $this->holiday(['ends_on' => '']);           // one day
        $this->holiday(['starts_on' => '2027-05-01', 'ends_on' => '2027-05-15']); // 15 days is allowed
        $this->assertSame(['2027-03-23', '2027-05-15'], array_column(holidays_between('2027-01-01', '2027-12-31'), 'ends_on'));
    }

    public function test_change_and_delete(): void
    {
        $id = $this->holiday();
        holiday_save($id, ['name_en' => 'Pakistan Day', 'name_ur' => 'یوم پاکستان', 'starts_on' => '2027-03-24', 'ends_on' => '']);
        $this->assertSame(['2027-03-24'], array_column(holidays_between('2027-03-01', '2027-03-31'), 'starts_on'));
        holiday_delete($id);
        $this->assertSame([], holidays_between('2027-03-01', '2027-03-31'));
    }

    public function test_usual_dates(): void
    {
        $this->holiday();
        $u = holidays_usual(2027);
        $this->assertSame(['2027-02-05', '2027-03-23', '2027-05-01', '2027-05-28', '2027-08-14', '2027-11-09', '2027-12-25'], array_column($u, 'starts_on'));
        $this->assertSame([false, true, false, false, false, false, false], array_column($u, 'have'));
    }

    public function test_event_on_every_day(): void
    {
        $id = $this->notice();
        $this->assertSame([date('Y-m-d', strtotime('+2 days')), date('Y-m-d', strtotime('+3 days')), date('Y-m-d', strtotime('+4 days'))], $this->eventDays());
        $d = date('Y-m-d', strtotime('+3 days'));
        $e = calendar_days($d, $d)[$d]['events'][0];
        $this->assertSame([$id, 'Book fair', 'Town Hall'], [$e['id'], $e['title'], $e['place']]);
    }

    public function test_event_without_end_is_one_day(): void
    {
        $this->notice(['ends_at' => null, 'expires_at' => date('Y-m-d', strtotime('+2 days'))]);
        $this->assertSame([date('Y-m-d', strtotime('+2 days'))], $this->eventDays());
    }

    public function test_other_notices_stay_out(): void
    {
        foreach (['pending', 'rejected', 'removed'] as $status) $this->notice(['status' => $status]);
        foreach (['death', 'road', 'cut', 'other'] as $type) $this->notice(['type' => $type]);
        $this->notice(['starts_at' => date('Y-m-d H:i:s', time() - 7200), 'ends_at' => date('Y-m-d H:i:s', time() - 60), 'expires_at' => date('Y-m-d')]);
        $this->assertSame([], $this->eventDays());
    }

    public function test_islamic_days_and_confirmation(): void
    {
        hijri_confirm(1448, 9, '2027-02-09');
        $d = calendar_days('2027-02-08', '2027-02-09');
        $this->assertSame([null, false], [$d['2027-02-08']['islamic'], $d['2027-02-08']['confirmed']]);
        $this->assertSame(['Ramadan begins', true], [$d['2027-02-09']['islamic'], $d['2027-02-09']['confirmed']]);
        $this->assertSame([1, 9, 1448], $d['2027-02-09']['h']);
    }

    public function test_coming_up(): void
    {
        $this->holiday();
        $this->holiday(['name_en' => 'Old', 'starts_on' => '2026-03-23', 'ends_on' => '']);
        $c = calendar_coming('2026-12-28');
        $dates = array_column($c, 'date');
        $sorted = $dates;
        sort($sorted);
        $this->assertSame($sorted, $dates);
        $names = array_column($c, 'name');
        $this->assertSame($names, array_values(array_unique($names)));
        foreach (['Ramadan begins', 'Eid ul-Fitr', 'Eid ul-Adha'] as $n) $this->assertContains($n, $names);
        $this->assertNotContains('Old', $names);
        $this->assertGreaterThanOrEqual(5, count($c));
        $this->assertLessThanOrEqual(8, count($c));
        $h = calendar_coming('2027-03-20')[array_search('Pakistan Day', array_column(calendar_coming('2027-03-20'), 'name'))];
        $this->assertSame([3, null], [$h['days'], $h['confirmed']]);
    }

    public function test_coming_up_during_a_long_holiday(): void
    {
        $this->holiday(['name_en' => 'Eid holidays', 'starts_on' => '2027-03-09', 'ends_on' => '2027-03-12']);
        $this->assertSame(['Eid holidays', 0], [calendar_coming('2027-03-11')[0]['name'], calendar_coming('2027-03-11')[0]['days']]);
    }
}
