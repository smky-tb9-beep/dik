<?php
class PaidTest extends TestCase
{
    private function day(int $n): string { return date('Y-m-d', strtotime("$n days")); }
    private function says(string $text): callable { return function () use ($text) { return ['result' => ['response' => $text]]; }; }

    public function test_featured_leads_only_when_browsing_and_only_while_paid(): void
    {
        $this->makeBusiness(['name' => 'Alpha', 'category' => 'pharmacy']);
        $z = $this->makeBusiness(['name' => 'Zed', 'category' => 'pharmacy', 'featured_until' => $this->day(0)]);
        $top = function (?string $q, bool $paid) { return listing_search($q, 'pharmacy', 1, 20, null, null, [null, null], $paid)['items'][0]; };
        $this->assertSame(['Zed', 1], [$top(null, true)['name'], (int)$top(null, true)['sponsored']]); // the last paid day still counts
        $this->assertSame('Alpha', $top(null, false)['name']); // Lehar's order is never for sale
        $this->assertSame(0, (int)$top('Zed', true)['sponsored']); // a text search is not a paid place
        $near = listing_search(null, 'pharmacy', 1, 20, DIK_LAT, DIK_LNG, [null, null], true)['items'][0];
        $this->assertSame('Zed', $near['name']);
        listing_plan_update($z, ['featured_until' => $this->day(-1)]);
        $this->assertSame('Alpha', $top(null, true)['name']);
        $this->assertSame('Alpha', api_ask_structured('pharmacy', null)['cards'][0]['name']);
    }

    public function test_sponsor_and_promoted_posts(): void
    {
        $this->assertNull(home_sponsor());
        $this->makeBusiness(['name' => 'Ended', 'sponsor_until' => $this->day(-1)]);
        $hidden = $this->makeBusiness(['name' => 'Hidden', 'sponsor_until' => $this->day(5), 'status' => 'rejected']);
        $this->assertNull(home_sponsor());
        $id = $this->makeBusiness(['name' => 'Paying', 'sponsor_until' => $this->day(5)]);
        $this->assertSame(['Paying', true], [api_bootstrap_data(false)['sponsor']['name'], api_bootstrap_data(false)['sponsor']['sponsored']]);
        $this->assertSame([$hidden, $id], array_map('intval', array_column(admin_listings(['paid' => '1'])['items'], 'id')));

        $u = $this->makeUser();
        $job = ['title' => 'Old job', 'employer' => 'Shop', 'area' => 'City', 'description' => str_repeat('work ', 6), 'contact' => '0300-1234567', 'expires_at' => $this->day(5)];
        $first = job_create($u, $job);
        job_set_status(job_create($u, ['title' => 'New job'] + $job), 'approved');
        job_set_status($first, 'approved');
        $this->assertSame('New job', jobs_active()[0]['title']);
        post_promote('jobs', $first, $this->day(3));
        $this->assertSame(['Old job', 1], [jobs_active()[0]['title'], (int)jobs_active()[0]['sponsored']]);
        $n = notice_create($u, ['title' => 'Admissions open', 'body' => 'Class one to ten, apply now.', 'expires_at' => $this->day(5)]);
        notice_set_status($n, 'approved');
        post_promote('notices', $n, $this->day(3));
        $this->assertSame(1, (int)notices_active()[0]['sponsored']);
    }

    public function test_paid_until_dates(): void
    {
        $this->assertNull(paid_until(' '));
        $this->assertSame($this->day(30), paid_until($this->day(30)));
        foreach (['2026-02-31', 'tomorrow', $this->day(500)] as $bad) {
            try { paid_until($bad); $this->fail($bad); } catch (InvalidArgumentException $e) { $this->addToAssertionCount(1); }
        }
    }

    public function test_lehar_answers_from_owner_details_and_nothing_else(): void
    {
        $id = $this->makeBusiness(['name' => 'Rose Hotel', 'category' => 'hotel', 'phone' => '0300-1111111', 'other_names' => 'روز ہوٹل, rose',
            'facts' => "Single room Rs 2500\nBooking: 0311-2222222", 'lehar_until' => $this->day(1)]);
        $ask = function (string $q, string $reply, array $h = []) { return shop_answer($q, null, null, $h, $this->says($reply)); };
        $r = $ask('Rose Hotel room price', 'A single room is Rs 2,500.');
        $this->assertStringContainsString('2,500', $r['html']);
        $this->assertStringContainsString('data-biz-id="' . $id . '"', $r['html']);
        $this->assertNotNull($ask('روز ہوٹل کا کرایہ کتنا ہے', 'کمرہ 2500 روپے کا ہے۔'));
        $this->assertNotNull($ask('Rose Hotel booking', 'Book on 0311-2222222.'));
        $this->assertNotNull($ask('kitne ka hai', 'Rs 2500.', [['role' => 'user', 'content' => 'Rose Hotel room'], ['role' => 'assistant', 'content' => 'ok']]));
        $this->assertNull($ask('Rose Hotel room price', 'Only Rs 1,999.')); // invented price
        $this->assertNull($ask('Rose Hotel booking', 'Call 0333-9999999.')); // invented phone
        foreach (['Rose Hotel', 'Rose Hotel phone number', 'hotel price', 'primrose hill price'] as $q) $this->assertNull($ask($q, 'x'), $q);
        listing_plan_update($id, ['lehar_until' => $this->day(-1), 'facts' => 'Single room Rs 2500']);
        $this->assertNull($ask('Rose Hotel room price', 'Rs 2500.'));
    }

