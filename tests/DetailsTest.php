<?php
/** Details for each type of business: what is accepted, how it is shown, and the directory's filters. */
class DetailsTest extends TestCase
{
    private function put(int $id, array $post, string $cat = 'doctor'): void
    {
        details_save($id, $cat, details_clean($cat, $post));
    }

    private function refused(string $cat, array $post): string
    {
        try {
            details_clean($cat, $post);
        } catch (FieldException $e) {
            return $e->field;
        }
        return 'accepted';
    }

    public function test_numbers_are_read_as_people_type_them_and_kept_in_limits(): void
    {
        foreach (['۱,۰۰۰' => '1000', '1,000' => '1000', ' 500 ' => '500', 'Rs 1,000' => '1000', '9999999' => '9999999'] as $in => $want) {
            $this->assertSame([$want], details_clean('doctor', ['d_fee' => $in])['fee'], $in);
        }
        foreach (['0', '10000000', '80-100', 'abc', '-5'] as $bad) $this->assertSame('d_fee', $this->refused('doctor', ['d_fee' => $bad]), $bad);
        $this->assertSame(['99999'], details_clean('hall', ['d_guests' => '99,999'])['guests']);
        foreach (['0', '100000'] as $bad) $this->assertSame('d_guests', $this->refused('hall', ['d_guests' => $bad]));
    }

    public function test_only_listed_choices_and_short_plain_text(): void
    {
        $this->assertSame('d_come', $this->refused('doctor', ['d_come' => 'fly']));
        $this->assertSame(['lady'], details_clean('doctor', ['d_also-lady' => '1', 'd_also-made_up' => '1'])['also']);
        $this->assertSame('d_classes', $this->refused('school', ['d_classes' => str_repeat('x', 101)]));
        $id = $this->makeBusiness(['category' => 'school']);
        $this->put($id, ['d_classes' => ' <b>x</b></details> '], 'school');
        $rows = details_rows(listing_get($id), details_for([$id])[$id]);
        $this->assertSame('<b>x</b></details>', $rows[0]['text']); // plain text; every page escapes it
        $this->assertSame('d_er_phone', $this->refused('hospital', ['d_er_phone' => '12']));
        $this->assertSame('d_admission', $this->refused('school', ['d_admission' => '2027-02-31']));
    }

    public function test_empty_form_saves_nothing_and_clears(): void
    {
        $id = $this->makeBusiness(['category' => 'doctor']);
        $this->put($id, []);
        $this->assertSame([], details_for([$id])[$id] ?? []);
        $this->put($id, ['d_fee' => '500', 'd_also-lady' => '1']);
        $this->assertSame(['also' => ['lady'], 'fee' => ['500']], details_for([$id])[$id]);
        $this->put($id, []);
        $this->assertSame([], details_for([$id])[$id] ?? []);
    }

    public function test_a_passed_admission_date_is_hidden(): void
    {
        $id = $this->makeBusiness(['category' => 'school']);
        foreach ([[date('Y-m-d'), 1], [date('Y-m-d', strtotime('-1 day')), 0]] as [$day, $n]) {
            db()->exec("DELETE FROM business_details");
            db()->prepare("INSERT INTO business_details VALUES (?, 'admission', ?)")->execute([$id, $day]);
            $this->assertCount($n, details_rows(listing_get($id), details_for([$id])[$id]), $day);
        }
    }

    public function test_changing_the_category_keeps_the_old_details_but_hides_them(): void
    {
        $id = $this->makeBusiness(['category' => 'pharmacy']);
        $this->put($id, ['d_services-open24' => '1', 'd_services-delivery' => '1'], 'pharmacy');
        db()->exec("UPDATE businesses SET category = 'grocery'");
        $this->assertSame(['Home delivery'], details_tags(listing_get($id), details_for([$id])[$id]));
        $this->put($id, ['d_services-repair' => '1'], 'grocery');
        db()->exec("UPDATE businesses SET category = 'pharmacy'");
        $this->assertSame(['Open 24 hours'], details_tags(listing_get($id), details_for([$id])[$id]));
    }

