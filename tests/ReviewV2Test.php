<?php
class ReviewV2Test extends TestCase
{
    private function job(int $uid): int
    {
        $id = job_create($uid, ['title' => 'Salesman needed', 'employer' => 'Gomal Traders', 'area' => 'Kalan Bazar',
            'description' => 'Full-time salesman for a cloth shop, experience preferred.', 'contact' => '0300-1234567',
            'expires_at' => date('Y-m-d', strtotime('+10 days'))]);
        job_set_status($id, 'approved');
        return $id;
    }

    private function userRow(int $id): array
    {
        return db()->query("SELECT id, is_admin FROM users WHERE id = $id")->fetch();
    }

    // I-2
    public function test_poster_and_admin_can_remove_live_job_others_cannot(): void
    {
        $poster = $this->makeUser('p@x.com');
        $other = $this->makeUser('o@x.com');
        $admin = $this->makeUser('a@x.com', true);
        $j1 = $this->job($poster);
        $j2 = $this->job($poster);
        try {
            job_remove($j1, $this->userRow($other));
            $this->fail('stranger removed a job');
        } catch (InvalidArgumentException $e) {
            $this->addToAssertionCount(1);
        }
        job_remove($j1, $this->userRow($poster));
        job_remove($j2, $this->userRow($admin));
        $this->assertSame([], jobs_active());
    }

    public function test_poster_and_admin_can_remove_live_notice(): void
    {
        $poster = $this->makeUser('p@x.com');
        $admin = $this->makeUser('a@x.com', true);
        $n1 = notice_create($poster, ['title' => 'Water off Saturday', 'body' => 'Some body text here', 'expires_at' => date('Y-m-d')]);
        $n2 = notice_create($poster, ['title' => 'Road closed Sunday', 'body' => 'Some body text here', 'expires_at' => date('Y-m-d')]);
        notice_set_status($n1, 'approved');
        notice_set_status($n2, 'approved');
        notice_remove($n1, $this->userRow($poster));
        notice_remove($n2, $this->userRow($admin));
        $this->assertSame([], notices_active());
        $this->expectException(InvalidArgumentException::class);
        notice_remove($n1, $this->userRow($this->makeUser('o@x.com')));
    }

    // M-3
    public function test_password_reset_logs_out_other_sessions(): void
    {
        $this->makeUser('a@x.com');
        $this->assertTrue(user_login('a@x.com', 'password1'));
        $this->assertNotNull(current_user());
        @unlink(MAIL_LOG);
        reset_request('a@x.com');
        preg_match('/token=([a-f0-9]{64})/', file_get_contents(MAIL_LOG), $m);
        reset_complete($m[1], 'brandnew123');
        $this->assertNull(current_user()); // this "other" session was opened with the old password
        $this->assertTrue(user_login('a@x.com', 'brandnew123'));
        $this->assertNotNull(current_user());
    }

    // M-5
    public function test_donor_available_box_keeps_submitted_choice(): void
    {
        $this->assertFalse(donor_form_available(['blood_group' => 'O+'], null)); // unticked on a failed POST
        $this->assertTrue(donor_form_available(['available' => '1'], null));
        $this->assertTrue(donor_form_available([], null)); // first visit: default ticked
        $this->assertFalse(donor_form_available([], ['available' => 0]));
    }

    // M-7
    public function test_language_switch_keeps_touch_target(): void
    {
        $css = file_get_contents(__DIR__ . '/../public/style.css');
        // header links (language switch, log in, nav) must be at least 44px tall
        foreach (['/\.actions \.link,\.actions a\.plain\{[^}]*\}/', '/\.primary-nav a\{[^}]*\}/'] as $re) {
            $this->assertSame(1, preg_match($re, $css, $m), $re);
            $this->assertStringContainsString('min-height:44px', $m[0]);
        }
    }
}
