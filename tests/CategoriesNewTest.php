<?php
/** The six categories that took businesses out of "Other" (2026-12-27). */
class CategoriesNewTest extends TestCase
{
    const NEW = ['hall', 'vehicle', 'property', 'printing', 'solar', 'fitness'];

    public function test_new_categories_have_names_and_icons(): void
    {
        foreach (self::NEW as $slug) {
            $c = categories_all(true)[$slug] ?? null;
            $this->assertNotNull($c, $slug);
            $this->assertNotSame('', $c['name_ur'], $slug);
            $this->assertArrayHasKey($slug, CATEGORIES);
            $this->assertContains($c['icon'], category_icons_available());
            $this->assertFileExists(__DIR__ . "/../src/icons/{$c['icon']}.svg");
            $this->assertSame("cat-$slug", category_class($slug));
        }
        $this->assertSame('Transport, Travel & Fuel', categories_all()['transport']['name_en']);
        $this->assertSame('Transport, Travel & Fuel', CATEGORIES['transport']);
    }

    public function test_lehar_knows_the_new_categories(): void
    {
        foreach (['shadi hall' => 'hall', 'شادی ہال' => 'hall', 'marquee for wedding' => 'hall', 'motorcycle repair' => 'vehicle', 'mechanic' => 'vehicle', 'مکینک' => 'vehicle', 'tyre shop' => 'vehicle',
            'property dealer' => 'property', 'پراپرٹی ڈیلر' => 'property', 'photo studio' => 'printing', 'photostat' => 'printing', 'solar panel shop' => 'solar', 'سولر' => 'solar',
            'gym near me' => 'fitness', 'جم' => 'fitness', 'travel agent' => 'transport', 'petrol pump' => 'transport',
            'property tax office' => 'government', 'marriage certificate' => null, 'medical photo' => 'pharmacy', 'mobile repair' => 'mobile', 'solar mobile charger' => 'mobile'] as $q => $want) {
            $this->assertSame($want, assistant_parse($q)['category'], $q);
        }
        $this->assertNotSame('fitness', assistant_parse('car park')['category']);
    }

    public function test_a_travel_agent_question_lists_no_petrol_pumps(): void
    {
        $this->makeBusiness(['name' => 'Sample Travels', 'category' => 'transport']);
        $this->makeBusiness(['name' => 'Sample Petrol Pump', 'category' => 'transport']);
        $html = assistant_answer('travel agent', null)['html'];
        $this->assertStringContainsString('Sample Travels', $html);
        $this->assertStringNotContainsString('Sample Petrol Pump', $html);
    }

    public function test_map_data_goes_to_the_new_categories(): void
    {
        foreach ([[['shop' => 'car_repair'], 'vehicle'], [['shop' => 'tyres'], 'vehicle'], [['office' => 'estate_agent'], 'property'], [['shop' => 'copyshop'], 'printing'],
            [['craft' => 'photographer'], 'printing'], [['amenity' => 'events_venue'], 'hall'], [['shop' => 'travel_agency'], 'transport'], [['shop' => 'gift'], 'other']] as [$tags, $want]) {
            $this->assertSame($want, osm_category($tags), json_encode($tags));
        }
    }
}
