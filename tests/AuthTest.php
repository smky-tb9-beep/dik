<?php
class AuthTest extends TestCase
{
    public function test_register_hashes_password(): void
    {
        $id = user_register('Asad', 'Asad@Example.com', 'secret123', 'Muslim Bazar');
        $u = db()->query("SELECT * FROM users WHERE id = $id")->fetch();
        $this->assertSame('asad@example.com', $u['email']);
        $this->assertNotSame('secret123', $u['password_hash']);
        $this->assertTrue(password_verify('secret123', $u['password_hash']));
    }

    public function test_duplicate_email_rejected(): void
    {
        user_register('A', 'A@x.com', 'secret123', 'City');
        $this->expectException(InvalidArgumentException::class);
        user_register('B', 'a@x.com', 'secret123', 'City');
    }

    public function test_short_password_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        user_register('A', 'a@x.com', 'short', 'City');
    }

    public function test_invalid_email_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        user_register('A', 'not-an-email', 'secret123', 'City');
    }

    public function test_empty_area_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        user_register('A', 'a@x.com', 'secret123', '  ');
    }

    public function test_login_wrong_password_false(): void
    {
        user_register('A', 'a@x.com', 'secret123', 'City');
        $this->assertFalse(user_login('a@x.com', 'wrongpass'));
        $this->assertNull(current_user());
    }

    public function test_login_sets_session(): void
    {
        $id = user_register('A', 'a@x.com', 'secret123', 'City');
        $this->assertTrue(user_login('A@X.com', 'secret123'));
        $this->assertSame($id, current_user()['id']);
        user_logout();
        $this->assertNull(current_user());
    }

    public function test_csrf_token_stable_per_session(): void
    {
        $t = csrf_token();
        $this->assertSame(64, strlen($t));
        $this->assertSame($t, csrf_token());
        $this->assertStringContainsString($t, csrf_field());
    }

    public function test_safe_next_blocks_offsite(): void
    {
        $this->assertSame('claim.php?id=5', safe_next('claim.php?id=5'));
        $this->assertSame('index.php', safe_next('https://evil.example/'));
        $this->assertSame('index.php', safe_next('//evil.example'));
        $this->assertSame('index.php', safe_next(null));
    }
}
