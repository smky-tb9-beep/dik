<?php
/** Accounts, roles, donor approval, and what people see and can do after a review. */
final class AccountsTest extends TestCase
{
    private function one(string $sql)
    {
        return db()->query($sql)->fetchColumn();
    }

    private function refused(callable $f): void
    {
        try {
            $f();
        } catch (InvalidArgumentException $e) {
            $this->addToAssertionCount(1);
            return;
        }
        $this->fail('should be refused');
    }

    private function job(array $over = []): array
    {
        return $over + ['title' => 'Salesman needed', 'employer' => 'Gomal Traders', 'area' => 'Saddar', 'contact' => '0300-1234567',
            'description' => 'Full-time salesman for a cloth shop.', 'expires_at' => date('Y-m-d', strtotime('+9 days'))];
    }

    private function donor(array $over = []): array
    {
        return $over + ['healthy' => '1', 'agree' => '1', 'blood_group' => 'O+', 'area' => 'Saddar', 'phone' => '0300-1234567', 'available' => '1', 'last_donated' => ''];
    }

    public function test_register_saves_phone_and_ticks(): void
    {
        $id = user_register('A', 'a@x.com', 'secret123', 'City', ['phone' => '03001234567', 'use_business' => '1', 'use_donor' => '1', 'use_look' => '1']);
        $u = db()->query("SELECT phone, uses FROM users WHERE id = $id")->fetch();
        $this->assertSame(['phone' => '0300-1234567', 'uses' => 'business,donor'], $u); // "just looking" gives way
        $this->refused(function () { user_register('B', 'b@x.com', 'secret123', 'City', ['phone' => '03001234567']); });
        $this->refused(function () { user_register('B', 'b@x.com', 'secret123', 'City', ['phone' => '12', 'uses' => ['hire']]); });
        $this->refused(function () { user_register('B', 'b@x.com', 'secret123', 'City', ['phone' => '03001234567', 'uses' => ['admin']]); });
        $this->assertGreaterThan(0, user_register('Old app', 'old@x.com', 'secret123', 'City'));
    }

    public function test_nothing_can_be_sent_without_an_account_phone(): void
    {
        $u = $this->makeUser();
        db()->exec('UPDATE users SET phone = NULL');
        $b = $this->makeBusiness();
        $this->refused(function () use ($u) { job_create($u, $this->job()); });
        $this->refused(function () use ($u) { notice_create($u, ['title' => 'Water off Sunday', 'body' => 'No water in Saddar.', 'expires_at' => date('Y-m-d')]); });
        $this->refused(function () use ($u) { donor_save($u, $this->donor()); });
        $this->refused(function () use ($u, $b) { claim_create($b, $u, 'I have run this shop since 2015.'); });
        $this->refused(function () use ($u) { listing_submit(['name' => 'S', 'category' => 'grocery', 'area' => 'City', 'phone' => '03001234567'], [], $u); });
        user_update($u, ['name' => 'User', 'area' => 'City', 'phone' => '0300-7654321', 'uses' => ['hire']]);
        $this->assertGreaterThan(0, job_create($u, $this->job()));
    }

    public function test_removing_a_tick_keeps_what_was_approved(): void
    {
        $u = $this->makeUser();
        $this->makeBusiness(['name' => 'My Shop', 'owner_id' => $u]);
        donor_save($u, $this->donor());
        $this->approveDonors();
        user_update($u, ['name' => 'User', 'area' => 'City', 'phone' => '0300-7654321', 'use_look' => '1']);
        $this->assertSame(['shops' => ['My Shop'], 'donor' => true], users_proven([$u])[$u]);
    }

    public function test_ticks_and_waiting_requests_prove_nothing(): void
    {
        $u = $this->makeUser();
        db()->exec("UPDATE users SET uses = 'business,donor'");
        $this->makeBusiness(['owner_id' => $u, 'status' => 'pending']);
        donor_save($u, $this->donor());
        $this->assertSame([], users_proven([$u]));
    }

