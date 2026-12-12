<?php
class PasswordResetTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        @unlink(MAIL_LOG);
    }

    /** Pulls the token out of the last logged email. */
    private function tokenFromMail(): string
    {
        $this->assertFileExists(MAIL_LOG);
        preg_match_all('/reset\.php\?token=([a-f0-9]{64})/', file_get_contents(MAIL_LOG), $m);
        $this->assertNotEmpty($m[1], 'no reset link in mail log');
        return end($m[1]);
    }

    public function test_request_mails_link_and_stores_only_hash(): void
    {
        $this->makeUser('a@x.com');
        reset_request('A@x.com');
        $token = $this->tokenFromMail();
        $row = db()->query('SELECT * FROM password_resets')->fetch();
        $this->assertNotSame($token, $row['token_hash']);
        $this->assertSame(hash('sha256', $token), $row['token_hash']);
        $this->assertStringContainsString('To: a@x.com', file_get_contents(MAIL_LOG));
    }

    public function test_unknown_email_is_silent(): void
    {
        reset_request('nobody@x.com');
        $this->assertSame(0, (int)db()->query('SELECT COUNT(*) FROM password_resets')->fetchColumn());
        $this->assertFileDoesNotExist(MAIL_LOG);
    }

    public function test_token_works_once_and_changes_password(): void
    {
        $this->makeUser('a@x.com');
        reset_request('a@x.com');
        $token = $this->tokenFromMail();
        $this->assertTrue(reset_complete($token, 'newpass123'));
        $this->assertTrue(user_login('a@x.com', 'newpass123'));
        $this->assertFalse(user_login('a@x.com', 'password1'));
        $this->assertFalse(reset_complete($token, 'another123'));
    }

    public function test_expired_token_fails(): void
    {
        $this->makeUser('a@x.com');
        reset_request('a@x.com');
        $token = $this->tokenFromMail();
        db()->exec('UPDATE password_resets SET expires_at = NOW() - INTERVAL 1 MINUTE');
        $this->assertFalse(reset_complete($token, 'newpass123'));
    }

    public function test_garbage_token_fails(): void
    {
        $this->assertFalse(reset_complete('nope', 'newpass123'));
    }

    public function test_short_new_password_rejected(): void
    {
        $this->makeUser('a@x.com');
        reset_request('a@x.com');
        $token = $this->tokenFromMail();
        $this->expectException(InvalidArgumentException::class);
        reset_complete($token, 'short');
    }

    public function test_using_one_token_voids_the_others(): void
    {
        $this->makeUser('a@x.com');
        reset_request('a@x.com');
        $first = $this->tokenFromMail();
        reset_request('a@x.com');
        $second = $this->tokenFromMail();
        $this->assertTrue(reset_complete($second, 'newpass123'));
        $this->assertFalse(reset_complete($first, 'other12345'));
    }

    public function test_fourth_request_in_an_hour_is_ignored(): void
    {
        $this->makeUser('a@x.com');
        for ($i = 0; $i < 4; $i++) reset_request('a@x.com');
        $this->assertSame(3, (int)db()->query('SELECT COUNT(*) FROM password_resets')->fetchColumn());
    }

    public function test_mail_failure_does_not_throw(): void
    {
        $this->assertFalse(send_mail('bad address', 'Subject', 'Body', 'smtp.invalid.example'));
    }
}
