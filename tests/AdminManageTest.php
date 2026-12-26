<?php
class AdminManageTest extends TestCase
{
    private function row(int $id): array
    {
        return listing_get($id) ?? db()->query("SELECT * FROM businesses WHERE id = $id")->fetch();
    }

    public function test_update_validates_and_saves(): void
    {
        $id = $this->makeBusiness();
        try {
            listing_admin_update($id, ['category' => 'nope']);
            $this->fail('bad category accepted');
        } catch (InvalidArgumentException $e) {
        }
        listing_admin_update($id, ['name' => 'New Name', 'area' => 'Saddar']);
        $r = $this->row($id);
        $this->assertSame('New Name', $r['name']);
        $this->assertSame('Saddar', $r['area']);
    }

    public function test_update_partial_keys_only(): void
    {
        $id = $this->makeBusiness(['name' => 'Keep Me']);
        listing_admin_update($id, ['hours' => 'mon to sat 9:00am-5pm']);
        $r = $this->row($id);
        $this->assertSame('Keep Me', $r['name']);
        $this->assertSame('Mon-Sat 9am-5pm', $r['hours']);
    }

    public function test_empty_phone_clears_it(): void
    {
        $id = $this->makeBusiness(['phone' => '0300-1234567', 'phone_norm' => '03001234567']);
        listing_admin_update($id, ['phone' => '  ']);
        $r = $this->row($id);
        $this->assertNull($r['phone']);
        $this->assertNull($r['phone_norm']);
        listing_admin_update($id, ['phone' => '0300 7654321']);
        $this->assertSame('03007654321', $this->row($id)['phone_norm']);
    }

    public function test_unknown_id_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        listing_admin_update(999999, ['name' => 'X']);
    }

    public function test_edited_osm_listing_survives_reimport(): void
    {
        $id = $this->makeBusiness(['name' => 'Old', 'source' => 'osm', 'osm_id' => 'node/1']);
        listing_admin_update($id, ['name' => 'Fixed By Admin']);
        $this->assertSame('admin', $this->row($id)['source']);
        $res = listing_upsert_osm(['osm_id' => 'node/1', 'name' => 'Old', 'category' => 'grocery', 'phone' => null,
            'address' => null, 'lat' => null, 'lng' => null, 'hours' => null]);
        $this->assertSame('skipped', $res);
        $this->assertSame('Fixed By Admin', $this->row($id)['name']);
    }

    public function test_verify_sets_date(): void
    {
        $id = $this->makeBusiness();
        $this->assertNull($this->row($id)['verified_at']);
        listing_verify($id);
        $this->assertStringStartsWith(date('Y-m-d'), $this->row($id)['verified_at']);
    }

    public function test_filters(): void
    {
        $a = $this->makeBusiness(['name' => 'Alpha', 'phone' => '0300-1234567', 'phone_norm' => '03001234567', 'source' => 'osm']);
        $b = $this->makeBusiness(['name' => 'Beta', 'phone' => '']);
        $c = $this->makeBusiness(['name' => 'Gamma', 'status' => 'rejected']);
        listing_verify($a);
        $ids = function (array $f) { return array_map('intval', array_column(admin_listings($f)['items'], 'id')); };
        $this->assertSame([$b, $c], $ids(['no_phone' => '1']));
        $this->assertSame([$b, $c], $ids(['unverified' => '1']));
        $this->assertSame([$a], $ids(['source' => 'osm']));
        $this->assertSame([$c], $ids(['status' => 'hidden']));
        $this->assertSame([$a, $b], $ids(['status' => 'live']));
        $this->assertSame([$a], $ids(['q' => '0300 1234567']));
        $this->assertSame([$b], $ids(['q' => 'bet']));
        $this->assertSame(3, admin_listings([])['total']);
    }

    public function test_quality_counts(): void
    {
        $this->makeBusiness(['phone' => '0300-1234567', 'phone_norm' => '03001234567']);
        $this->makeBusiness(['category' => 'other']);
        $this->makeBusiness(['status' => 'rejected']); // hidden: not counted
        $this->assertSame(['no_phone' => 1, 'other' => 1, 'unverified' => 2, 'corrections' => 0], admin_quality_counts());
    }
}
