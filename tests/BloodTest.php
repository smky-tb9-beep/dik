<?php
/** Who is on the donor list, numbers opened one at a time, reports, and requests for blood. */
class BloodTest extends TestCase
{
    private int $n = 0;

    private function donor(string $group = 'O+', array $over = [], string $status = 'approved'): int
    {
        $u = $this->makeUser('d' . ++$this->n . '@x.com');
        donor_save($u, $over + ['healthy' => '1', 'agree' => '1', 'blood_group' => $group, 'area' => 'Saddar', 'phone' => '0300-555' . sprintf('%04d', $this->n), 'available' => '1']);
        db()->exec("UPDATE donors SET status = '$status' WHERE user_id = $u");
        return $u;
    }

    private function id(int $user): int
    {
        return (int)donor_get($user)['id'];
    }

    private function user(int $id): array
    {
        return db()->query("SELECT id, is_admin FROM users WHERE id = $id")->fetch();
    }

    private function ask(array $over = []): array
    {
        return $over + ['blood_group' => 'B-', 'bags' => '2', 'hospital' => 'DHQ Hospital', 'area' => 'Saddar', 'needed_at' => date('Y-m-d\TH:i', strtotime('+5 hours')), 'contact_name' => 'Relative', 'phone' => '03009998877'];
    }

    private function live(int $u, array $over = []): int
    {
        $id = blood_create($u, $this->ask($over));
        blood_set_status($id, 'approved');
        return $id;
    }

    private function refused(string $field, callable $do): void
    {
        try {
            $do();
        } catch (InvalidArgumentException $e) {
            $this->assertSame($field, $e instanceof FieldException ? $e->field : '', $e->getMessage());
            return;
        }
        $this->fail("accepted, expected an error on '$field'");
    }

    public function test_who_can_give_to_whom(): void
    {
        foreach (['O-' => 'O-', 'O+' => 'O+ O-', 'A-' => 'A- O-', 'A+' => 'A+ A- O+ O-', 'B-' => 'B- O-', 'B+' => 'B+ B- O+ O-', 'AB-' => 'AB- A- B- O-', 'AB+' => 'AB+ AB- A+ A- B+ B- O+ O-'] as $patient => $givers) {
            $this->assertSame($givers, implode(' ', blood_givers($patient)), $patient);
        }
    }

    public function test_search_shows_the_same_group_first_and_only_groups_that_can_give(): void
    {
        foreach (['O-', 'B+', 'O+', 'A-', 'AB+', 'A+'] as $g) $this->donor($g);
        $this->donor('A+', ['area' => 'Cantt']);
        $r = donors_search('A+', 'cantt');
        $this->assertSame(['A+', 'A+', 'A-', 'O+', 'O-'], array_column($r, 'blood_group'));
        $this->assertSame('Cantt', $r[0]['area']);
        $this->assertSame([5, 7], [donors_count('A+'), donors_count()]);
        $this->assertCount(2, donors_search(null, null, 2, 5));
    }

    /** The PHP rule and the SQL rule must agree on every edge. */
    public function test_on_the_list_edges(): void
    {
        $day = function (int $n): string { return "'" . date('Y-m-d', strtotime("-$n days")) . "'"; };
        $u = $this->donor();
        foreach (['on' => "available = 1", 'rest' => 'last_donated = ' . $day(83), 'on ' => 'last_donated = ' . $day(84), 'on  ' => 'confirmed_at = ' . $day(180), 'ask' => 'confirmed_at = ' . $day(181),
            'away' => 'available = 0', 'hidden' => 'hidden = 1', 'pending' => "status = 'pending'", 'rejected' => "status = 'rejected'"] as $state => $set) {
            db()->exec("UPDATE donors SET status = 'approved', available = 1, hidden = 0, last_donated = NULL, confirmed_at = NOW()");
            db()->exec("UPDATE donors SET $set");
            $this->assertSame(trim($state), donor_state(donor_get($u)), $set);
            $this->assertCount(trim($state) === 'on' ? 1 : 0, donors_search(null, null), $set);
            $this->assertSame(trim($state) === 'on' ? 1 : 0, donors_count('O+'), $set);
        }
    }

