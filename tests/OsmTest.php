<?php
class OsmTest extends TestCase
{
    private function rows(): array
    {
        return osm_to_listings(json_decode(file_get_contents(__DIR__ . '/fixtures/overpass_sample.json'), true));
    }

    public function test_maps_fixture(): void
    {
        $rows = $this->rows();
        $this->assertCount(5, $rows); // unnamed node 103 excluded
        $byId = array_column($rows, null, 'osm_id');
        $this->assertSame('pharmacy', $byId['node/101']['category']);
        $this->assertSame('+92 300 1234567', $byId['node/101']['phone']);
        $this->assertSame('Circular Road, Dera Ismail Khan', $byId['node/101']['address']);
        $this->assertSame('Mo-Sa 09:00-22:00', $byId['node/101']['hours']);
        $this->assertSame('college', $byId['way/202']['category']);
        $this->assertSame('Gomal University DI Khan', $byId['way/202']['name']);
        $this->assertEquals(31.8402, $byId['way/202']['lat']);
        $this->assertEquals(70.8903, $byId['way/202']['lng']);
        $this->assertSame('mobile', $byId['node/104']['category']);
        $this->assertSame('0966-712345', $byId['node/104']['phone']);
        $this->assertSame('doctor', $byId['node/105']['category']);
        $this->assertSame('other', $byId['relation/306']['category']);
        $this->assertArrayNotHasKey('node/103', $byId);
    }

    public function test_query_uses_bbox(): void
    {
        $this->assertStringContainsString('(' . OSM_BBOX . ')', osm_query());
    }

    public function test_upsert_idempotent(): void
    {
        $row = $this->rows()[0];
        $this->assertSame('inserted', listing_upsert_osm($row));
        $this->assertSame('updated', listing_upsert_osm($row));
        $this->assertSame(1, (int)db()->query('SELECT COUNT(*) FROM businesses')->fetchColumn());
        $b = db()->query('SELECT * FROM businesses')->fetch();
        $this->assertSame('approved', $b['status']);
        $this->assertSame('osm', $b['source']);
        $this->assertSame('03001234567', $b['phone_norm']);
    }

    public function test_upsert_skips_owned(): void
    {
        $row = $this->rows()[0];
        listing_upsert_osm($row);
        $uid = $this->makeUser();
        db()->prepare('UPDATE businesses SET owner_id=?, name=?')->execute([$uid, 'Owner Name']);
        $this->assertSame('skipped', listing_upsert_osm($row));
        $this->assertSame('Owner Name', db()->query('SELECT name FROM businesses')->fetchColumn());
    }
}
