<?php
class ClaimsTest extends TestCase
{
    private string $note = 'I have run this shop since 2015, next to the clock tower.';

    public function test_claim_created_pending(): void
    {
        $b = $this->makeBusiness();
        $u = $this->makeUser();
        claim_create($b, $u, $this->note);
        $this->assertSame('pending', claim_for_user($b, $u)['status']);
    }

    public function test_cannot_claim_owned(): void
    {
        $owner = $this->makeUser('o@x.com');
        $b = $this->makeBusiness(['owner_id' => $owner]);
        $this->expectException(InvalidArgumentException::class);
        claim_create($b, $this->makeUser(), $this->note);
    }

    public function test_cannot_claim_pending_listing(): void
    {
        $b = $this->makeBusiness(['status' => 'pending']);
        $this->expectException(InvalidArgumentException::class);
        claim_create($b, $this->makeUser(), $this->note);
    }

    public function test_cannot_claim_twice(): void
    {
        $b = $this->makeBusiness();
        $u = $this->makeUser();
        claim_create($b, $u, $this->note);
        $this->expectException(InvalidArgumentException::class);
        claim_create($b, $u, $this->note);
    }

    public function test_short_note_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        claim_create($this->makeBusiness(), $this->makeUser(), 'mine');
    }

    public function test_owned_by(): void
    {
        $u = $this->makeUser();
        $this->makeBusiness(['name' => 'Mine', 'owner_id' => $u]);
        $this->makeBusiness(['name' => 'Not mine']);
        $this->assertSame(['Mine'], array_column(listings_owned_by($u), 'name'));
    }

    public function test_owner_update_changes_allowed_fields_only(): void
    {
        $u = $this->makeUser();
        $b = $this->makeBusiness(['name' => 'Original', 'owner_id' => $u, 'phone' => '03001111111', 'phone_norm' => '03001111111']);
        listing_owner_update($b, $u, ['name' => 'Hacked', 'hours' => 'Mon-Sun 9am-9pm', 'phone' => '0300-2222222', 'status' => 'approved']);
        $row = db()->query("SELECT * FROM businesses WHERE id = $b")->fetch();
        $this->assertSame('Original', $row['name']);
        $this->assertSame('Mon-Sun 9am-9pm', $row['hours']);
        $this->assertSame('03002222222', $row['phone_norm']);
    }

    public function test_non_owner_update_throws(): void
    {
        $b = $this->makeBusiness(['owner_id' => $this->makeUser('o@x.com')]);
        $this->expectException(InvalidArgumentException::class);
        listing_owner_update($b, $this->makeUser(), ['hours' => 'x']);
    }

    public function test_rejected_claimant_can_claim_again(): void
    {
        $b = $this->makeBusiness();
        $u = $this->makeUser();
        claim_decide(claim_create($b, $u, $this->note), false);
        claim_create($b, $u, 'Second try: my CNIC address matches the shop on Bannu Road.');
        $c = claim_for_user($b, $u);
        $this->assertSame('pending', $c['status']);
        $this->assertStringStartsWith('Second try', $c['note']);
    }
}
