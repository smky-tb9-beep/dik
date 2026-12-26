<?php
/** Jobs as advertisements: several posts, pictures, who sees what, and what the poster can do afterwards. */
class JobAdsTest extends TestCase
{
    // 32x24 test pictures
    private const JPG = '/9j/4AAQSkZJRgABAgAAAQABAAD//gAPTGF2YzYzLjEuMTAwAP/bAEMACAQEBAQEBQUFBQUFBgYGBgYGBgYGBgYGBgcHBwgICAcHBwYGBwcICAgICQkJCAgICAkJCgoKDAwLCw4ODhERFP/EAKYAAQEBAQEAAAAAAAAAAAAAAAcGBQABAQEAAQUBAAAAAAAAAAAAAAAHBgUEAgADCBAAAQIDBAYHBAsBAAAAAAAAAgMBBAUHAAYSExHDFIRFMiIhF0E0UrU3NRUIMSN2tIaBdSViUTYzEQABAwEFAwkEBgsBAAAAAAACAwEEBQAGERIHExSDIkaFw8REITIzMRUYQTYkNYJRYzQXdrWzgXQjYlNSN//AABEIABgAIAMBEgACEgADEgD/2gAMAwEAAhEDEQA/AIagVy1LwqTSOjE1gliKsKk54FBCMXAVDOGTWwsGlIDTOJYDzABVPqbMYmsvlu9liv2qnHpcjtlGu4lX5iJSDwjRcxKps7saznhlBnbyg+R85M+bDwHxfFqpdjvfB6y1vXtZ5+kt3KkhR4+etV3ZIwJiopnFpoRWU28okzx20gd4TaKiQOjmxUWzCGzUg+unN/pLsloqo5EZS0idyd3i3d3fS7u+Rpd3f6Xe3lReGb3qLKN0UEIqC0eOkmgiiEZJJJIBTTSTBjEAAAZhEBFmYRFmZmbBrZ3Y73wessz61Ro0KNdmLFRSjIIJzkUEEQFJFFJMYYgmmmDMAAAswiIszCzYM1umufN/pLslnmovDN71FuqLwze9RbxXdjvfB6y23Y73wessU6583+kuyW3XPm/0l2S2TQGpKMXNVLrTZX9xioUoiXRCiiQ7aEA7Z0OWNRlFYsU184MsDc0EljUwum7kf0h9u1PvxJ6HE2YqXXplXhghLfaHD8GXd8TVBT2Mp+Jhk8TxxJnbHxZ3exuv3vg9ZZDv1pRdzTu8cqq3fHc4t48FVKUCYjFgSIbk6pQ3Z+RHkb0xDFyZECEmSLZkKYSjXPm/0l2S2rRa+VNZZIVZMjMBhwaJKLJI0plgGMi00USUJdVJ2FjCGTZ9KjJAwYurS7uVU64numvtSKvWdVqVLTClSBjhIUYcSGi5XYXw5RyhdgZs3iROLfN38LVe9HdON1dovfrTe49/YcyVQaMtVwoySq2VBWqsumKwuTslHJcF5KijR+QkkmqoRCwgOJMzyjQznB0b2uyfeXsj2pD4v/x+t2b3z/DM8P0vJz/l32jai8M3vUWl9wfiU3hT3j6X9va/Rb/LD0eV+Plso3Y73wessR6o/EFvUP3z6P1n3f8ARv8AK236Pyv9Xq/d+dkfXPm/0l2SyTVLtY26D2Xw+NXJ9z8nQzOfp+Tm6/677WFReGb3qLBt0fhJ3dfa+rlDP9Mvbysvl5P/AF7P52Hbsd74PWWIpW+Y0v8AWb7PrG7eT8nb/YnD8/3fnbvrnzf6S7JY6uPcG/UREyy9F25YXxKXAscJFkvApukMcgpDmWzx64pGyyONhc0ibC7GGjSz2VaL/wCdS/TpP93O3oGv0248OnBJuyiSW9i5JET1HFQQ8pZZ74s3KxF3ZmJnZ2xa1nJ+w6B/QpfwELM699NOLxz5NGvNU0Z9VoCroTkkRnOENaQzZ0nXpabRVFGdHIqAKKEioBJmwmztYjon/qern7VT/wB6VS3/2Q==';
    private const WEBP = 'UklGRuIBAABXRUJQVlA4INYBAACQDQCdASogABgAPo02l0elIqIhN/VYAKARiWwAnTMccDeJ/h3+QHOGalds8kD5AvqX5af4DfsfEA50n+Z+05ugH879gD9SfYA/QD0mf2O+Df9Vf1g9mW7g/s34cnO8/4f9QxgALO0ewYK9w2fvVzE+MHO2FgAA/vyrcgeUDWlfaIRrfQ2jA8xxZsUrLBPOyO8r2Eb9bC/8nKFbI6w53O9OLGUqFPNiCY7cJXlbefpFurnMYQoTTXnFMYVy06xGlwOeVV+4sdL//P2/5Y5ycRCIcTvK27js9ifNaB3w8K0QwV3+72P08/Ju1TukwjNOCsLCW9h0v9JhGnRlNowxONhA/4v//2X9o4Gqv792N7muTi8EjsH4D/7i5ecd+IGaUsqRmwXtlnR2f/WpWUzcpt+K8yl4ittfyIq356TO9ZD6J/SIwbBgZGKtc12AlXOZj5OsX+ZBIBbo6Hb/rnwO+0IQyGKnOWOc6JREqa7JT+vBFI4CNDOMhnocCquG5wP05K+Qy/SYcoVrP/p+yqYXd2/w26ySaZioj3uio+P9cP+B8WofjUJCE/4z2bheWzlNOdvICRhnPnd+cZKv5jF7uieb//hr1gR1CZNxCmT5O3ay/7dn+AAAAA==';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (glob(PHOTO_DIR . '/*') ?: [] as $f) unlink($f);
    }

    private function day(int $n): string
    {
        return date('Y-m-d', strtotime(($n < 0 ? '' : '+') . "$n days"));
    }

    private function ad(array $over = []): array
    {
        return $over + ['kind' => 'private', 'employer' => 'Gomal Traders', 'area' => 'Saddar', 'job_time' => 'full', 'open_to' => 'any',
            'description' => 'Work in a cloth shop from ten to eight.', 'phone' => '03001234567', 'expires_at' => $this->day(10),
            'p1_name' => 'Salesman', 'p1_type' => 'sales', 'p1_seats' => '2', 'p1_education' => 'matric', 'p1_needs' => '', 'p1_pay' => '25,000 to 30,000'];
    }

    private function three(): array
    {
        return $this->ad(['kind' => 'government', 'employer' => 'Health Office', 'website' => 'health.example.com',
            'p1_name' => 'Staff nurse', 'p1_type' => 'medical', 'p3_name' => 'Data operator', 'p3_type' => 'office', 'p3_seats' => '4',
            'p7_name' => 'Driver', 'p7_type' => 'driver', 'p7_seats' => '6', 'p7_needs' => 'Valid licence']);
    }

    /** $_FILES['photos'] with these picture contents. */
    private function files(string ...$bytes): array
    {
        $f = ['name' => [], 'error' => [], 'tmp_name' => [], 'size' => []];
        foreach ($bytes as $b) {
            $tmp = tempnam(sys_get_temp_dir(), 'job');
            file_put_contents($tmp, $b);
            $f['name'][] = 'a.jpg'; $f['error'][] = UPLOAD_ERR_OK; $f['tmp_name'][] = $tmp; $f['size'][] = strlen($b);
        }
        return $f;
    }

    private function jpg(): string
    {
        return base64_decode(self::JPG);
    }

    private function refused(string $field, callable $do): void
    {
        try {
            $do();
        } catch (InvalidArgumentException $e) {
            $this->assertSame($field, $e instanceof FieldException ? $e->field : '');
            return;
        }
        $this->fail("accepted, expected an error on '$field'");
    }

    private function live(int $user, array $d, array $files = []): int
    {
        $id = job_create($user, $d, $files);
        job_set_status($id, 'approved');
        return $id;
    }

    private function onDisk(): int
    {
        return count(glob(PHOTO_DIR . '/*') ?: []);
    }

    public function test_one_advertisement_holds_several_posts(): void
    {
        $id = job_create($this->makeUser(), $this->three());
        $j = job_get($id);
        $this->assertSame('Staff nurse, Data operator and Driver', $j['title']);
        $this->assertSame([2, 4, 6], array_map('intval', array_column($j['posts'], 'seats')));
        $this->assertSame('https://health.example.com', $j['website']);
        $this->assertSame('0300-1234567', $j['contact']);
        $this->assertSame('A, B, C and 2 more', job_title(['A', 'B', 'C', 'D', 'E']));
        $this->assertSame('A, B, C and 1 more', job_title(['A', 'B', 'C', 'D']));
    }

    public function test_every_rule_names_its_field(): void
    {
        $u = $this->makeUser();
        $bad = [['kind', ['kind' => 'x']], ['employer', ['employer' => ' ']], ['area', ['area' => '']], ['p1_name', ['p1_name' => 'x']], ['p1_type', ['p1_type' => 'x']],
            ['p1_seats', ['p1_seats' => '0']], ['p1_seats', ['p1_seats' => '1e3']], ['p1_education', ['p1_education' => 'x']], ['p1_pay', ['p1_pay' => str_repeat('9', 61)]],
            ['p2_type', ['p2_name' => 'Cook']], ['job_time', ['job_time' => 'x']], ['open_to', ['open_to' => 'x']], ['description', ['description' => 'short']],
            ['phone', ['phone' => '12']], ['phone', ['phone' => '']], ['whatsapp', ['whatsapp' => '0966-123456']], ['website', ['website' => 'javascript:alert(1)']],
            ['website', ['website' => 'ftp://a.example.com']], ['website', ['website' => 'nothing']], ['website', ['kind' => 'government']], ['expires_at', ['expires_at' => $this->day(61)]],
            ['business_id', ['kind' => 'shop', 'business_id' => '1']]];
        foreach ($bad as [$field, $over]) $this->refused($field, function () use ($u, $over) { job_create($u, $this->ad($over)); });
        $this->refused('posts', function () use ($u) { job_create($u, ['posts' => []] + $this->ad()); });
        $this->refused('posts', function () use ($u) { job_create($u, ['posts' => array_fill(0, 21, ['name' => 'Cook', 'type' => 'cook'])] + $this->ad()); });
        $this->assertSame(0, (int)db()->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    }

    public function test_posts_from_the_app_as_a_list_or_json(): void
    {
        $u = $this->makeUser();
        $d = array_filter($this->ad(), function ($k) { return strpos($k, 'p1_') !== 0; }, ARRAY_FILTER_USE_KEY);
        $posts = [['name' => 'Cook', 'type' => 'cook', 'seats' => 3], ['name' => 'Waiter', 'type' => 'cook', 'needs' => ['x']]];
        foreach ([$posts, json_encode($posts)] as $p) $this->assertSame('Cook and Waiter', job_get(job_create($u, ['posts' => $p] + $d))['title']);
    }

    public function test_shop_label_only_for_the_owners_approved_shop(): void
    {
        $u = $this->makeUser();
        $shop = $this->makeBusiness(['owner_id' => $u, 'name' => 'Gomal Cloth']);
        $other = $this->makeBusiness(['name' => 'Not mine']);
        $this->refused('business_id', function () use ($u, $other) { job_create($u, $this->ad(['kind' => 'shop', 'business_id' => (string)$other])); });
        $id = $this->live($u, $this->ad(['kind' => 'shop', 'business_id' => (string)$shop, 'employer' => 'Fake name']));
        $this->assertSame(['Gomal Cloth', $shop], [jobs_active()[0]['employer'], jobs_active()[0]['shop_id']]);
        db()->exec("UPDATE businesses SET status = 'rejected' WHERE id = $shop");
        $this->assertNull(job_get($id)['shop_id']);
    }

    public function test_search_filters_and_tabs(): void
    {
        $u = $this->makeUser();
        $this->live($u, $this->three());
        $this->live($u, $this->ad(['job_time' => 'part', 'area' => 'Cantt', 'expires_at' => $this->day(3)]));
        job_create($u, $this->ad(['p1_name' => 'Hidden driver', 'p1_type' => 'driver']));
        $n = function (array $f): int { return count(jobs_search($f)['items']); };
        $this->assertSame([2, 1, 1, 0, 1], [$n([]), $n(['type' => 'driver']), $n(['q' => 'driver saddar']), $n(['q' => 'driver cantt']), $n(['q' => 'licence'])]);
        $this->assertSame([1, 1, 1, 1, 1], [$n(['area' => 'Cantt']), $n(['time' => 'part']), $n(['tab' => 'government']), $n(['tab' => 'private']), $n(['tab' => 'closing'])]);
        $this->assertSame([2, 0], [$n(['type' => "x' OR 1"]), $n(['q' => '%'])]);
        $this->assertSame(['all' => 2, 'government' => 1, 'private' => 1, 'closing' => 1], jobs_search(['tab' => 'closing'])['counts']);
        $this->assertCount(1, jobs_search([], 2, 1)['items']);
        $this->assertSame(['Cantt', 'Saddar'], job_areas());
    }

    public function test_pictures_are_limited_checked_and_shown_only_while_live(): void
    {
        $u = $this->makeUser();
        $jpg = $this->jpg();
        $this->refused('photos', function () use ($u, $jpg) { job_create($u, $this->ad(), $this->files($jpg, $jpg, $jpg, $jpg)); });
        $this->refused('photos', function () use ($u, $jpg) { job_create($u, $this->ad(), $this->files($jpg, 'not a picture')); });
        $this->assertSame(0, $this->onDisk(), 'pictures of a refused job are deleted');
        $id = job_create($u, $this->ad(['description' => '', 'kind' => 'government']), $this->files($jpg, base64_decode(self::WEBP)));
        $f = job_get($id)['photos'][0];
        $me = ['id' => $u, 'is_admin' => 0];
        $see = function () use ($f, $me): array { return [job_photo_allowed($f, null), job_photo_allowed($f, ['id' => 999, 'is_admin' => 0]), job_photo_allowed($f, $me), job_photo_allowed($f, ['id' => 999, 'is_admin' => 1])]; };
        $this->assertSame([false, false, true, true], $see());
        job_set_status($id, 'approved');
        $this->assertSame([true, true, true, true], $see());
        job_fill($id, $u);
        $this->assertSame([false, false, true, true], $see());
        $this->assertFalse(job_photo_allowed('x', null));
    }

    public function test_correcting_keeps_drops_and_replaces_pictures(): void
    {
        $u = $this->makeUser();
        $id = job_create($u, $this->ad(), $this->files($this->jpg(), $this->jpg()));
        [$a, $b] = job_get($id)['photos'];
        $this->refused('p1_name', function () use ($id, $u, $a) { job_resend($id, $u, $this->ad(['p1_name' => '', 'drop_' . substr($a, 0, 32) => '1'])); });
        $this->assertSame([$a, $b], job_get($id)['photos'], 'a failed save changes nothing');
        job_resend($id, $u, $this->ad(['drop_' . substr($a, 0, 32) => '1']), $this->files($this->jpg()));
        $now = job_get($id)['photos'];
        $this->assertSame([2, $b, 2], [count($now), $now[0], $this->onDisk()]);
        job_resend($id, $u, $this->ad(['drop' => implode(',', $now)]));
        $this->assertSame([[], 0], [job_get($id)['photos'], $this->onDisk()]);
    }

    public function test_place_and_notes_are_removed_from_pictures_but_not_the_rotation(): void
    {
        $gps = "Exif\0\0II*\0\x08\0\0\0\x02\0\x12\x01\x03\0\x01\0\0\0\x06\0\0\0\x25\x88\x04\0\x01\0\0\0\x26\0\0\0\0\0\0\0SECRETPLACE";
        $jpg = $this->jpg();
        $seg = function (string $m, string $d): string { return "\xFF$m" . pack('n', strlen($d) + 2) . $d; };
        $dirty = substr($jpg, 0, 2) . $seg("\xE1", $gps) . $seg("\xE1", "http://ns.adobe.com/xap/1.0/\0SECRETPLACE") . $seg("\xFE", 'SECRETPLACE') . substr($jpg, 2) . "\xFF\xD8SECRETPLACE";
        $webp = base64_decode(self::WEBP);
        $riff = function (string $chunks): string { return 'RIFF' . pack('V', strlen($chunks) + 4) . 'WEBP' . $chunks; };
        $dirtyWebp = $riff('VP8X' . pack('V', 10) . "\x08\0\0\0" . "\x1F\0\0" . "\x17\0\0" . substr($webp, 12) . 'EXIF' . pack('V', 11) . "SECRETPLACE\0");
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $chunk = function (string $t, string $d): string { return pack('N', strlen($d)) . $t . $d . pack('N', crc32($t . $d)); };
        $dirtyPng = substr($png, 0, 33) . $chunk('eXIf', 'SECRETPLACE') . $chunk('tEXt', "Comment\0SECRETPLACE") . substr($png, 33) . 'SECRETPLACE';
        $u = $this->makeUser();
        $files = job_get(job_create($u, $this->ad(), $this->files($dirty, $dirtyWebp, $dirtyPng)))['photos'];
        foreach ($files as $i => $f) {
            $out = file_get_contents(PHOTO_DIR . "/$f");
            $this->assertStringNotContainsString('SECRETPLACE', $out);
            $this->assertSame($i === 2 ? [1, 1] : [32, 24], array_slice(getimagesizefromstring($out), 0, 2));
        }
        $this->assertSame($png, $out);
        $clean = file_get_contents(PHOTO_DIR . "/$files[0]");
        if (function_exists('exif_read_data')) $this->assertSame(6, exif_read_data('data://image/jpeg;base64,' . base64_encode($clean))['Orientation']);
        $scan = strpos($jpg, "\xFF\xDA");
        $this->assertSame(substr($jpg, $scan), substr($clean, strpos($clean, "\xFF\xDA")), 'the picture itself is untouched');
    }

    public function test_fill_extend_and_post_again(): void
    {
        $u = $this->makeUser();
        $id = $this->live($u, $this->ad(), $this->files($this->jpg()));
        $this->refused('', function () use ($id) { job_fill($id, 999); });
        $this->refused('expires_at', function () use ($id, $u) { job_extend($id, $u, $this->day(10)); });
        $this->refused('expires_at', function () use ($id, $u) { job_extend($id, $u, $this->day(61)); });
        job_extend($id, $u, $this->day(40));
        $this->assertSame([$this->day(40), 'approved'], [job_get($id)['expires_at'], job_get($id)['status']]);
        $this->assertFalse(job_closed(job_get($id)));
        job_fill($id, $u);
        $this->assertSame([], jobs_active());
        $this->assertTrue(job_closed(job_get($id)));
        $this->refused('', function () use ($id, $u) { job_extend($id, $u, $this->day(50)); });
        $this->refused('', function () use ($id) { job_set_status($id, 'approved'); });
        $this->refused('', function () use ($id) { job_create($this->makeUser('b@x.com'), $this->ad(), [], $id); });
        $new = job_create($u, $this->ad(), [], $id);
        $this->assertSame('pending', job_get($new)['status']);
        $this->assertNotSame(job_get($id)['photos'], job_get($new)['photos']);
        $this->assertSame([1, 2], [count(job_get($new)['photos']), $this->onDisk()]);
    }

    public function test_app_1_2_can_still_post_and_correct(): void
    {
        $u = $this->makeUser();
        $old = ['title' => 'Salesman needed', 'employer' => 'Gomal', 'area' => 'Saddar', 'description' => 'Selling cloth, ten to eight.', 'contact' => 'Come to the shop', 'expires_at' => $this->day(5)];
        $id = job_create($u, $old);
        $this->assertSame(['text' => 'Come to the shop'], job_apply(job_get($id)));
        job_resend($id, $u, ['contact' => '03001234567'] + $old);
        $this->assertSame(['phone' => '0300-1234567'], job_apply(job_get($id)));
        $one = job_create($u, $this->ad(['website' => 'https://a.example.com']));
        job_resend($one, $u, ['title' => 'Senior salesman', 'contact' => '0300-1234567'] + $old);
        $j = job_get($one);
        $this->assertSame(['Senior salesman', 'sales', '25,000 to 30,000', 'https://a.example.com'], [$j['title'], $j['posts'][0]['type'], $j['posts'][0]['pay'], $j['website']]);
        $many = job_create($u, $this->three());
        $this->refused('', function () use ($many, $u, $old) { job_resend($many, $u, $old); });
        $this->assertCount(3, job_get($many)['posts']);
        $shown = api_job_format(job_get($id));
        foreach (['title', 'employer', 'area', 'description', 'contact', 'expires_at', 'created_at', 'sponsored'] as $k) $this->assertArrayHasKey($k, $shown);
    }

    public function test_admin_is_warned_about_money_and_unproven_offices(): void
    {
        $u = $this->makeUser();
        $w = function (array $over, bool $admin = false) use ($u): int { return count(job_warnings(job_get(job_create($u, $this->ad($over))), $admin)); };
        $this->assertSame([0, 1, 1, 1, 2, 1], [$w([]), $w(['description' => 'Send a fee of Rs 500 first please.']), $w(['description' => 'درخواست کے ساتھ فیس جمع کرائیں۔']), $w(['p1_needs' => 'Advance needed']),
            $w(['kind' => 'government', 'website' => 'a.example.com', 'description' => 'Registration charges apply here.']), $w(['kind' => 'government', 'website' => 'a.example.com', 'description' => 'Fees Rs 500 by bank slip.'], true)]);
        $this->assertSame(0, $w(['description' => 'Coffee shop work, advanced English.']));
    }

    public function test_deleting_the_account_deletes_pictures(): void
    {
        $u = $this->makeUser();
        job_create($u, $this->ad(), $this->files($this->jpg()));
        user_delete($u, 'password1');
        $this->assertSame([0, 0, 0], [$this->onDisk(), (int)db()->query('SELECT COUNT(*) FROM job_posts')->fetchColumn(), (int)db()->query('SELECT COUNT(*) FROM job_photos')->fetchColumn()]);
    }

    public function test_database_change_gives_old_jobs_one_post_and_can_run_twice(): void
    {
        $u = $this->makeUser();
        db()->exec("INSERT INTO jobs (user_id, title, employer, area, description, contact, expires_at, status) VALUES ($u, 'Old job', 'E', 'A', 'D', 'Visit us', '" . $this->day(5) . "', 'approved')");
        $this->live($u, $this->three());
        preg_match('/^INSERT INTO job_posts .*;$/m', file_get_contents(__DIR__ . '/../schema.sql'), $m);
        db()->exec($m[0]);
        db()->exec($m[0]);
        $this->assertSame([1, 3], array_map('intval', db()->query('SELECT COUNT(*) FROM job_posts GROUP BY job_id ORDER BY job_id')->fetchAll(PDO::FETCH_COLUMN)));
        $this->assertCount(1, jobs_search(['q' => 'old job'])['items']);
    }

    public function test_lehar_gives_the_app_jobs_it_can_open(): void
    {
        $u = $this->makeUser();
        $id = $this->live($u, $this->ad());
        $this->assertSame([$id], array_column(api_ask_structured('latest jobs', null)['jobs'], 'id'));
        job_fill($id, $u);
        $this->assertSame([], api_ask_structured('latest jobs', null)['jobs']);
    }

    public function test_lehar_finds_jobs_by_work_and_area(): void
    {
        $u = $this->makeUser();
        $this->live($u, $this->three());
        $this->live($u, $this->ad(['area' => 'Cantt Road']));
        $first = function (string $q, string $terms = ''): array { [$l, $hit] = jobs_for_question($q, $terms); return [count($l), $l[0]['area'], $hit]; };
        $this->assertSame([1, 'Saddar', true], $first('driver job in saddar'));
        $this->assertSame([1, 'Saddar', true], $first('ڈرائیور کی نوکری'));
        $this->assertSame([1, 'Saddar', true], $first('sarkari naukri'));
        $this->assertSame([1, 'Cantt Road', true], $first('jobs in cantt'));
        $this->assertSame([2, 'Cantt Road', false], $first('teacher job'));
        $this->assertSame([2, 'Cantt Road', null], $first('latest jobs', 'latest'));
        $this->assertSame([1, 'Saddar', true], $first('job health office', 'health'));
    }
}