    public function test_tags_are_few_and_the_most_useful_first(): void
    {
        $id = $this->makeBusiness(['category' => 'doctor']);
        $this->put($id, ['d_specialty-child' => '1', 'd_specialty-general' => '1', 'd_fee' => '1000', 'd_come' => 'call', 'd_also-lady' => '1']);
        $this->assertSame(['Child doctor', 'General doctor', 'Rs 1,000', 'Call first'], details_tags(listing_get($id), details_for([$id])[$id]));
    }

    public function test_who_checked_and_when_it_is_old(): void
    {
        $b = ['checked_at' => date('Y-m-d 10:00:00', strtotime('-6 months')), 'checked_how' => 'phone'];
        $this->assertFalse(details_old($b));
        $this->assertStringStartsWith('Checked by phone on ', details_checked_line($b));
        $b['checked_at'] = date('Y-m-d 10:00:00', strtotime('-6 months -1 day'));
        $this->assertTrue(details_old($b));
        $this->assertSame('Checked over 6 months ago. Please call to confirm.', details_checked_line($b));
        $this->assertNull(details_checked_line(['checked_at' => null, 'checked_how' => null]));
        $this->assertStringStartsWith('Details by the owner', details_checked_line(['checked_at' => date('Y-m-d H:i:s'), 'checked_how' => 'owner']));
    }

    public function test_every_label_has_urdu(): void
    {
        $ur = require __DIR__ . '/../lang/ur.php';
        $missing = [];
        foreach (array_keys(DETAILS) as $cat) {
            foreach (details_fields($cat) as $k => $f) foreach (array_merge([$f['en']], $f['tag'] === null ? [] : [$f['tag']], $k === 'specialty' ? ['General doctor'] : array_values($f['en_options'])) as $l) if (!isset($ur[$l])) $missing[] = "$cat: $l";
        }
        $this->assertSame([], array_values(array_unique($missing)));
    }

    /* ---- Filters ---- */

