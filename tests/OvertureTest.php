<?php
class OvertureTest extends TestCase
{
    private function rows(): array
    {
        return overture_to_listings(json_decode(file_get_contents(__DIR__ . '/fixtures/overture_sample.json'), true));
    }

    public function test_category_mapping(): void
    {
        $this->assertSame('doctor', overture_category('diagnostics_imaging_or_lab_service', 'laboratory_testing'));
        $this->assertSame('mobile', overture_category('electronics_store', 'mobile_phone_store'));
        $this->assertSame('electronics', overture_category('electronics_store', 'computer_store'));
        $this->assertSame('college', overture_category('specialty_school', 'medical_school'));
        $this->assertSame('school', overture_category('place_of_learning', 'school'));
        $this->assertSame('grocery', overture_category('food_and_beverage_store', 'grocery_store'));
        $this->assertSame('government', overture_category('shipping_or_delivery_service', 'post_office'));
        $this->assertSame('mosque', overture_category('muslim_place_of_worship', 'muslim_place_of_worship'));
        $this->assertSame('other', overture_category(null, null));
        foreach (['doctor', 'mobile', 'college', 'other'] as $c) $this->assertArrayHasKey($c, CATEGORIES);
    }

    public function test_to_listings_filters_and_cleans(): void
    {
        $rows = array_column($this->rows(), null, 'overture_id');
        // low confidence, a river and a nameless row are dropped
        $this->assertSame(['aaaaaaaa-0000-0000-0000-000000000001', 'aaaaaaaa-0000-0000-0000-000000000002', 'aaaaaaaa-0000-0000-0000-000000000006'], array_keys($rows));
        $lab = $rows['aaaaaaaa-0000-0000-0000-000000000001'];
        $this->assertSame('doctor', $lab['category']);
        $this->assertSame('+923331113355', $lab['phone']);
        $this->assertSame('Ground Floor, Jinnah Medical Complex, opp. DHQ Hospital', $lab['address']);
        $this->assertSame('Shell', $rows['aaaaaaaa-0000-0000-0000-000000000002']['name']);
        $this->assertSame('+9280074355', $rows['aaaaaaaa-0000-0000-0000-000000000002']['phone']); // first number only
        $this->assertNull($rows['aaaaaaaa-0000-0000-0000-000000000006']['phone']);
    }

    public function test_military_sites_never_imported(): void
    {
        $r = overture_to_listings([['id' => 'x', 'name' => 'Cantt Area', 'basic_category' => 'military_site', 'taxonomy' => 'military_site',
            'phones' => null, 'address' => null, 'lat' => 31.8, 'lng' => 70.9, 'confidence' => 0.9, 'website' => null]]);
        $this->assertSame([], $r);
    }

    public function test_insert_then_update_on_rerun(): void
    {
        $row = $this->rows()[0];
        $this->assertSame('inserted', listing_upsert_overture($row));
        $row['phone'] = '+923331113356';
        $this->assertSame('updated', listing_upsert_overture($row));
        $b = db()->query("SELECT * FROM businesses")->fetchAll();
        $this->assertCount(1, $b);
        $this->assertSame(['overture', 'approved', '03331113356'], [$b[0]['source'], $b[0]['status'], $b[0]['phone_norm']]);
    }

    public function test_owned_or_edited_rows_are_not_overwritten(): void
    {
        $row = $this->rows()[0];
        listing_upsert_overture($row);
        $id = (int)db()->query('SELECT id FROM businesses')->fetchColumn();
        listing_admin_update($id, ['name' => 'Madina Lab (edited)']);
        $this->assertSame('skipped', listing_upsert_overture($row));
        $this->assertSame('Madina Lab (edited)', db()->query("SELECT name FROM businesses WHERE id = $id")->fetchColumn());
    }

    public function test_duplicate_of_existing_listing_by_phone_is_skipped(): void
    {
        $this->makeBusiness(['name' => 'Madina Laboratory', 'phone' => '0333-1113355', 'phone_norm' => '03331113355', 'source' => 'osm', 'status' => 'approved']);
        $this->assertSame('duplicate', listing_upsert_overture($this->rows()[0]));
    }

    public function test_duplicate_by_name_nearby_is_skipped_but_far_away_is_not(): void
    {
        $this->makeBusiness(['name' => 'SHELL', 'lat' => 31.8505, 'lng' => 70.8805, 'source' => 'osm', 'status' => 'approved']); // ~70 m away
        $this->assertSame('duplicate', listing_upsert_overture($this->rows()[1]));
        db()->exec('DELETE FROM businesses');
        $this->makeBusiness(['name' => 'Shell', 'lat' => 31.75, 'lng' => 70.88, 'source' => 'osm', 'status' => 'approved']); // ~11 km away
        $this->assertSame('inserted', listing_upsert_overture($this->rows()[1]));
    }
}