    public function test_gave_today_and_the_six_month_question(): void
    {
        $u = $this->donor();
        donor_gave($u);
        $this->assertSame(['rest', date('Y-m-d')], [donor_state(donor_get($u)), donor_get($u)['last_donated']]);
        db()->exec("UPDATE donors SET last_donated = NULL, confirmed_at = '2026-01-01'");
        donor_confirm($u, false);
        $this->assertSame('away', donor_state(donor_get($u)));
        donor_confirm($u, true);
        $this->assertSame(['on', 'approved'], [donor_state(donor_get($u)), donor_get($u)['status']]);
    }

    public function test_the_two_ticks(): void
    {
        $u = $this->makeUser();
        $d = ['blood_group' => 'O+', 'area' => 'Saddar', 'phone' => '0300-1234567', 'available' => '1'];
        $this->refused('', function () use ($u, $d) { donor_save($u, $d); }); // app 1.2: update first
        $this->refused('healthy', function () use ($u, $d) { donor_save($u, $d + ['healthy' => '', 'agree' => '1']); });
        $this->refused('agree', function () use ($u, $d) { donor_save($u, $d + ['healthy' => '1', 'agree' => '']); });
        donor_save($u, $d + ['healthy' => '1', 'agree' => '1', 'whatsapp' => '03001234567', 'best_time' => 'evening']);
        $this->approveDonors();
        $x = donor_get($u);
        $this->assertSame(['0300-1234567', 'evening'], [$x['whatsapp'], $x['best_time']]);
        $this->assertNotNull($x['agreed_at']);
        donor_save($u, $d); // the old app's edit keeps what it does not know
        $this->assertSame([$x['whatsapp'], 'evening', $x['agreed_at'], 'approved'], [donor_get($u)['whatsapp'], donor_get($u)['best_time'], donor_get($u)['agreed_at'], donor_get($u)['status']]);
        donor_save($u, $d + ['whatsapp' => '0333-1234567']);
        $this->assertSame('pending', donor_get($u)['status']);
    }

    public function test_an_old_donor_is_asked_for_the_ticks_on_the_website_only(): void
    {
        $u = $this->donor();
        db()->exec('UPDATE donors SET agreed_at = NULL');
        $d = ['blood_group' => 'O+', 'area' => 'Cantt', 'phone' => donor_get($u)['phone'], 'available' => '1'];
        donor_save($u, $d);
        $this->assertSame('Cantt', donor_get($u)['area']);
        $this->refused('healthy', function () use ($u, $d) { donor_save($u, $d + ['healthy' => '', 'agree' => '']); });
    }

    public function test_twenty_numbers_a_day(): void
    {
        $me = $this->user($this->makeUser('me@x.com'));
        $ids = [];
        for ($i = 0; $i < 21; $i++) $ids[] = $this->id($this->donor());
        $this->assertSame('0300-5550001', donor_open($ids[0], $me)['phone']);
        for ($i = 0; $i < 20; $i++) donor_open($ids[$i], $me); // the first again: not counted twice
        $this->refused('', function () use ($ids, $me) { donor_open($ids[20], $me); });
        $this->assertCount(20, donor_opened((int)$me['id']));
        donor_open($ids[5], $me);
        $this->assertSame(1, donor_open_count($ids[5]));
        db()->exec("UPDATE donor_opens SET opened_on = '" . date('Y-m-d', strtotime('-1 day')) . "'");
        donor_open($ids[20], $me); // a new day
        $admin = $this->user($this->makeUser('a@x.com', true));
        foreach ($ids as $id) donor_open($id, $admin);
        $this->assertSame(1, donor_open_count($ids[20])); // the admin is no caller
        db()->exec("UPDATE donor_opens SET opened_on = '" . date('Y-m-d', strtotime('-91 days')) . "'");
        donors_tidy();
        $this->assertSame(0, (int)db()->query('SELECT COUNT(*) FROM donor_opens')->fetchColumn());
    }