    public function test_new_donor_waits_and_shows_nowhere(): void
    {
        $u = $this->makeUser();
        donor_save($u, $this->donor(['area' => 'Paharpur']));
        $this->assertSame([], donors_search(null, null));
        $this->assertStringNotContainsString('Paharpur', assistant_answer('O+ blood donor', null)['html']);
        $this->assertSame(1, admin_waiting());
        donor_set_status((int)donor_get($u)['id'], 'approved');
        $this->assertCount(1, donors_search('O+', null));
        $this->assertStringContainsString('Paharpur', assistant_answer('O+ blood donor', null)['html']);
        $this->assertSame(0, admin_waiting());
    }

    public function test_only_a_new_group_or_phone_sends_a_donor_back(): void
    {
        $u = $this->makeUser();
        foreach ([[['area' => 'Cantt', 'available' => '', 'last_donated' => date('Y-m-d'), 'phone' => '+92 300 1234567'], 'approved'],
            [['blood_group' => 'A+'], 'pending'], [['phone' => '0300-9999999'], 'pending']] as [$change, $status]) {
            donor_save($u, $this->donor());
            $this->approveDonors();
            donor_save($u, $this->donor($change));
            $this->assertSame($status, donor_get($u)['status'], json_encode($change));
        }
    }

    public function test_rejected_donor_can_resend_but_a_hidden_one_stays_out(): void
    {
        $u = $this->makeUser();
        donor_save($u, $this->donor());
        $id = (int)donor_get($u)['id'];
        donor_set_status($id, 'rejected', 'Wrong number');
        $this->assertSame('Wrong number', donor_get($u)['reject_reason']);
        donor_save($u, $this->donor());
        $this->assertSame(['pending', null], [donor_get($u)['status'], donor_get($u)['reject_reason']]);
        donor_set_hidden($id, true);
        donor_save($u, $this->donor(['phone' => '0300-9999999']));
        $this->assertSame([], admin_queue()['donors']);
        $this->approveDonors();
        $this->assertSame([], donors_search(null, null));
    }

    public function test_schema_twice_approves_old_donors_once_only(): void
    {
        $u = $this->makeUser();
        donor_save($u, $this->donor());
        db()->exec('ALTER TABLE donors DROP COLUMN status'); // the database before this change
        preg_match('/-- Accounts and roles.*?(?=\n-- AI answers saved)/s', str_replace("\r", '', file_get_contents(__DIR__ . '/../schema.sql')), $m);
        $run = function () use ($m) { foreach (array_filter(array_map('trim', explode(";\n", preg_replace('/^--.*$/m', '', $m[0]) . "\n"))) as $sql) db()->exec($sql); };
        $run();
        $this->assertSame('approved', donor_get($u)['status']);
        $new = $this->makeUser('new@x.com');
        donor_save($new, $this->donor());
        $run();
        $this->assertSame('pending', donor_get($new)['status']);
    }

    public function test_reject_reason_is_kept_then_cleared_on_resend_and_approval(): void
    {
        $u = $this->makeUser();
        $id = job_create($u, $this->job());
        job_set_status($id, 'rejected', '  ' . str_repeat('x', 400));
        $this->assertSame(300, mb_strlen(posts_by_user('jobs', $u)[0]['reject_reason']));
        job_resend($id, $u, $this->job(['title' => 'Better title']));
        $p = posts_by_user('jobs', $u)[0];
        $this->assertSame(['Better title', 'pending', null], [$p['title'], $p['status'], $p['reject_reason']]);
        job_set_status($id, 'rejected', 'No');
        job_set_status($id, 'approved');
        $this->assertNull(posts_by_user('jobs', $u)[0]['reject_reason']);
        $n = notice_create($u, ['title' => 'Water off Sunday', 'body' => 'No water in Saddar.', 'expires_at' => date('Y-m-d')]);
        notice_set_status($n, 'rejected', 'No');
        notice_resend($n, $u, ['title' => 'Water off Monday', 'body' => 'No water in Saddar.', 'expires_at' => date('Y-m-d')]);
        $this->assertSame('pending', posts_by_user('notices', $u)[0]['status']);
    }

