<?php
abstract class TestCase extends PHPUnit\Framework\TestCase
{
    protected function setUp(): void
    {
        $db = db();
        $db->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach (['device_push_tokens', 'api_tokens', 'business_photos', 'listing_stats', 'listing_rewards', 'assistant_feedback', 'settings', 'suggestions', 'ai_answers', 'ai_usage', 'assistant_hits', 'assistant_log', 'mandi_rates', 'donors', 'jobs', 'password_resets', 'claims', 'notices', 'businesses', 'users'] as $t) $db->exec("TRUNCATE $t");
        $db->exec('SET FOREIGN_KEY_CHECKS=1');
        $db->exec('DELETE FROM categories');
        categories_seed_defaults();
        $_SESSION = [];
    }

    protected function makeUser(string $email = 'u@x.com', bool $admin = false): int
    {
        db()->prepare('INSERT INTO users (name,email,password_hash,area,is_admin) VALUES (?,?,?,?,?)')
            ->execute(['User', $email, password_hash('password1', PASSWORD_DEFAULT), 'City', (int)$admin]);
        return (int)db()->lastInsertId();
    }

    protected function makeBusiness(array $over = []): int
    {
        $row = $over + ['name' => 'Test Shop', 'category' => 'grocery', 'area' => 'City', 'phone' => null,
            'phone_norm' => null, 'status' => 'approved', 'source' => 'admin', 'owner_id' => null];
        $cols = implode(',', array_keys($row));
        $qs = implode(',', array_fill(0, count($row), '?'));
        db()->prepare("INSERT INTO businesses ($cols) VALUES ($qs)")->execute(array_values($row));
        return (int)db()->lastInsertId();
    }
}
