<?php
class AdminTest extends TestCase
{
    private string $note = 'I have run this shop since 2015, next to the clock tower.';

    public function test_approve_listing_makes_it_searchable(): void
    {
        $uid = $this->makeUser();
        $id = listing_create(['name' => 'New Shop', 'category' => 'grocery', 'area' => 'City', 'phone' => '03001234567'], $uid, 'a.jpg');
        listing_set_status($id, 'approved');
        $this->assertSame(1, listing_search('New Shop', null)['total']);
        $this->assertSame($uid, listing_get($id)['owner_id']);
    }

    public function test_invalid_status_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        listing_set_status($this->makeBusiness(), 'deleted');
    }

    public function test_approve_claim_sets_owner_and_rejects_others(): void
    {
        $b = $this->makeBusiness();
        $u1 = $this->makeUser('one@x.com');
        $u2 = $this->makeUser('two@x.com');
        $c1 = claim_create($b, $u1, $this->note);
        claim_create($b, $u2, $this->note);
        claim_decide($c1, true);
        $this->assertSame($u1, listing_get($b)['owner_id']);
        $this->assertSame('approved', claim_for_user($b, $u1)['status']);
        $this->assertSame('rejected', claim_for_user($b, $u2)['status']);
    }

    public function test_cannot_approve_claim_on_owned_business(): void
    {
        $b = $this->makeBusiness();
        $c = claim_create($b, $this->makeUser('one@x.com'), $this->note);
        $owner = $this->makeUser('owner@x.com');
        db()->exec("UPDATE businesses SET owner_id = $owner WHERE id = $b");
        $this->expectException(InvalidArgumentException::class);
        claim_decide($c, true);
    }

    public function test_reject_claim_leaves_owner_null(): void
    {
        $b = $this->makeBusiness();
        $u = $this->makeUser();
        $c = claim_create($b, $u, $this->note);
        claim_decide($c, false);
        $this->assertNull(listing_get($b)['owner_id']);
        $this->assertSame('rejected', claim_for_user($b, $u)['status']);
    }

    public function test_approve_notice_lists_it(): void
    {
        $n = notice_create($this->makeUser(), ['title' => 'Water off Saturday', 'body' => 'Some body text here', 'expires_at' => date('Y-m-d', strtotime('+2 days'))]);
        notice_set_status($n, 'approved');
        $this->assertCount(1, notices_active());
    }

    public function test_queue_contains_only_pending(): void
    {
        $uid = $this->makeUser();
        $this->makeBusiness(['name' => 'Pending Shop', 'status' => 'pending', 'owner_id' => $uid]);
        $this->makeBusiness(['name' => 'Live Shop']);
        $b = $this->makeBusiness(['name' => 'Claimed Shop']);
        claim_create($b, $uid, $this->note);
        $done = notice_create($uid, ['title' => 'Already approved', 'body' => 'Some body text here', 'expires_at' => date('Y-m-d')]);
        notice_set_status($done, 'approved');
        notice_create($uid, ['title' => 'Waiting notice', 'body' => 'Some body text here', 'expires_at' => date('Y-m-d')]);
        $q = admin_queue();
        $this->assertSame(['Pending Shop'], array_column($q['businesses'], 'name'));
        $this->assertSame(['Claimed Shop'], array_column($q['claims'], 'business_name'));
        $this->assertSame('u@x.com', $q['claims'][0]['user_email']);
        $this->assertSame(['Waiting notice'], array_column($q['notices'], 'title'));
    }

    public function test_proof_filename_guard(): void
    {
        $this->assertTrue(proof_name_ok(str_repeat('a', 32) . '.jpg'));
        $this->assertFalse(proof_name_ok('../config.php'));
        $this->assertFalse(proof_name_ok(str_repeat('a', 32) . '.php'));
    }
}
