<?php
class ReviewMinorsTest extends TestCase
{
    private string $note = 'I have run this shop since 2015, next to the clock tower.';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (glob(CACHE_DIR . '/*.json') ?: [] as $f) unlink($f);
    }

    // M-1
    public function test_prayer_falls_back_to_yesterday_when_api_down(): void
    {
        $times = '{"data":{"timings":{"Fajr":"05:40","Sunrise":"07:01","Dhuhr":"12:07","Asr":"15:09","Maghrib":"17:13","Isha":"18:40 (PKT)"}}}';
        cached_json(prayer_url(date('d-m-Y', strtotime('-1 day'))), 86400, function () use ($times) { return $times; });
        $r = prayer_today('hanafi', function () { return null; });
        $this->assertSame('05:40', $r['Fajr']);
        $this->assertSame('18:40', $r['Isha']);
    }

    public function test_prayer_null_when_nothing_cached_and_api_down(): void
    {
        $this->assertNull(prayer_today('hanafi', function () { return null; }));
    }

    // M-2
    public function test_request_arrays_become_empty_strings(): void
    {
        $this->assertSame(['q' => '', 'category' => 'bank', 'page' => '2'], request_strings_only(['q' => ['x'], 'category' => 'bank', 'page' => '2']));
    }

    // M-4
    public function test_duplicate_message_hides_unapproved_names(): void
    {
        $pending = ['id' => 7, 'name' => 'Secret Pending Shop', 'status' => 'pending', 'owner_id' => 3];
        $this->assertStringNotContainsString('Secret Pending Shop', duplicate_phone_message($pending));
        $open = ['id' => 8, 'name' => 'Open Shop', 'status' => 'approved', 'owner_id' => null];
        $this->assertStringContainsString('Open Shop', duplicate_phone_message($open));
        $this->assertStringContainsString('claim.php?id=8', duplicate_phone_message($open));
        $this->assertStringNotContainsString('<script>', duplicate_phone_message(['name' => '<script>'] + $open));
    }

    // M-5
    public function test_php_size_limit_upload_says_too_large(): void
    {
        try {
            store_proof_photo(['name' => 'big.jpg', 'tmp_name' => '', 'size' => 0, 'error' => UPLOAD_ERR_INI_SIZE, 'type' => '']);
            $this->fail('accepted');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('too large', $e->getMessage());
        }
    }

    // M-6
    public function test_failed_insert_removes_stored_photo(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'up');
        copy(__DIR__ . '/fixtures/tiny.jpg', $tmp);
        $before = glob(PROOF_DIR . '/*') ?: [];
        try {
            // owner 999999 does not exist -> FK violation after the photo is stored
            listing_submit(['name' => 'X Shop', 'category' => 'bank', 'area' => 'City', 'phone' => '03001234567'],
                ['name' => 'a.jpg', 'tmp_name' => $tmp, 'size' => filesize($tmp), 'error' => UPLOAD_ERR_OK, 'type' => 'image/jpeg'], 999999);
            $this->fail('no exception');
        } catch (PDOException $e) {
            $this->assertSame($before, glob(PROOF_DIR . '/*') ?: []);
        }
    }

    public function test_submit_creates_pending_listing_with_photo(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'up');
        copy(__DIR__ . '/fixtures/tiny.jpg', $tmp);
        $id = listing_submit(['name' => 'Y Shop', 'category' => 'bank', 'area' => 'City', 'phone' => '03001234567'],
            ['name' => 'a.jpg', 'tmp_name' => $tmp, 'size' => filesize($tmp), 'error' => UPLOAD_ERR_OK, 'type' => 'image/jpeg'], $this->makeUser());
        $row = db()->query("SELECT * FROM businesses WHERE id = $id")->fetch();
        $this->assertSame('pending', $row['status']);
        $this->assertFileExists(PROOF_DIR . '/' . $row['proof_photo']);
    }

    // M-7
    public function test_osm_multi_phone_keeps_first_number(): void
    {
        $rows = osm_to_listings(['elements' => [['type' => 'node', 'id' => 1, 'lat' => 1, 'lon' => 1,
            'tags' => ['name' => 'Two Phones', 'amenity' => 'bank', 'phone' => '+92 966 712345;+92 300 1234567']]]]);
        $this->assertSame('+92 966 712345', $rows[0]['phone']);
    }

    // M-9
    public function test_cannot_approve_claim_on_rejected_business(): void
    {
        $b = $this->makeBusiness();
        $c = claim_create($b, $this->makeUser(), $this->note);
        listing_set_status($b, 'rejected');
        $this->expectException(InvalidArgumentException::class);
        claim_decide($c, true);
    }
}