    public function test_lehar_introduces_any_listing_from_its_own_text(): void
    {
        $id = $this->makeBusiness(['name' => 'Rose Academy', 'category' => 'school', 'hours' => '8am-2pm', 'description' => "Rose Academy teaches class one to ten.\r\n \r\nروز اکیڈمی میں پہلی سے دسویں تک پڑھائی ہوتی ہے۔"]);
        $says = function (string $q) { $r = shop_intro($q, null, null); return $r ? $r['html'] : null; };
        $en = $says('tell me about Rose Academy');
        $this->assertStringContainsString('class one to ten', $en);
        $this->assertStringNotContainsString('روز اکیڈمی', $en);
        $this->assertStringContainsString('8am-2pm', $en);
        $this->assertStringContainsString('دسویں', $says('Rose Academy کے بارے میں بتائیں'));
        $this->assertStringContainsString('8am-2pm', $says('Rose Academy timings'));
        $this->assertStringContainsString('do not have prices', $says('Rose Academy fee for class 3'));
        $this->assertStringContainsString('class one to ten', assistant_answer('tell me about Rose Academy', null)['html']);
        foreach (['school', 'school fees', 'schools near Rose Academy'] as $q) $this->assertNull($says($q), $q);
        listing_plan_update($id, ['lehar_until' => $this->day(1), 'facts' => 'Fee Rs 2500']);
        $this->assertStringContainsString('Rs 2500', $says('Rose Academy fee')); // no AI answer: the owner's own words
        $this->makeBusiness(['name' => 'Rose Academy Girls Campus', 'category' => 'school', 'phone' => '0300-7777777']);
        $this->assertNull($says('Rose Academy')); // two branches: show the list
    }

    public function test_one_save_keeps_everything_or_nothing(): void
    {
        $id = $this->makeBusiness(['name' => 'Imported', 'area' => null, 'source' => 'overture', 'description' => "a\nb"]);
        $form = ['name' => 'Imported', 'area' => '', 'description' => "a\r\nb", 'featured_until' => $this->day(5)];
        listing_admin_save($id, $form);
        $this->assertSame([$this->day(5), 'overture'], [listing_get($id)['featured_until'], listing_get($id)['source']]);
        try { listing_admin_save($id, ['name' => 'Changed', 'featured_until' => 'soon'] + $form); $this->fail(); } catch (InvalidArgumentException $e) { $this->addToAssertionCount(1); }
        $this->assertSame('Imported', listing_get($id)['name']);
    }

    public function test_only_the_owner_edits_details_while_paid(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser('b@x.com');
        $id = $this->makeBusiness(['owner_id' => $owner, 'lehar_until' => $this->day(1)]);
        listing_facts_update($id, $owner, 'Open on Sunday');
        $this->assertSame('Open on Sunday', listing_get($id)['facts']);
        $unpaid = $this->makeBusiness(['owner_id' => $owner]);
        foreach ([[$id, $other], [$unpaid, $owner]] as [$b, $u]) {
            try { listing_facts_update($b, $u, 'x'); $this->fail(); } catch (InvalidArgumentException $e) { $this->addToAssertionCount(1); }
        }
    }

    public function test_photos_are_stored_shown_and_deleted(): void
    {
        $owner = $this->makeUser();
        $id = $this->makeBusiness(['owner_id' => $owner, 'source' => 'owner', 'featured_until' => $this->day(1)]);
        $up = function () {
            $tmp = tempnam(sys_get_temp_dir(), 'ph');
            copy(__DIR__ . '/fixtures/tiny.jpg', $tmp);
            return ['tmp_name' => $tmp, 'size' => filesize($tmp), 'error' => UPLOAD_ERR_OK];
        };
        listing_photo_add($id, $up());
        listing_photo_add($id, $up());
        [$a, $b] = listing_photos($id);
        $this->assertSame([APP_URL . "/photo.php?f=$a", APP_URL . "/photo.php?f=$b"], api_listing_format(listing_get($id))['photos']);
        listing_photo_delete($id + 1, $a); // another listing's photo
        $this->assertFileExists(PHOTO_DIR . "/$a");
        listing_photo_delete($id, $a);
        $this->assertFileDoesNotExist(PHOTO_DIR . "/$a");
        user_delete($owner, 'password1');
        $this->assertFileDoesNotExist(PHOTO_DIR . "/$b");
    }

    public function test_ai_description_is_checked(): void
    {
        $b = ['name' => 'Rose Hotel', 'category' => 'hotel', 'area' => 'Saddar', 'hours' => '24/7'];
        $this->assertStringContainsString('Saddar', ai_describe($b, $this->says("Rose Hotel is in Saddar.\n\nروز ہوٹل صدر میں ہے۔")));
        $this->expectException(InvalidArgumentException::class);
        ai_describe($b, $this->says('Serving since 1985.'));
    }

    public function test_demand_counts_questions_by_kind(): void
    {
        foreach (['pharmacy near me', 'Pharmacy near me', 'skin doctor', 'petrol price'] as $q) assistant_log($q, 'listings', true);
        $d = assistant_demand();
        $this->assertSame(2, $d['category']['pharmacy']);
        $this->assertSame(1, $d['category']['doctor']);
        $this->assertSame(1, array_sum($d['specialty']));
    }
}