    public function test_a_filter_appears_from_five_businesses_on(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->assertArrayNotHasKey('also', details_filters_available('doctor'));
            $this->put($this->makeBusiness(['name' => "Sample $i", 'category' => 'doctor']), ['d_also-lady' => '1']);
        }
        $this->assertSame(['lady' => 5], details_filters_available('doctor')['also']);
        db()->exec("UPDATE businesses SET status = 'rejected' LIMIT 1");
        $this->assertArrayNotHasKey('also', details_filters_available('doctor'));
    }

    public function test_filters_combine_and_pages_and_totals_follow(): void
    {
        for ($i = 0; $i < 7; $i++) $this->put($this->makeBusiness(['name' => "Van $i", 'category' => 'school']), ['d_for' => $i % 2 ? 'girls' : 'both', 'd_also-van' => '1'], 'school');
        $this->put($this->makeBusiness(['name' => 'Boys', 'category' => 'school']), ['d_for' => 'boys', 'd_also-van' => '1'], 'school');
        $this->put($this->makeBusiness(['name' => 'No van', 'category' => 'school']), ['d_for' => 'girls'], 'school');
        $this->makeBusiness(['name' => 'Unknown', 'category' => 'school']);
        $f = details_filters_from('school', ['f_for' => 'girls', 'f_also-van' => '1']);
        $this->assertSame([['for', 'girls'], ['also', 'van']], $f);
        $r = listing_search('', 'school', 2, 5, null, null, [null, null], false, $f); // "both" is for girls too
        $this->assertSame(7, $r['total']);
        $this->assertCount(2, $r['items']);
        $this->assertSame(1, listing_search('Van 3', 'school', 1, 5, null, null, [null, null], false, $f)['total']);
    }

    public function test_made_up_filters_are_ignored(): void
    {
        $this->assertSame([], details_filters_from('doctor', ['f_x' => '1', 'f_for' => 'girls', 'f_come' => 'fly', 'f_also-van' => '1', 'f_' => '1', 'f_fee' => '5']));
        $this->assertSame([], details_filters_from(null, ['f_also-lady' => '1']));
        $this->assertSame([['open', '1']], details_filters_from(null, ['f_open' => '1']));
    }

    public function test_featured_only_first_when_it_matches_and_near_me_works(): void
    {
        $day = date('Y-m-d', strtotime('+5 days'));
        $this->makeBusiness(['name' => 'Featured no', 'category' => 'doctor', 'featured_until' => $day]);
        $far = $this->makeBusiness(['name' => 'A far', 'category' => 'doctor', 'lat' => 31.9, 'lng' => 70.9]);
        $near = $this->makeBusiness(['name' => 'B near', 'category' => 'doctor', 'lat' => 31.83, 'lng' => 70.9]);
        $paid = $this->makeBusiness(['name' => 'C paid', 'category' => 'doctor', 'featured_until' => $day, 'lat' => 31.95, 'lng' => 70.9]);
        foreach ([$far, $near, $paid] as $id) $this->put($id, ['d_also-lady' => '1']);
        $r = listing_search('', 'doctor', 1, 20, 31.83, 70.9, [null, null], true, [['also', 'lady']]);
        $this->assertSame(['C paid', 'B near', 'A far'], array_column($r['items'], 'name'));
    }

    public function test_specialty_by_tick_or_by_name_and_the_tick_wins(): void
    {
        $tick = $this->makeBusiness(['name' => 'Sample One', 'category' => 'doctor']);
        $this->put($tick, ['d_specialty-skin' => '1']);
        $this->makeBusiness(['name' => 'Sample Skin Centre', 'category' => 'doctor']);
        $other = $this->makeBusiness(['name' => 'Skin and Hair', 'category' => 'doctor']);
        $this->put($other, ['d_specialty-child' => '1']);
        $names = array_column(listing_search('', 'doctor', 1, 20, null, null, [null, null], false, [['specialty', 'skin']])['items'], 'name');
        sort($names);
        $this->assertSame(['Sample One', 'Sample Skin Centre'], $names);
        $this->assertContains('Sample One', array_column(listing_search('skin doctor', null)['items'], 'name'));
    }

    public function test_open_now_counts_after_midnight_and_leaves_out_unknown_hours(): void
    {
        $late = $this->makeBusiness(['name' => 'Late', 'category' => 'restaurant', 'hours' => 'Mon-Sun 18:00-02:00']);
        $this->makeBusiness(['name' => 'Day', 'category' => 'restaurant', 'hours' => 'Mon-Sun 09:00-17:00']);
        $this->makeBusiness(['name' => 'Unknown', 'category' => 'restaurant']);
        $this->assertSame([$late], listing_open_ids('restaurant', strtotime('2026-12-28 01:00:00')));
        $this->assertSame([$late], listing_open_ids(null, strtotime('2026-12-28 18:00:00')));
    }

    public function test_form_keeps_what_was_typed_and_shows_the_error_at_its_box(): void
    {
        $saved = ['fee' => ['1000'], 'also' => ['lady']];
        $html = details_form('doctor', $saved);
        $this->assertStringContainsString('name="d_fee" inputmode="numeric" dir="ltr" maxlength="14" autocomplete="off" value="1000"', $html);
        $this->assertStringContainsString('name="d_also-lady" value="1" checked', $html);
        $post = ['details' => '1', 'd_fee' => 'about <800>'];
        $html = details_form('doctor', $saved, $post);
        $this->assertStringContainsString('value="about &lt;800&gt;"', $html);
        $this->assertStringNotContainsString('checked', $html); // unticked by the person, so it stays unticked
        try {
            details_clean('doctor', $post);
            $this->fail('accepted');
        } catch (FieldException $e) {
            $this->assertStringContainsString('data-field="d_fee"', form_error($e));
        }
    }

    public function test_only_the_boxes_of_the_chosen_category_are_on(): void
    {
        $html = details_form_all('school', ['classes' => ['Nursery to 10']], [], function (string $boxes): string { return $boxes; });
        $this->assertMatchesRegularExpression('/data-cats="school">.*Nursery to 10/s', $html);
        $this->assertSame(substr_count($html, 'data-cats=') - 1, substr_count($html, 'hidden disabled'));
        $this->assertStringContainsString('data-cats="grocery clothing mobile electronics hardware printing solar"', $html);
        $this->assertSame('', details_form('mosque', []));
    }
}
