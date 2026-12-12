<?php
class NoticesTest extends TestCase
{
    private function day(int $offset): string
    {
        return date('Y-m-d', strtotime("$offset days"));
    }

    private function approved(int $uid, string $title, string $expires): int
    {
        $id = notice_create($uid, $title, 'Some body text here', $expires);
        db()->exec("UPDATE notices SET status = 'approved' WHERE id = $id");
        return $id;
    }

    public function test_pending_not_listed(): void
    {
        notice_create($this->makeUser(), 'Water supply off', 'Some body text here', $this->day(3));
        $this->assertSame([], notices_active());
    }

    public function test_expired_not_listed(): void
    {
        $id = $this->approved($this->makeUser(), 'Old notice', $this->day(3));
        db()->exec("UPDATE notices SET expires_at = '" . $this->day(-1) . "' WHERE id = $id");
        $this->assertSame([], notices_active());
    }

    public function test_expires_today_still_listed(): void
    {
        $this->approved($this->makeUser(), 'Today only', $this->day(0));
        $this->assertCount(1, notices_active());
    }

    public function test_expiry_over_60_days_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        notice_create($this->makeUser(), 'Too long', 'Some body text here', $this->day(61));
    }

    public function test_past_or_bad_expiry_rejected(): void
    {
        $uid = $this->makeUser();
        foreach ([$this->day(-1), '2026-02-31', 'tomorrow'] as $bad) {
            try {
                notice_create($uid, 'Valid title', 'Some body text here', $bad);
                $this->fail("accepted $bad");
            } catch (InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_short_title_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        notice_create($this->makeUser(), 'Hi', 'Some body text here', $this->day(3));
    }

    public function test_newest_first_with_poster_name(): void
    {
        $uid = $this->makeUser();
        $a = $this->approved($uid, 'First notice', $this->day(3));
        $this->approved($uid, 'Second notice', $this->day(3));
        db()->exec("UPDATE notices SET created_at = created_at - INTERVAL 1 HOUR WHERE id = $a");
        $list = notices_active();
        $this->assertSame(['Second notice', 'First notice'], array_column($list, 'title'));
        $this->assertSame('User', $list[0]['poster']);
    }
}
