<?php
/** Submenus of the app's module screens: what is under each item, and how many. */
class ModulesTest extends TestCase
{
    private function food(string $name, array $food = [], string $cat = 'restaurant'): int
    {
        $id = $this->makeBusiness(['name' => $name, 'category' => $cat]);
        $d = [];
        foreach ($food as $f) $d["d_food-$f"] = '1';
        if ($d) details_save($id, $cat, details_clean($cat, $d));
        return $id;
    }

    private function names(string $cat, string $sub): array
    {
        $n = array_column(listing_search(null, $cat, 1, 50, null, null, [null, null], true, submenu_filter($cat, $sub))['items'], 'name');
        sort($n);
        return $n;
    }

    public function test_the_name_decides_only_when_no_type_is_entered(): void
    {
        $this->food('BBQ Night Corner');
        $this->food('BBQ House', ['chinese']);
        $this->food('Sample Beef Pulao');
        $this->food('Sample Sohan Halwa');
        $this->food('Quiet Place');
        $this->food('BBQ Tools Shop', [], 'hardware');
        $this->assertSame(['BBQ Night Corner'], $this->names('restaurant', 'bbq'));
        $this->assertSame(['BBQ House'], $this->names('restaurant', 'chinese'));
        $this->assertSame(['Sample Beef Pulao'], $this->names('restaurant', 'pakistani'));
        $this->assertSame(['Sample Sohan Halwa'], $this->names('restaurant', 'bakery'));
        $this->assertCount(5, listing_search(null, 'restaurant', 1, 50, null, null, [null, null], true, submenu_filter('restaurant', ''))['items']);
    }

    public function test_counts_equal_the_lists_and_empty_ones_are_left_out(): void
    {
        $this->food('BBQ One');
        $this->food('Pizza and BBQ');
        $this->food('Sample Tea House');
        $hidden = $this->food('BBQ Hidden');
        db()->exec("UPDATE businesses SET status = 'pending' WHERE id = $hidden");
        $sub = submenu_for('restaurant');
        $this->assertSame(['bbq' => 2, 'fast' => 1, 'tea' => 1], array_column($sub, 'count', 'value'));
        foreach ($sub as $s) $this->assertCount($s['count'], $this->names('restaurant', $s['value']), $s['value']);
    }

    public function test_schools_and_doctors(): void
    {
        foreach (['Both School' => 'both', 'Girls School A' => 'girls', 'Boys School A' => 'boys'] as $name => $for) {
            details_save($this->makeBusiness(['name' => $name, 'category' => 'school']), 'school', details_clean('school', ['d_for' => $for]));
        }
        $this->makeBusiness(['name' => 'Govt Girls High School', 'category' => 'school']);
        $this->assertSame(['Both School', 'Girls School A', 'Govt Girls High School'], $this->names('school', 'girls'));
        $this->assertSame(['boys' => 2, 'girls' => 3], array_column(submenu_for('school'), 'count', 'value'));
        $this->makeBusiness(['name' => 'Dr Sample', 'category' => 'doctor', 'description' => 'Child specialist']);
        $this->makeBusiness(['name' => 'Child Hospital', 'category' => 'hospital', 'description' => 'Child specialist']);
        $this->assertSame(['Dr Sample'], $this->names('doctor', 'child'));
        $this->assertSame(['child' => 1], array_column(submenu_for('doctor'), 'count', 'value'));
    }

    public function test_other_types_and_unknown_items_change_nothing(): void
    {
        $this->food('BBQ One');
        $this->assertSame([], submenu_for('bank'));
        $this->assertSame([], submenu_for(null));
        $this->assertSame([], submenu_filter('restaurant', 'sushi'));
        $this->assertSame([], submenu_filter('restaurant', 'both'));
        $this->assertSame([], submenu_filter(null, 'bbq'));
    }

    public function test_a_guess_is_not_shown_on_the_business(): void
    {
        $b = api_listing_format(listing_get($this->food('BBQ Night Corner')));
        unset($b['name'], $b['slug']);
        $this->assertStringNotContainsStringIgnoringCase('bbq', json_encode($b));
    }

    public function test_notices_count_types_and_combine_filters(): void
    {
        $u = $this->makeUser();
        foreach ([['cut', '+1 day'], ['cut', '+5 days'], ['event', '+1 day']] as $i => [$type, $when]) {
            $id = notice_create($u, ['type' => $type, 'title' => "Sample $i", 'body' => 'Line repair work in this area.', 'area' => 'Saddar', 'place' => 'Town Hall',
                'starts_at' => date('Y-m-d\TH:i', strtotime($when)), 'ends_at' => date('Y-m-d\TH:i', strtotime("$when +2 hours")),
                'expires_at' => date('Y-m-d', strtotime('+7 days')), 'source' => 'Power office letter', 'phone' => '03001234567']);
            notice_set_status($id, 'approved');
            if ($i === 1) notice_mark($id, true, false);
        }
        $r = notices_search(['type' => 'cut']);
        $this->assertSame(['cut' => 2, 'event' => 1], $r['types']);
        $this->assertSame(2, $r['total']);
        $this->assertSame(['Sample 0'], array_column(notices_search(['type' => 'cut', 'soon' => '1'])['items'], 'title'));
        $this->assertSame(['Sample 1'], array_column(notices_search(['type' => 'cut', 'official' => '1'])['items'], 'title'));
        $this->assertSame(2, notices_search(['soon' => '1'])['total']);
    }
}
