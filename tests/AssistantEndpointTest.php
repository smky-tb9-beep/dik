<?php
class AssistantEndpointTest extends TestCase
{
    public function test_session_limit_30_per_hour_other_session_unaffected(): void
    {
        for ($i = 0; $i < 30; $i++) $this->assertTrue(assistant_rate_ok('sess-a', '1.2.3.4'), "hit $i");
        $this->assertFalse(assistant_rate_ok('sess-a', '1.2.3.4'));
        $this->assertTrue(assistant_rate_ok('sess-b', '1.2.3.4'));
    }

    public function test_ip_limit_100_per_hour(): void
    {
        for ($i = 0; $i < 100; $i++) assistant_rate_ok("s$i", '9.9.9.9');
        $this->assertFalse(assistant_rate_ok('fresh-session', '9.9.9.9'));
    }

    public function test_old_hits_do_not_count_and_raw_ip_never_stored(): void
    {
        for ($i = 0; $i < 30; $i++) assistant_rate_ok('sess-a', '1.2.3.4');
        db()->exec('UPDATE assistant_hits SET created_at = NOW() - INTERVAL 2 HOUR');
        $this->assertTrue(assistant_rate_ok('sess-a', '1.2.3.4'));
        $all = implode(' ', db()->query('SELECT key_hash FROM assistant_hits')->fetchAll(PDO::FETCH_COLUMN));
        $this->assertStringNotContainsString('1.2.3.4', $all);
    }

    public function test_question_validation(): void
    {
        $this->assertNull(assistant_question_error('pharmacy'));
        $this->assertNotNull(assistant_question_error('   '));
        $this->assertNotNull(assistant_question_error(str_repeat('a', 301)));
        $this->assertNull(assistant_question_error(str_repeat('ب', 300))); // counts characters, not bytes
    }

    public function test_log_keeps_question_and_prunes_after_30_days(): void
    {
        assistant_log('zzqqxx', 'listings', false);
        db()->exec("INSERT INTO assistant_log (question, intent, understood, created_at) VALUES ('old', 'unknown', 0, NOW() - INTERVAL 31 DAY)");
        assistant_log('pharmacy', 'listings', true);
        $rows = db()->query('SELECT question, understood FROM assistant_log ORDER BY id')->fetchAll();
        $this->assertSame(['zzqqxx', 'pharmacy'], array_column($rows, 'question'));
        $cols = db()->query('SHOW COLUMNS FROM assistant_log')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertSame(['id', 'question', 'intent', 'understood', 'created_at', 'ai'], $cols); // no ip / user columns
    }

    public function test_unanswered_grouped_and_sorted_by_count(): void
    {
        foreach (['zzq', 'Hakeem sahib', 'zzq', 'pharmacy', ' ZZQ '] as $q) assistant_log($q, $q === 'pharmacy' ? 'listings' : 'unknown', $q === 'pharmacy');
        foreach (['zzq', 'hakeem sahib', 'zzq', 'zzq'] as $q) assistant_log($q, 'unknown', false);
        $u = assistant_unanswered(10);
        $this->assertSame('zzq', $u[0]['question']);
        $this->assertSame(6, $u[0]['n']); // case and spaces ignored: 'zzq' x5 + ' ZZQ '
        $this->assertSame(2, $u[1]['n']);
        $this->assertNotContains('pharmacy', array_column($u, 'question'));
    }
}
