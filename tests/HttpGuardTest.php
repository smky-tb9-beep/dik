<?php
/** Needs XAMPP Apache on localhost; skipped otherwise. */
class HttpGuardTest extends PHPUnit\Framework\TestCase
{
    private function status(string $path): int
    {
        $ch = curl_init("http://localhost/DIS/$path");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code === 0) $this->markTestSkipped('Apache not reachable');
        return $code;
    }

    public function test_private_php_blocked_even_with_public_in_path_info(): void
    {
        $this->assertSame(403, $this->status('config.php'));
        $this->assertSame(403, $this->status('config.php/public/'));
        $this->assertSame(403, $this->status('src/db.php/public/'));
        $this->assertSame(403, $this->status('bin/make_admin.php/public/x'));
    }

    public function test_public_still_served(): void
    {
        $ch = curl_init('http://localhost/DIS/');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
        curl_exec($ch);
        $this->assertSame('http://localhost/DIS/public/', curl_getinfo($ch, CURLINFO_REDIRECT_URL));
        $this->assertSame(200, $this->status('public/login.php'));
    }

    public function test_account_pages_send_guests_to_login(): void
    {
        foreach (['my.php', 'account.php', 'business_edit.php?id=1', 'add.php', 'claim.php?id=1', 'post_job.php', 'post_notice.php', 'donor_edit.php'] as $p) $this->assertSame(302, $this->status("public/$p"), $p);
    }

    public function test_cli_scripts_refuse_web_sapi(): void
    {
        foreach (['bin/import_osm.php', 'bin/make_admin.php', 'tests/bootstrap.php'] as $f) {
            $this->assertStringContainsString("PHP_SAPI !== 'cli'", file_get_contents(__DIR__ . "/../$f"), $f);
        }
    }

    // M-8
    public function test_admin_pages_refuse_guests(): void
    {
        $this->assertSame(403, $this->status('public/admin.php'));
        $this->assertSame(403, $this->status('public/admin_listings.php'));
        $this->assertSame(403, $this->status('public/proof.php?f=' . str_repeat('a', 32) . '.jpg'));
        $this->assertSame(403, $this->status('public/proof.php?f=../config.php'));
    }

    // M-2 end to end
    public function test_array_query_params_do_not_crash(): void
    {
        foreach (['public/directory.php?q[]=x&category[]=y', 'public/login.php?next[]=x'] as $path) {
            $body = (string)file_get_contents("http://localhost/DIS/$path", false, stream_context_create(['http' => ['ignore_errors' => true]]));
            $this->assertStringNotContainsString('Fatal error', $body, $path);
            $this->assertStringNotContainsString('Uncaught', $body, $path);
        }
    }
}