    public function test_live_removed_and_other_peoples_posts_cannot_be_changed(): void
    {
        $u = $this->makeUser();
        $other = $this->makeUser('o@x.com');
        $id = job_create($u, $this->job());
        $this->refused(function () use ($id, $other) { job_resend($id, $other, $this->job()); });
        job_set_status($id, 'approved');
        $this->refused(function () use ($id, $u) { job_resend($id, $u, $this->job()); });
        job_remove($id, ['id' => $u]);
        $this->assertSame('removed', $this->one('SELECT status FROM jobs'));
        $this->refused(function () use ($id, $u) { job_resend($id, $u, $this->job()); });
        $this->refused(function () use ($id) { job_set_status($id, 'approved'); });
        $admin = job_create($u, $this->job());
        job_remove($admin, ['id' => $other, 'is_admin' => 1]);
        $this->assertSame('rejected', $this->one("SELECT status FROM jobs WHERE id = $admin"));
    }

    public function test_business_resend(): void
    {
        $u = $this->makeUser();
        $photo = str_repeat('b', 32) . '.jpg';
        $id = $this->makeBusiness(['owner_id' => $u, 'source' => 'owner', 'proof_photo' => $photo, 'address' => 'Old road']);
        $d = ['name' => 'Fixed Shop', 'category' => 'clothing', 'area' => 'Cantt', 'phone' => '0300-1234567'];
        $this->refused(function () use ($id, $u, $d) { listing_resend($id, $u, $d); }); // live
        listing_set_status($id, 'rejected', 'The photo is not clear.');
        $this->refused(function () use ($id, $d) { listing_resend($id, $this->makeUser('o@x.com'), $d); });
        $this->makeBusiness(['name' => 'Taken', 'phone' => '0300-1234567', 'phone_norm' => '03001234567']);
        $this->refused(function () use ($id, $u, $d) { listing_resend($id, $u, $d); });
        listing_resend($id, $u, ['phone' => '0300-5555555'] + $d);
        $b = db()->query("SELECT * FROM businesses WHERE id = $id")->fetch();
        $this->assertSame(['Fixed Shop', 'pending', null, $photo, 'Old road', '03005555555'],
            [$b['name'], $b['status'], $b['reject_reason'], $b['proof_photo'], $b['address'], $b['phone_norm']]);
    }

    public function test_rejected_claim_shows_its_reason_until_sent_again(): void
    {
        $u = $this->makeUser();
        $b = $this->makeBusiness(['name' => 'Claimed']);
        $c = claim_create($b, $u, 'I have run this shop since 2015.');
        claim_decide($c, false, 'Send a photo');
        $this->assertSame(['Claimed', 'Send a photo'], [claims_open($u)[0]['business_name'], claims_open($u)[0]['reject_reason']]);
        claim_create($b, $u, 'I have run this shop since 2015.');
        $this->assertNull(claims_open($u)[0]['reject_reason']);
        claim_decide($c, true);
        $this->assertSame([], claims_open($u));
    }

    public function test_inbox_mixes_everything_oldest_first(): void
    {
        $u = $this->makeUser();
        $this->makeBusiness(['name' => 'Live', 'owner_id' => $u]);
        $this->makeBusiness(['name' => 'New', 'owner_id' => $u, 'status' => 'pending', 'created_at' => '2026-01-03 10:00:00']);
        job_create($u, $this->job());
        notice_create($u, ['title' => 'Water off Sunday', 'body' => 'No water in Saddar.', 'expires_at' => date('Y-m-d')]);
        donor_save($u, $this->donor());
        db()->exec("UPDATE jobs SET created_at = '2026-01-02 10:00:00'");
        db()->exec("UPDATE notices SET created_at = '2026-01-04 10:00:00'");
        $in = admin_inbox();
        $this->assertSame(['job', 'business', 'notice', 'donor'], array_column($in, 'type'));
        $this->assertSame(['Live'], $in[0]['proven']['shops']);
        $this->assertSame('0300-7654321', $in[1]['row']['user_phone']);
    }

    public function test_account_phone_is_only_in_the_persons_own_profile(): void
    {
        $u = $this->makeUser();
        $tok = api_token_issue($u);
        $this->assertSame(['0300-7654321', []], [api_token_user($tok['token'])['phone'], api_token_user($tok['token'])['uses']]);
        $id = job_create($u, $this->job());
        job_set_status($id, 'approved');
        $this->assertStringNotContainsString('7654321', json_encode([jobs_active(), notices_active(), listing_search('', null)]));
    }
}
