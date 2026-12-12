<?php
class AdminListingsTest extends TestCase
{
    public function test_quick_add_is_live_without_photo_or_phone(): void
    {
        $id = listing_admin_create(['name' => 'Hassan Tailors', 'category' => 'clothing', 'area' => 'Kalan Bazar', 'phone' => '']);
        $b = listing_get($id);
        $this->assertSame('Hassan Tailors', $b['name']);
        $this->assertSame('admin', $b['source']);
        $this->assertNull($b['phone']);
        $this->assertNull($b['owner_id']);
    }

    public function test_quick_add_validates(): void
    {
        $this->expectException(InvalidArgumentException::class);
        listing_admin_create(['name' => 'X', 'category' => 'nope', 'area' => 'City']);
    }

    public function test_quick_add_rejects_bad_phone(): void
    {
        $this->expectException(InvalidArgumentException::class);
        listing_admin_create(['name' => 'X', 'category' => 'bank', 'area' => 'City', 'phone' => '12']);
    }

    public function test_quick_add_rejects_duplicate_phone(): void
    {
        listing_admin_create(['name' => 'A', 'category' => 'bank', 'area' => 'City', 'phone' => '0300-1234567']);
        $this->expectException(InvalidArgumentException::class);
        listing_admin_create(['name' => 'B', 'category' => 'bank', 'area' => 'City', 'phone' => '+923001234567']);
    }

    public function test_csv_import(): void
    {
        $r = listings_import_csv(__DIR__ . '/fixtures/listings.csv');
        $this->assertSame(3, $r['added']);
        $this->assertSame([5, 6, 7, 8], array_column($r['skipped'], 'line'));
        $this->assertSame(3, listing_search(null, null)['total']);
        $this->assertSame('pharmacy', listing_search('شفا', null)['items'][0]['category']); // category by label
        $this->assertSame('Fresh bread', listing_search('Al-Madina', null)['items'][0]['description']); // BOM stripped
    }

    public function test_csv_reimport_adds_nothing(): void
    {
        listings_import_csv(__DIR__ . '/fixtures/listings.csv');
        $this->assertSame(0, listings_import_csv(__DIR__ . '/fixtures/listings.csv')['added']);
    }

    public function test_csv_missing_columns_rejected(): void
    {
        $f = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($f, "title,phone\nX,0300\n");
        $this->expectException(InvalidArgumentException::class);
        listings_import_csv($f);
    }
}
