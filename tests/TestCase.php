<?php
abstract class TestCase extends PHPUnit\Framework\TestCase
{
    protected function setUp(): void
    {
        $db = db();
        $tables = ['device_push_tokens', 'api_tokens', 'business_photos', 'business_details', 'listing_stats', 'listing_rewards', 'assistant_feedback', 'settings', 'hijri_months', 'public_holidays', 'suggestions', 'ai_answers', 'ai_usage', 'assistant_hits', 'assistant_log', 'mandi_rates', 'mandi_photos', 'donor_opens', 'donor_reports', 'blood_requests', 'donors', 'job_posts', 'job_photos', 'jobs', 'notice_photos', 'password_resets', 'claims', 'notices', 'businesses', 'users'];
        // TRUNCATE forces a disk write even on an empty table, so only the tables that hold rows are emptied
        $used = $db->query(implode(' UNION ALL ', array_map(function ($t) { return "(SELECT '$t' FROM $t LIMIT 1)"; }, $tables)))->fetchAll(PDO::FETCH_COLUMN);
        $db->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($used as $t) $db->exec("TRUNCATE $t");
        $db->exec('SET FOREIGN_KEY_CHECKS=1');
        $db->exec('DELETE FROM categories');
        categories_seed_defaults();
        $_SESSION = [];
        hijri_rows(true);
    }

    protected function makeUser(string $email = 'u@x.com', bool $admin = false): int
    {
        db()->prepare('INSERT INTO users (name,email,password_hash,area,is_admin,phone) VALUES (?,?,?,?,?,?)')
            ->execute(['User', $email, password_hash('password1', PASSWORD_DEFAULT), 'City', (int)$admin, '0300-7654321']);
        return (int)db()->lastInsertId();
    }

    protected function approveDonors(): void
    {
        db()->exec("UPDATE donors SET status = 'approved'");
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
