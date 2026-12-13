<?php
class RateTest extends TestCase
{
    public function test_scopes_are_independent(): void
    {
        for ($i = 0; $i < 5; $i++) $this->assertTrue(rate_ok('suggest', 'sess', '1.1.1.1', 5, 20), "hit $i");
        $this->assertFalse(rate_ok('suggest', 'sess', '1.1.1.1', 5, 20));
        $this->assertTrue(rate_ok('ask', 'sess', '1.1.1.1', 30, 100));
    }

    public function test_schema_rerun_is_safe(): void
    {
        db()->exec(file_get_contents(__DIR__ . '/../schema.sql'));
        foreach (['businesses' => 'verified_at', 'donors' => 'hidden', 'assistant_log' => 'ai', 'ai_answers' => 'question', 'ai_answers ' => 'pinned'] as $t => $c) {
            $this->assertCount(1, db()->query("SHOW COLUMNS FROM " . trim($t) . " LIKE '$c'")->fetchAll(), "$t.$c");
        }
        $this->assertCount(1, db()->query("SHOW TABLES LIKE 'suggestions'")->fetchAll());
    }
}
