<?php
class AdminCategoriesTest extends TestCase
{
    public function test_defaults_are_seeded_and_mapped(): void
    {
        $all = categories_all(true);
        $this->assertArrayHasKey('pharmacy', $all);
        $this->assertArrayHasKey('other', $all);
        $this->assertSame('Pharmacies', category_label('pharmacy'));
        set_lang('ur');
        $this->assertSame('فارمیسی / میڈیکل اسٹور', category_label('pharmacy'));
        set_lang('en');
    }

    public function test_create_update_delete_and_reassign_listings(): void
    {
        // Create with auto-slug
        $slug = category_create([
            'name_en' => 'Bakeries & Sweets',
            'name_ur' => 'بیکری اور مٹھائی',
            'icon' => 'utensils',
            'sort' => '75',
        ]);
        $this->assertSame('bakeries_sweets', $slug);
        $this->assertTrue(category_exists($slug));
        $this->assertSame('Bakeries & Sweets', category_label($slug));

        // New category works in listing creation and Ask DIS lexicon immediately
        $bid = $this->makeBusiness(['name' => 'Madina Bakers', 'category' => $slug, 'area' => 'Saddar']);
        $p = assistant_parse('bakeries & sweets in saddar');
        $this->assertSame('listings', $p['intent']);
        $this->assertSame($slug, $p['category']);

        // Duplicate slug rejected
        try {
            category_create(['name_en' => 'Duplicate', 'slug' => $slug]);
            $this->fail('Expected duplicate rejection');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('already exists', $e->getMessage());
        }

        // Update
        category_update($slug, ['name_en' => 'Bakers', 'name_ur' => 'بیکری', 'icon' => 'store', 'sort' => '85']);
        $this->assertSame('Bakers', category_label($slug));
        set_lang('ur');
        $this->assertSame('بیکری', category_label($slug));
        set_lang('en');

        // Delete moves existing listings safely to 'other'
        $moved = category_delete($slug);
        $this->assertSame(1, $moved);
        $this->assertFalse(category_exists($slug));
        $this->assertSame('other', listing_get($bid)['category']);
    }

    public function test_other_category_cannot_be_deleted(): void
    {
        $this->expectException(InvalidArgumentException::class);
        category_delete('other');
    }
}
