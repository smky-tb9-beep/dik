<?php
class AddBusinessTest extends TestCase
{
    private function upload(string $fixture, ?int $size = null, int $error = UPLOAD_ERR_OK): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'up');
        copy(__DIR__ . "/fixtures/$fixture", $tmp);
        return ['name' => $fixture, 'tmp_name' => $tmp, 'size' => $size ?? filesize($tmp), 'error' => $error, 'type' => 'image/jpeg'];
    }

    private function data(array $over = []): array
    {
        return $over + ['name' => 'Gomal Medical Store', 'category' => 'pharmacy', 'area' => 'Topanwala', 'phone' => '0300-1234567'];
    }

    public function test_rejects_non_image(): void
    {
        $this->expectException(InvalidArgumentException::class);
        store_proof_photo($this->upload('fake.jpg'));
    }

    public function test_rejects_oversize(): void
    {
        $this->expectException(InvalidArgumentException::class);
        store_proof_photo($this->upload('tiny.jpg', 6 * 1024 * 1024));
    }

    public function test_rejects_missing_upload(): void
    {
        $this->expectException(InvalidArgumentException::class);
        store_proof_photo(['name' => '', 'tmp_name' => '', 'size' => 0, 'error' => UPLOAD_ERR_NO_FILE, 'type' => '']);
    }

    public function test_accepts_jpeg_outside_public(): void
    {
        $name = store_proof_photo($this->upload('tiny.jpg'));
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.jpg$/', $name);
        $this->assertFileExists(PROOF_DIR . "/$name");
        $this->assertStringNotContainsString('public', realpath(PROOF_DIR));
    }

    public function test_create_is_pending(): void
    {
        $uid = $this->makeUser();
        $id = listing_create($this->data(), $uid, 'abc.jpg');
        $row = db()->query("SELECT * FROM businesses WHERE id = $id")->fetch();
        $this->assertSame('pending', $row['status']);
        $this->assertSame('owner', $row['source']);
        $this->assertSame($uid, $row['owner_id']);
        $this->assertSame('03001234567', $row['phone_norm']);
        $this->assertSame(0, listing_search('Gomal', null)['total']);
    }

    public function test_find_by_phone_matches_normalized(): void
    {
        $this->makeBusiness(['name' => 'Existing', 'phone' => '0300-1234567', 'phone_norm' => '03001234567']);
        $this->assertSame('Existing', listing_find_by_phone(normalize_phone('+923001234567'))['name']);
        $this->makeBusiness(['name' => 'Rejected', 'phone_norm' => '03119999999', 'status' => 'rejected']);
        $this->assertNull(listing_find_by_phone('03119999999'));
    }

    public function test_invalid_category_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        listing_create($this->data(['category' => 'weapons']), $this->makeUser(), 'abc.jpg');
    }

    public function test_missing_phone_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        listing_create($this->data(['phone' => '12']), $this->makeUser(), 'abc.jpg');
    }
}
