<?php
/** A listing whose imported category was corrected keeps the correction when the map data is imported again. */
class ListingMovesTest extends TestCase
{
    public function test_imports_do_not_undo_a_move(): void
    {
        $common = ['name' => 'Hall', 'category' => 'doctor', 'phone' => null, 'address' => null, 'lat' => 31.8, 'lng' => 70.9, 'hours' => null];
        $far = ['name' => 'Radio', 'lat' => 31.9] + $common;
        listing_upsert_osm(['osm_id' => 'node/1'] + $common);
        listing_upsert_overture(['overture_id' => 'ov-1'] + $far);
        db()->exec("INSERT INTO listing_moves (business_id, old_category, new_category, applied) SELECT id, category, 'other', 1 FROM businesses");
        db()->exec("UPDATE businesses SET category = 'other'");
        $this->assertSame('updated', listing_upsert_osm(['osm_id' => 'node/1', 'address' => 'New Road'] + $common));
        $this->assertSame('updated', listing_upsert_overture(['overture_id' => 'ov-1', 'address' => 'New Road'] + $far));
        $this->assertSame([['other', 'New Road'], ['other', 'New Road']], db()->query('SELECT category, address FROM businesses')->fetchAll(PDO::FETCH_NUM));
    }
}