    public function test_a_donor_off_the_list_cannot_be_opened(): void
    {
        $me = $this->user($this->makeUser('me@x.com'));
        $u = $this->donor('O+', [], 'pending');
        $this->refused('', function () use ($u, $me) { donor_open($this->id($u), $me); });
        $this->approveDonors();
        donor_gave($u);
        $this->refused('', function () use ($u, $me) { donor_open($this->id($u), $me); });
    }

    public function test_the_old_apps_list_gives_twenty_numbers_and_guests_none(): void
    {
        $me = $this->user($this->makeUser('me@x.com'));
        for ($i = 0; $i < 22; $i++) $this->donor();
        $rows = donors_search(null, null, 1, 200);
        $this->assertSame([], array_filter(array_column(api_donors_old($rows, null), 'phone')));
        $this->assertCount(20, array_filter(array_column(api_donors_old($rows, $me), 'phone')));
        $this->assertCount(20, array_filter(array_column(api_donors_old($rows, $me), 'phone')));
        $this->refused('', function () use ($rows, $me) { donor_open((int)$rows[21]['id'], $me); });
        $one = api_donor_format(['last_donated' => '2026-03-14'] + $rows[0]);
        $this->assertSame([null, null, null, '2026-03'], [$one['phone'], $one['whatsapp'], $one['last_donated'], $one['last_gave']]);
    }

    public function test_reports_about_a_donor(): void
    {
        $d = $this->id($this->donor());
        [$a, $b] = [$this->makeUser('a@x.com'), $this->makeUser('b@x.com')];
        $this->refused('', function () use ($d, $a) { donor_report($d, $a, ['reason' => 'number']); }); // not opened
        foreach ([$a, $b] as $u) {
            donor_open($d, $this->user($u));
            donor_report($d, $u, ['reason' => 'number', 'note' => 'Rings out']);
        }
        $this->refused('', function () use ($d, $a) { donor_report($d, $a, ['reason' => 'money']); }); // one open report each
        $this->refused('reason', function () use ($d, $a) { donor_report($d, $a, ['reason' => 'x']); });
        $r = reports_pending();
        $this->assertCount(1, $r);
        $this->assertSame([['number', 'Rings out'], ['number', 'Rings out']], $r[0]['said']);
        $this->assertSame([1, 'report'], [admin_waiting(), admin_inbox()[0]['type']]);
        report_decide((int)$r[0]['id'], true);
        $this->assertSame([[], [], 0], [reports_pending(), donors_search(null, null), admin_waiting()]);
    }

    public function test_reports_about_a_caller_stop_only_accounts_that_opened_the_number(): void
    {
        $donor = $this->donor();
        $bad = $this->makeUser('bad@x.com');
        $other = $this->makeUser('other@x.com'); // same number, never opened it
        $this->refused('', function () use ($bad) { caller_report($bad, ['phone' => '03007654321', 'reason' => 'rude']); }); // not a donor
        caller_report($donor, ['phone' => '03007654321', 'reason' => 'money']);
        $id = (int)reports_pending()[0]['id'];
        $this->refused('', function () use ($id) { report_decide($id, true); });
        donor_open($this->id($donor), $this->user($bad));
        report_decide($id, true);
        $this->assertSame(['bad@x.com'], array_column(users_stopped(), 'email'));
        $this->assertSame([], reports_pending());
        $this->refused('', function () use ($donor, $bad) { donor_open($this->id($donor), $this->user($bad)); });
        $this->assertSame([], donor_opened($bad));
        $this->refused('', function () use ($bad) { blood_create($bad, $this->ask()); });
        user_stop($bad, false);
        blood_create($bad, $this->ask());
        $this->assertCount(1, posts_by_user('blood_requests', $bad));
    }

