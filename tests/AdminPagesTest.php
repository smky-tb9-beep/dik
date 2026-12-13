<?php
/** Admin navigation and access. HTTP checks run against local Apache (skipped when it is not running). */
class AdminPagesTest extends TestCase
{
    const PAGES = ['admin.php', 'admin_manage.php', 'admin_posts.php', 'admin_donors.php', 'admin_assistant.php', 'admin_listings.php', 'admin_mandi.php'];

    public function test_admin_tabs_marks_current(): void
    {
        $html = admin_tabs('admin_manage.php');
        foreach (self::PAGES as $p) $this->assertStringContainsString('href="' . $p . '"', $html);
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('/href="admin_manage.php"[^>]*aria-current="page"/', $html);
    }

    public function test_guest_gets_403_on_admin_pages(): void
    {
        foreach (self::PAGES as $p) {
            if (!is_file(__DIR__ . "/../public/$p")) continue; // TEMP until Task 7 builds the last admin pages
            foreach (['GET', 'POST'] as $method) {
                $ch = curl_init("http://localhost/DIS/public/$p");
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CUSTOMREQUEST => $method]);
                curl_exec($ch);
                $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if ($code === 0) $this->markTestSkipped('Apache not reachable');
                $this->assertSame(403, $code, "$method $p");
            }
        }
    }
}
