<?php
/** Helpers check businesses without an owner; owners keep control of theirs; phone numbers wait for the admin. */
class ListingHelpersTest extends TestCase
{
    private function user(string $email, bool $helper = false, bool $admin = false): array
    {
        $id = $this->makeUser($email, $admin);
        if ($helper) listing_helper_add($email);
        return $this->u($id);
    }

    private function u(int $id): array
    {
        return db()->query("SELECT * FROM users WHERE id = $id")->fetch();
    }

    private function post(int $id, array $over = []): array
    {
        return $over + ['how' => 'phone', 'version' => details_version($id), 'details' => '1', 'd_fee' => '1000', 'hours' => 'Mon-Sat 16:00-21:00', 'address' => 'Sample Road', 'phone' => ''];
    }

    private function row(int $id): array
    {
        return db()->query("SELECT * FROM businesses WHERE id = $id")->fetch();
    }

    private function refused(callable $f): string
    {
        try {
            $f();
        } catch (InvalidArgumentException $e) {
            return $e->getMessage();
        }
        $this->fail('was accepted');
    }

    public function test_helper_saves_at_once_but_the_phone_waits(): void
    {
        $h = $this->user('h@x.com', true);
        $id = $this->makeBusiness(['category' => 'doctor', 'source' => 'osm', 'osm_id' => 'node/9', 'phone' => '0300-1111111', 'phone_norm' => '03001111111']);
        listing_check_save($id, $h, $this->post($id, ['phone' => '0300-2222222', 'how' => 'visit', 'name' => 'Hacked', 'category' => 'bank']));
        $b = $this->row($id);
        $this->assertSame(['Test Shop', 'doctor', '0300-1111111', 'Sample Road', 'visit', $h['id'], null],
            [$b['name'], $b['category'], $b['phone'], $b['address'], $b['checked_how'], (int)$b['checked_by'], $b['verified_at']]);
        $this->assertSame(['1000'], details_for([$id])[$id]['fee']);
        $s = suggestions_pending();
        $this->assertSame([1, '0300-2222222', 'User', null], [count($s), $s[0]['phone'], $s[0]['helper_name'], $s[0]['address']]);
        listing_check_save($id, $h, $this->post($id, ['phone' => '0300-2222222']));
        $this->assertCount(1, suggestions_pending(), 'the same number is not sent twice');
        suggestion_apply((int)$s[0]['id'] + 1);
        $this->assertSame('0300-2222222', $this->row($id)['phone']);
    }

    public function test_imports_leave_a_checked_business_alone(): void
    {
        $h = $this->user('h@x.com', true);
        $row = ['name' => 'Sample', 'category' => 'doctor', 'phone' => null, 'address' => 'Old', 'lat' => 31.8, 'lng' => 70.9, 'hours' => null];
        listing_upsert_osm(['osm_id' => 'node/1'] + $row);
        listing_upsert_overture(['overture_id' => 'ov-1', 'name' => 'Sample Two'] + $row);
        foreach (db()->query('SELECT id FROM businesses')->fetchAll(PDO::FETCH_COLUMN) as $id) listing_check_save((int)$id, $h, $this->post((int)$id));
        $this->assertSame('skipped', listing_upsert_osm(['osm_id' => 'node/1'] + $row));
        $this->assertSame('skipped', listing_upsert_overture(['overture_id' => 'ov-1'] + $row));
    }

    public function test_who_may_not(): void
    {
        $id = $this->makeBusiness(['category' => 'doctor']);
        $h = $this->user('h@x.com', true);
        $u = $this->user('u@x.com');
        $this->refused(function () use ($id, $u) { listing_check_save($id, $u, $this->post($id)); });
        $this->refused(function () use ($id, $h) { listing_check_save($id, $h, $this->post($id, ['how' => ''])); });
        $this->refused(function () use ($id, $h) { listing_check_save($id, $h, $this->post($id, ['how' => 'owner'])); });
        $old = $this->post($id);
        db()->exec("UPDATE businesses SET address = 'Changed meanwhile'");
        $this->assertStringContainsString('changed', $this->refused(function () use ($id, $h, $old) { listing_check_save($id, $h, $old); }));
        $this->assertSame([], details_for([$id])[$id] ?? []);
        listing_helper_remove($h['id']);
        $gone = $this->u($h['id']);
        $this->refused(function () use ($id, $gone) { listing_check_save($id, $gone, $this->post($id)); });
        listing_helper_add('h@x.com');
        db()->exec("UPDATE businesses SET status = 'pending'");
        $this->refused(function () use ($id, $h) { listing_check_save($id, $h, $this->post($id)); });
    }

    public function test_nothing_is_saved_when_one_box_is_wrong(): void
    {
        $h = $this->user('h@x.com', true);
        $id = $this->makeBusiness(['category' => 'doctor']);
        foreach ([['d_fee' => 'x'], ['phone' => '12'], ['hours' => 'whenever']] as $bad) {
            $this->refused(function () use ($id, $h, $bad) { listing_check_save($id, $h, $this->post($id, $bad)); });
            $this->assertNull($this->row($id)['checked_at']);
            $this->assertNull($this->row($id)['address']);
        }
    }