    public function test_request_fields(): void
    {
        $u = $this->makeUser();
        foreach (['blood_group' => 'C', 'bags' => '11', 'hospital' => '', 'area' => '', 'contact_name' => '', 'phone' => '', 'whatsapp' => '0966123456', 'note' => str_repeat('x', 301),
            'needed_at' => date('Y-m-d\TH:i', strtotime('-1 minute'))] as $k => $v) $this->refused($k, function () use ($u, $k, $v) { blood_create($u, $this->ask([$k => $v])); });
        $this->refused('needed_at', function () use ($u) { blood_create($u, $this->ask(['needed_at' => date('Y-m-d\TH:i', strtotime('+7 days +5 minutes'))])); });
        $this->refused('bags', function () use ($u) { blood_create($u, $this->ask(['bags' => '0'])); });
        $r = blood_get(blood_create($u, $this->ask()));
        $this->assertSame(['pending', '0300-9998877', 'B-', '2'], [$r['status'], $r['phone'], $r['blood_group'], (string)$r['bags']]);
        $this->assertSame([], blood_active());
    }

    public function test_two_open_requests_and_what_can_be_done_when(): void
    {
        $u = $this->makeUser();
        $other = $this->makeUser('o@x.com');
        $a = $this->live($u);
        $b = blood_create($u, $this->ask());
        $this->refused('', function () use ($u) { blood_create($u, $this->ask()); });
        $this->refused('', function () use ($a, $u) { blood_resend($a, $u, $this->ask()); }); // live
        $this->refused('', function () use ($a, $other) { blood_found($a, $other); });
        $this->refused('', function () use ($b, $u) { blood_found($b, $u); }); // waiting
        $this->refused('needed_at', function () use ($a, $u) { blood_extend($a, $u, ['needed_at' => date('Y-m-d\TH:i', strtotime('+1 hour'))]); });
        blood_extend($a, $u, ['needed_at' => date('Y-m-d\TH:i', strtotime('+6 days'))]);
        $this->assertTrue(blood_live(blood_get($a)));
        blood_resend($b, $u, $this->ask(['bags' => '3']));
        blood_set_status($b, 'rejected', 'Blood cannot be sold or bought.');
        $c = blood_create($u, $this->ask());
        $this->refused('', function () use ($b, $u) { blood_resend($b, $u, $this->ask()); }); // would be the third
        blood_found($a, $u);
        $this->refused('', function () use ($a) { blood_set_status($a, 'approved'); });
        blood_resend($b, $u, $this->ask());
        $this->assertSame(['pending', null], [blood_get($b)['status'], blood_get($b)['reject_reason']]);
        post_remove('blood_requests', $c, ['id' => $u]);
        $this->assertSame([true, true, false], [blood_closed(blood_get($a)), blood_closed(blood_get($c)), blood_closed(blood_get($b))]);
    }

    public function test_a_request_ends_at_its_minute(): void
    {
        $u = $this->makeUser();
        $a = $this->live($u);
        $w = blood_create($u, $this->ask());
        $this->assertCount(1, blood_active());
        db()->exec("UPDATE blood_requests SET needed_at = '" . date('Y-m-d H:i:s', strtotime('-1 minute')) . "'");
        $this->assertSame([[], [], 0], [blood_active(), admin_inbox(), admin_waiting()]);
        $this->assertTrue(blood_closed(blood_get($a)) && blood_closed(blood_get($w)));
        $this->refused('', function () use ($w) { blood_set_status($w, 'approved'); });
        $this->assertCount(2, [blood_create($u, $this->ask()), blood_create($u, $this->ask())]); // ended ones are not counted
        db()->exec("UPDATE blood_requests SET needed_at = '" . date('Y-m-d H:i:s', strtotime('-31 days')) . "' WHERE id = $a");
        donors_tidy();
        $this->assertNull(blood_get($a));
    }

