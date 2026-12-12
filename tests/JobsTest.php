<?php
class JobsTest extends TestCase
{
    private function job(array $over = []): array
    {
        return $over + ['title' => 'Salesman needed', 'employer' => 'Gomal Traders', 'area' => 'Kalan Bazar',
            'description' => 'Full-time salesman for a cloth shop, experience preferred.', 'contact' => '0300-1234567',
            'expires_at' => date('Y-m-d', strtotime('+10 days'))];
    }

    public function test_pending_job_hidden_until_approved(): void
    {
        $id = job_create($this->makeUser(), $this->job());
        $this->assertSame([], jobs_active());
        job_set_status($id, 'approved');
        $this->assertSame(['Salesman needed'], array_column(jobs_active(), 'title'));
    }

    public function test_expired_job_hidden(): void
    {
        $id = job_create($this->makeUser(), $this->job());
        job_set_status($id, 'approved');
        db()->exec("UPDATE jobs SET expires_at = '" . date('Y-m-d', strtotime('-1 day')) . "'");
        $this->assertSame([], jobs_active());
    }

    /** @dataProvider invalid */
    public function test_validation(array $bad): void
    {
        $this->expectException(InvalidArgumentException::class);
        job_create($this->makeUser(), $this->job($bad));
    }

    public function invalid(): array
    {
        return [
            'short title' => [['title' => 'Hi']],
            'no employer' => [['employer' => ' ']],
            'no area' => [['area' => '']],
            'short description' => [['description' => 'Need man']],
            'no contact' => [['contact' => '03']],
            'expiry too far' => [['expires_at' => date('Y-m-d', strtotime('+61 days'))]],
            'expiry past' => [['expires_at' => date('Y-m-d', strtotime('-1 day'))]],
        ];
    }

    public function test_admin_queue_has_pending_jobs(): void
    {
        job_create($this->makeUser(), $this->job());
        $q = admin_queue();
        $this->assertSame(['Salesman needed'], array_column($q['jobs'], 'title'));
        $this->assertSame('u@x.com', $q['jobs'][0]['user_email']);
    }
}
