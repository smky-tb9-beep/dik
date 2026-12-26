<?php
class RlTest extends TestCase
{
    public function test_downvote_evicts_unpinned_ai_cache_and_tracks_needs_fixing(): void
    {
        $calls = 0;
        $fake = function () use (&$calls) { $calls++; return ['result' => ['response' => 'Bad cached answer']]; };
        ai_answer('How to get birth certificate?', $fake);
        $this->assertSame(1, (int)db()->query('SELECT COUNT(*) FROM ai_answers')->fetchColumn());

        // Downvote evicts the unpinned cached answer automatically
        $res = rl_record_feedback('How to get birth certificate?', 'ai', 'ai', -1);
        $this->assertTrue($res['evicted']);
        $this->assertSame(-1, $res['net']);
        $this->assertSame(0, (int)db()->query('SELECT COUNT(*) FROM ai_answers')->fetchColumn());

        $fix = rl_needs_fixing();
        $this->assertCount(1, $fix);
        $this->assertSame('How to get birth certificate?', $fix[0]['question']);
    }

    public function test_anonymous_upvotes_never_pin_an_answer(): void
    {
        $fake = function () { return ['result' => ['response' => 'Great verified answer']]; };
        ai_answer('Where is NADRA office?', $fake);

        rl_record_feedback('Where is NADRA office?', 'ai', 'ai', 1);
        rl_record_feedback('Where is NADRA office?', 'ai', 'ai', 1);
        rl_record_feedback('Where is NADRA office?', 'ai', 'ai', 1);

        $this->assertSame(0, (int)db()->query('SELECT pinned FROM ai_answers LIMIT 1')->fetchColumn());
        $stats = rl_stats(30);
        $this->assertSame(100, $stats['rate']);
        $this->assertSame(3, $stats['up']);
    }

    public function test_click_reward_boosts_listing_rank_in_search(): void
    {
        $idA = $this->makeBusiness(['name' => 'Alpha Pharmacy', 'category' => 'pharmacy', 'area' => 'Saddar']);
        $idZ = $this->makeBusiness(['name' => 'Zebra Pharmacy', 'category' => 'pharmacy', 'area' => 'Saddar']);

        // Before clicks: alphabetical (Alpha first)
        $before = listing_search(null, 'pharmacy');
        $this->assertSame(['Alpha Pharmacy', 'Zebra Pharmacy'], array_column($before['items'], 'name'));

        // Record click rewards on Zebra Pharmacy -> Zebra floats to #1
        $this->assertTrue(rl_record_click($idZ));
        $this->assertTrue(rl_record_click($idZ));
        $after = listing_search(null, 'pharmacy');
        $this->assertSame(['Zebra Pharmacy', 'Alpha Pharmacy'], array_column($after['items'], 'name'));
    }

    public function test_monthly_stats_count_taps_and_lehar_answers(): void
    {
        $id = $this->makeBusiness(['name' => 'Zebra Pharmacy', 'category' => 'pharmacy']);
        $quiet = $this->makeBusiness(['name' => 'Quiet Shop']);
        rl_record_click($id);
        rl_record_click($id);
        listing_stat_add([$id, $id], 'shown'); // listed twice in one answer counts once
        $this->assertContains($id, array_column(api_ask_structured('pharmacy', null)['cards'], 'id'));
        db()->prepare('INSERT INTO listing_stats VALUES (?, ?, 7, 9), (?, ?, 50, 50)')->execute([
            $id, date('Y-m-01', strtotime('first day of last month')), $id, date('Y-m-01', strtotime('first day of -2 months'))]);

        $this->assertSame([$id => ['now' => [2, 2], 'last' => [7, 9]], $quiet => ['now' => [0, 0], 'last' => [0, 0]]], listing_stats([$id, $quiet]));
        $this->assertSame([], listing_stats([]));
    }
}