    public function test_only_matching_donors_are_told(): void
    {
        $asker = $this->donor('O-'); // a donor who asks sees no popup for their own request
        $this->live($asker);
        foreach (['O-' => 1, 'B-' => 1, 'B+' => 0, 'O+' => 0, 'A-' => 0] as $g => $n) $this->assertCount($n, blood_for_donor(['id' => $this->donor($g)]), $g);
        $this->assertSame([[], [], []], [blood_for_donor(['id' => $asker]), blood_for_donor(null), blood_for_donor(['id' => $this->makeUser('x@x.com')])]);
        $resting = $this->donor('B-');
        donor_gave($resting);
        $this->assertSame([], blood_for_donor(['id' => $resting]));
    }

    public function test_soonest_first_in_the_queue_and_on_the_page(): void
    {
        $u = $this->makeUser();
        notice_create($u, ['type' => 'cut', 'title' => 'Power cut now', 'body' => 'Line repair work.', 'area' => 'Saddar', 'starts_at' => date('Y-m-d\TH:i'), 'ends_at' => date('Y-m-d\TH:i', strtotime('+2 hours')), 'source' => 'Letter']);
        $late = blood_create($u, $this->ask(['needed_at' => date('Y-m-d\TH:i', strtotime('+3 days'))]));
        $soon = blood_create($u, $this->ask());
        $in = admin_inbox();
        $this->assertSame(['blood', 'blood', 'notice'], array_column($in, 'type'));
        $this->assertSame([$soon, $late], [(int)$in[0]['row']['id'], (int)$in[1]['row']['id']]);
        blood_set_status($late, 'approved');
        blood_set_status($soon, 'approved');
        $this->assertSame([$soon, $late], array_map('intval', array_column(blood_active(), 'id')));
    }

    public function test_money_warning(): void
    {
        foreach (['Rs 5000 dain gay' => 1, 'ہم پیسے دیں گے' => 1, 'We will pay' => 1, 'Come to gate 2, first floor' => 0, '' => 0] as $note => $n) $this->assertCount($n, blood_warnings(['note' => $note]), $note);
    }

    public function test_lehar(): void
    {
        $this->donor('O-', ['area' => 'Paharpur']);
        $this->donor('A+', ['area' => 'Kulachi']);
        $this->live($this->makeUser());
        $a = assistant_answer('O+ donor chahiye', null)['html'];
        $this->assertStringContainsString('Can usually give', $a);
        $this->assertStringNotContainsString('Kulachi', $a);
        $this->assertStringNotContainsString('0300-555', $a);
        $this->assertStringContainsString('DHQ Hospital', $a);
        foreach (['who needs blood', 'kis ko khoon chahiye', 'خون کس کو چاہیے'] as $q) {
            $a = assistant_answer($q, null);
            $this->assertSame('donors', $a['intent'], $q);
            $this->assertStringContainsString('DHQ Hospital', $a['html'], $q);
            $this->assertStringNotContainsString('Paharpur', $a['html'], $q);
        }
        $this->assertSame('DHQ Hospital', api_ask_structured('who needs blood', null)['blood'][0]['hospital']);
    }

    public function test_deleting_the_account_removes_everything(): void
    {
        $donor = $this->donor();
        $u = $this->makeUser('gone@x.com');
        donor_open($this->id($donor), $this->user($u));
        donor_report($this->id($donor), $u, ['reason' => 'other']);
        $this->live($u);
        user_delete($u, 'password1');
        caller_report($donor, ['phone' => '03007654321', 'reason' => 'rude']);
        donor_open($this->id($donor), $this->user($this->makeUser('z@x.com')));
        user_delete($donor, 'password1');
        foreach (['donor_opens', 'donor_reports', 'blood_requests', 'donors'] as $t) $this->assertSame(0, (int)db()->query("SELECT COUNT(*) FROM $t")->fetchColumn(), $t);
    }
}