    public function test_an_approved_claim_ends_the_helpers_turn_and_keeps_the_details(): void
    {
        $h = $this->user('h@x.com', true);
        $owner = $this->user('o@x.com');
        $id = $this->makeBusiness(['category' => 'doctor']);
        listing_check_save($id, $h, $this->post($id));
        $open = $this->post($id, ['d_fee' => '5']);
        claim_decide(claim_create($id, $owner['id'], 'I am the owner of this clinic since 2010.'), true);
        $this->refused(function () use ($id, $h, $open) { listing_check_save($id, $h, $open); });
        $this->assertSame(['1000'], details_for([$id])[$id]['fee']);
        listing_owner_update($id, $owner['id'], ['details' => '1', 'd_fee' => '1200', 'phone' => '0300-3333333']);
        $b = $this->row($id);
        $this->assertSame(['owner', null, '0300-3333333'], [$b['checked_how'], $b['checked_by'], $b['phone']]);
        $this->assertSame(['1200'], details_for([$id])[$id]['fee']);
        listing_owner_update($id, $owner['id'], ['address' => 'New']); // an older app sends no details
        $this->assertSame(['1200'], details_for([$id])[$id]['fee']);
        $this->refused(function () use ($id, $h) { listing_owner_update($id, $h['id'], ['details' => '1']); });
    }

    public function test_admin_phone_is_saved_and_admin_page_saves_details(): void
    {
        $a = $this->user('a@x.com', false, true);
        $id = $this->makeBusiness(['category' => 'doctor']);
        listing_check_save($id, $a, $this->post($id, ['phone' => '0300-2222222']));
        $this->assertSame('0300-2222222', $this->row($id)['phone']);
        $b = $this->row($id);
        listing_admin_save($id, ['name' => $b['name'], 'category' => 'doctor', 'details' => '1', 'd_fee' => '700', 'how' => '']);
        $this->assertSame(['700'], details_for([$id])[$id]['fee']);
    }

    public function test_lists_of_businesses_to_check(): void
    {
        $h = $this->user('h@x.com', true);
        $owner = $this->user('o@x.com');
        $a = $this->makeBusiness(['name' => 'A', 'category' => 'doctor', 'phone' => '0300-1111111']);
        $this->makeBusiness(['name' => 'B', 'category' => 'school', 'phone' => '0300-1111112', 'area' => 'Saddar']);
        $this->makeBusiness(['name' => 'Owned', 'owner_id' => $owner['id']]);
        $this->makeBusiness(['name' => 'Waiting', 'status' => 'pending']);
        $names = function (string $tab, ?string $c = null, ?string $area = null) use ($h) { return array_column(listings_to_check($h, $tab, $c, $area)['items'], 'name'); };
        $this->assertSame(['A', 'B'], $names('never'));
        $this->assertSame(['B'], $names('never', 'school'));
        $this->assertSame(['B'], $names('never', null, 'Saddar'));
        listing_check_later($a, $h);
        $this->assertSame(['B', 'A'], $names('never'));
        db()->exec('UPDATE businesses SET later_until = later_until - INTERVAL 7 DAY WHERE later_until IS NOT NULL');
        $this->assertSame(['A', 'B'], $names('never'));
        listing_check_save($a, $h, $this->post($a));
        $this->assertSame([['B'], [], ['A']], [$names('never'), $names('old'), $names('mine')]);
        db()->exec("UPDATE businesses SET checked_at = checked_at - INTERVAL 7 MONTH WHERE checked_at IS NOT NULL");
        $this->assertSame(['A'], $names('old'));
        $this->assertSame(['never' => 1, 'old' => 1, 'mine' => 1], listings_to_check_counts($h));
    }

    public function test_deleted_helper_leaves_the_details_without_a_name(): void
    {
        $h = $this->user('h@x.com', true);
        $id = $this->makeBusiness(['category' => 'doctor']);
        listing_check_save($id, $h, $this->post($id, ['phone' => '0300-2222222']));
        user_delete($h['id'], 'password1');
        $this->assertSame(['phone', null], [$this->row($id)['checked_how'], $this->row($id)['checked_by']]);
        $this->assertSame(['1000'], details_for([$id])[$id]['fee']);
        $this->assertNull(suggestions_pending()[0]['helper_name']);
    }

    public function test_adding_helpers(): void
    {
        $this->user('h@x.com', true);
        $this->assertSame(['h@x.com'], array_column(listing_helpers(), 'email'));
        $this->assertFalse((bool)$this->u((int)listing_helpers()[0]['id'])['rates_helper'], 'not a rates helper');
        $this->refused(function () { listing_helper_add('nobody@x.com'); });
        $this->user('a@x.com', false, true);
        $this->refused(function () { listing_helper_add('a@x.com'); });
    }
}
