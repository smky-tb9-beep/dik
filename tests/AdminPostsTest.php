<?php
class AdminPostsTest extends TestCase
{
    private function job(array $over = []): array
    {
        return $over + ['title' => 'Salesman needed', 'employer' => 'Ali Traders', 'area' => 'Saddar',
            'description' => 'Full-time salesman for a cloth shop, experience preferred.', 'contact' => '0300-1234567',
            'expires_at' => date('Y-m-d', strtotime('+10 days'))];
    }

    public function test_job_update_uses_create_rules(): void
    {
        $u = $this->makeUser();
        $id = job_create($u, $this->job());
        try {
            job_create($u, $this->job(['title' => 'abc']));
            $this->fail('create accepted short title');
        } catch (InvalidArgumentException $create) {
        }
        try {
            job_update($id, $this->job(['title' => 'abc']));
            $this->fail('update accepted short title');
        } catch (InvalidArgumentException $update) {
            $this->assertSame($create->getMessage(), $update->getMessage());
        }
    }

    public function test_job_update_saves(): void
    {
        $id = job_create($this->makeUser(), $this->job());
        job_update($id, $this->job(['title' => 'Senior salesman', 'area' => 'Topanwala']));
        $r = db()->query("SELECT * FROM jobs WHERE id = $id")->fetch();
        $this->assertSame('Senior salesman', $r['title']);
        $this->assertSame('Topanwala', $r['area']);
    }

    public function test_notice_update_saves_and_validates(): void
    {
        $id = notice_create($this->makeUser(), ['title' => 'Water off Sunday', 'body' => 'No water supply in Saddar on Sunday.', 'expires_at' => date('Y-m-d', strtotime('+3 days'))]);
        notice_update($id, ['title' => 'Water off Monday', 'body' => 'No water supply in Saddar on Monday.', 'expires_at' => date('Y-m-d', strtotime('+4 days'))]);
        $this->assertSame('Water off Monday', db()->query("SELECT title FROM notices WHERE id = $id")->fetchColumn());
        $this->expectException(InvalidArgumentException::class);
        notice_update($id, ['title' => 'Hi', 'body' => 'too short', 'expires_at' => date('Y-m-d')]);
    }

    public function test_unknown_id_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        job_update(999999, $this->job());
    }

    public function test_admin_posts_lists_expired_and_hidden(): void
    {
        $u = $this->makeUser();
        $live = job_create($u, $this->job());
        job_set_status($live, 'approved');
        $old = job_create($u, $this->job());
        db()->exec("UPDATE jobs SET status = 'rejected', expires_at = '2020-01-01' WHERE id = $old");
        $rows = admin_posts('jobs');
        $this->assertEqualsCanonicalizing([$live, $old], array_map('intval', array_column($rows, 'id')));
        $this->assertSame('User', $rows[0]['user_name']);
        $this->assertSame([], admin_posts('users')); // only jobs or notices
    }
}
