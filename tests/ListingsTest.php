<?php
class ListingsTest extends TestCase
{
    public function test_search_by_name(): void
    {
        $this->makeBusiness(['name' => 'Shifa Pharmacy']);
        $this->makeBusiness(['name' => 'Ali Mobiles']);
        $r = listing_search('shifa', null);
        $this->assertSame(1, $r['total']);
        $this->assertSame('Shifa Pharmacy', $r['items'][0]['name']);
    }

    public function test_filter_category(): void
    {
        $this->makeBusiness(['name' => 'A', 'category' => 'pharmacy']);
        $this->makeBusiness(['name' => 'B', 'category' => 'bank']);
        $this->assertSame(['A'], array_column(listing_search(null, 'pharmacy')['items'], 'name'));
        $this->assertSame(2, listing_search(null, 'not-a-category')['total']);
    }

    public function test_pending_hidden(): void
    {
        $id = $this->makeBusiness(['name' => 'Hidden', 'status' => 'pending']);
        $this->assertSame(0, listing_search('Hidden', null)['total']);
        $this->assertNull(listing_get($id));
    }

    public function test_get_approved(): void
    {
        $id = $this->makeBusiness(['name' => 'Visible']);
        $this->assertSame('Visible', listing_get($id)['name']);
    }

    public function test_pagination(): void
    {
        for ($i = 0; $i < 25; $i++) $this->makeBusiness(['name' => sprintf('Shop %02d', $i)]);
        $r = listing_search(null, null, 2);
        $this->assertSame(25, $r['total']);
        $this->assertCount(5, $r['items']);
        $this->assertSame('Shop 20', $r['items'][0]['name']);
    }

    public function test_urdu_search(): void
    {
        $this->makeBusiness(['name' => 'شفا میڈیکل اسٹور']);
        $r = listing_search('شفا', null);
        $this->assertSame(1, $r['total']);
        $this->assertSame('شفا میڈیکل اسٹور', $r['items'][0]['name']);
    }

    public function test_like_wildcards_are_literal(): void
    {
        $this->makeBusiness(['name' => 'Plain']);
        $this->assertSame(0, listing_search('%', null)['total']);
    }
}
