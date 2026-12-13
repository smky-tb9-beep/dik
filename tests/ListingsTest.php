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

    public function test_suggest_only_approved_top5_and_plain_data(): void
    {
        for ($i = 1; $i <= 7; $i++) $this->makeBusiness(['name' => "Shifa Lab $i", 'category' => 'doctor']);
        $this->makeBusiness(['name' => 'Shifa Hidden', 'status' => 'pending']);
        $s = listing_suggest('shifa');
        $this->assertCount(5, $s);
        $this->assertSame(['name', 'category', 'url'], array_keys($s[0]));
        $this->assertSame('Doctors & Clinics', $s[0]['category']);
        $this->assertMatchesRegularExpression('/^business\.php\?id=\d+$/', $s[0]['url']);
        $this->assertNotContains('Shifa Hidden', array_column($s, 'name'));
        $this->assertSame([], listing_suggest('s'));      // too short
    }

    public function test_suggest_ranks_name_matches_above_address_matches(): void
    {
        $this->makeBusiness(['name' => 'Al-Rahmat Hall', 'address' => 'near DHQ Hospital']);
        $this->makeBusiness(['name' => 'City Hospital']);
        $this->makeBusiness(['name' => 'Hospital Road Pharmacy']);
        $this->assertSame(['Hospital Road Pharmacy', 'City Hospital', 'Al-Rahmat Hall'], array_column(listing_suggest('hospital'), 'name'));
        $this->assertSame([], listing_suggest('   '));
    }
}
