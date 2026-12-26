<?php
/** Notices with a type, time, place and pictures: who can do what, and when a notice is live. */
class NoticeBoardTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (glob(PHOTO_DIR . '/*') ?: [] as $f) unlink($f);
    }

    private function time(string $when): string
    {
        return date('Y-m-d\TH:i', strtotime($when));
    }

    private function n(string $type, array $over = []): array
    {
        return $over + ['type' => $type, 'title' => 'Sample notice', 'body' => 'Line repair work in this area.', 'area' => 'Saddar, Cantt', 'place' => 'Town Hall', 'lost' => 'lost',
            'starts_at' => $this->time('+1 day'), 'ends_at' => $this->time('+1 day +5 hours'), 'expires_at' => date('Y-m-d', strtotime('+7 days')), 'source' => 'Power office letter', 'phone' => '03001234567'];
    }

    private function files(int $n): array
    {
        $f = ['name' => [], 'error' => [], 'tmp_name' => [], 'size' => []];
        for ($i = 0; $i < $n; $i++) {
            $tmp = tempnam(sys_get_temp_dir(), 'ntc');
            file_put_contents($tmp, base64_decode(self::PNG));
            $f['name'][] = 'a.png'; $f['error'][] = UPLOAD_ERR_OK; $f['tmp_name'][] = $tmp; $f['size'][] = filesize($tmp);
        }
        return $f;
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

    private function live(int $u, array $d, array $files = []): int
    {
        $id = notice_create($u, $d, $files);
        notice_set_status($id, 'approved');
        return $id;
    }

    private function onDisk(): int
    {
        return count(glob(PHOTO_DIR . '/*') ?: []);
    }

    public function test_every_type_saves_only_its_own_fields(): void
    {
        $u = $this->makeUser();
        $want = ['cut' => ['starts_at', 'ends_at', 'source'], 'road' => ['starts_at', 'ends_at', 'source'], 'office' => ['starts_at', 'source'], 'event' => ['place', 'starts_at', 'ends_at'],
            'lost' => ['lost'], 'death' => ['place', 'starts_at'], 'other' => []];
        $this->assertSame(array_keys($want), array_keys(notice_types()));
        foreach ($want as $type => $has) {
            $n = notice_get(notice_create($u, $this->n($type)));
            foreach (['lost', 'place', 'starts_at', 'ends_at', 'source'] as $k) $this->assertSame(in_array($k, $has, true), $n[$k] !== null, "$type $k");
            $end = in_array('ends_at', $has, true) || $type === 'death' ? '+1 day' : '+7 days';
            if ($type !== 'death') $end = $n['ends_at'] ?? date('Y-m-d', strtotime('+7 days'));
            $this->assertSame(substr($type === 'death' ? date('Y-m-d', strtotime($end)) : $end, 0, 10), $n['expires_at'], $type);
            $this->assertSame('0300-1234567', $n['phone']);
        }
    }

    public function test_what_each_type_must_have(): void
    {
        $u = $this->makeUser();
        foreach ([
            ['type', 'nonsense', []], ['title', 'other', ['title' => 'Hi']], ['body', 'other', ['body' => 'short']], ['area', 'other', ['area' => '']], ['lost', 'lost', ['lost' => '']], ['place', 'event', ['place' => '']],
            ['starts_at', 'cut', ['starts_at' => '']], ['ends_at', 'road', ['ends_at' => '']], ['ends_at', 'cut', ['ends_at' => $this->time('+1 hour')]], ['ends_at', 'cut', ['starts_at' => $this->time('-3 hours'), 'ends_at' => $this->time('-1 hour')]],
            ['starts_at', 'death', ['starts_at' => $this->time('-1 day')]], ['starts_at', 'event', ['starts_at' => '2026-02-31T10:00', 'ends_at' => '']], ['starts_at', 'death', ['starts_at' => "soon"]],
            ['ends_at', 'road', ['ends_at' => $this->time('+61 days')]], ['expires_at', 'lost', ['expires_at' => date('Y-m-d', strtotime('+61 days'))]],
            ['source', 'cut', ['source' => '']], ['source', 'road', ['source' => ' ']], ['source', 'office', ['source' => '']], ['phone', 'lost', ['phone' => '']], ['phone', 'other', ['phone' => '12']], ['whatsapp', 'other', ['whatsapp' => '0966123456']],
        ] as [$field, $type, $over]) $this->refused($field, function () use ($u, $type, $over) { notice_create($u, $this->n($type, $over)); });
        $this->assertSame(0, (int)db()->query('SELECT COUNT(*) FROM notices')->fetchColumn());
        notice_create($u, $this->n('cut', ['source' => '']), $this->files(1)); // a picture is proof too
        notice_create($u, $this->n('cut', ['starts_at' => $this->time('-1 hour'), 'ends_at' => $this->time('+1 hour')])); // it has already started
        notice_create($u, $this->n('other', ['phone' => '']));
        $this->assertSame(3, (int)db()->query('SELECT COUNT(*) FROM notices')->fetchColumn());
    }

    public function test_a_notice_ends_at_its_minute(): void
    {
        $u = $this->makeUser();
        $id = $this->live($u, $this->n('cut', ['starts_at' => $this->time('-2 hours'), 'ends_at' => $this->time('+2 hours')]), $this->files(1));
        $file = notice_get($id)['photos'][0];
        $this->assertCount(1, notices_active());
        $this->assertTrue(notice_photo_allowed($file, null));
        db()->prepare('UPDATE notices SET starts_at = ?, ends_at = ?, expires_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s', time() - 90), date('Y-m-d H:i:s', time() - 30), date('Y-m-d'), $id]);
        $this->assertSame([], notices_active());
        $this->assertSame([], notice_areas());
        $this->assertFalse(notice_photo_allowed($file, null));
        $this->assertTrue(notice_closed(notice_get($id)));
        $this->assertStringContainsString('Expired', status_own(notice_get($id)));
    }

    public function test_pictures_are_private_until_live(): void
    {
        $u = $this->makeUser();
        $id = notice_create($u, $this->n('lost'), $this->files(2));
        $n = notice_get($id);
        $this->assertCount(2, $n['photos']);
        $who = [null, ['id' => $u, 'is_admin' => 0], ['id' => $u + 50, 'is_admin' => 0], ['id' => $u + 51, 'is_admin' => 1]];
        $can = function () use ($n, $who) { return array_map(function ($w) use ($n) { return notice_photo_allowed($n['photos'][0], $w); }, $who); };
        $this->assertSame([false, true, false, true], $can());
        notice_set_status($id, 'approved');
        $this->assertSame([true, true, true, true], $can());
        notice_solve($id, $u);
        $this->assertSame([false, true, false, true], $can());
        $this->refused('photos', function () use ($u) { notice_create($u, $this->n('lost'), $this->files(4)); });
        $this->assertSame(2, $this->onDisk());
    }

    public function test_only_the_admin_marks_official_and_important(): void
    {
        $u = $this->makeUser();
        $id = notice_create($u, $this->n('cut', ['official' => '1', 'important' => '1']));
        $flags = function (int $id) { $n = notice_get($id); return [(int)$n['official'], (int)$n['important']]; };
        $this->assertSame([0, 0], $flags($id));
        notice_mark($id, true, true);
        $this->assertSame([1, 1], $flags($id));
        notice_update($id, $this->n('cut', ['title' => 'Edited by admin'])); // the admin's own edit keeps them
        $this->assertSame([1, 1], $flags($id));
        notice_resend($id, $u, $this->n('cut', ['title' => 'Changed by poster', 'official' => '1']));
        $this->assertSame([0, 0], $flags($id));
        $event = notice_create($u, $this->n('event'));
        notice_mark($event, true, true);
        $this->assertSame([0, 1], $flags($event)); // an event is never "official"
        notice_mark($id, true, false);
        notice_update($id, $this->n('other'));
        $this->assertSame([0, 0], $flags($id));
    }

    public function test_order_search_and_filters(): void
    {
        $u = $this->makeUser();
        $cut = $this->live($u, $this->n('cut', ['title' => 'Power cut tomorrow']));
        $lost = $this->live($u, $this->n('lost', ['title' => 'Brown school bag', 'area' => 'Circular Road']));
        $paid = $this->live($u, $this->n('office', ['title' => 'School admissions', 'area' => 'D.I. Khan', 'starts_at' => $this->time('+20 days')]));
        $new = $this->live($u, $this->n('other', ['title' => 'Newest one here']));
        post_promote('notices', $paid, date('Y-m-d', strtotime('+3 days')));
        notice_mark($cut, true, true);
        $ids = function (array $f) { return array_map('intval', array_column(notices_search($f)['items'], 'id')); };
        $this->assertSame([$cut, $paid, $new, $lost], $ids([]));
        $this->assertSame([$cut], $ids(['tab' => 'soon']));
        $this->assertSame([$cut], $ids(['tab' => 'official']));
        $this->assertSame([$cut], $ids(['tab' => 'important']));
        $this->assertSame([$lost], $ids(['tab' => 'lost']));
        $this->assertSame([$lost], $ids(['q' => 'school bag']));
        $this->assertSame([$cut, $new], $ids(['area' => 'Cantt']));
        $this->assertSame([$paid], $ids(['type' => 'office']));
        $this->assertSame([], $ids(['q' => '%']));
        $this->assertCount(4, $ids(['type' => 'x', 'tab' => 'y']));
        $this->assertSame(['all' => 4, 'soon' => 1, 'official' => 1, 'lost' => 1, 'important' => 1], notices_search(['tab' => 'lost'])['counts']);
        $this->assertSame(['Cantt', 'Circular Road', 'D.I. Khan', 'Saddar'], notice_areas());
        $this->assertSame([4, 1], [notices_search([], 2, 3)['total'], count(notices_search([], 2, 3)['items'])]);
    }

    public function test_after_posting(): void
    {
        $u = $this->makeUser();
        $other = $this->makeUser('b@x.com');
        $lost = $this->live($u, $this->n('lost'), $this->files(1));
        $cut = $this->live($u, $this->n('cut'));
        $this->refused('', function () use ($lost, $other) { notice_solve($lost, $other); });
        $this->refused('', function () use ($cut, $u) { notice_solve($cut, $u); }); // only lost and found
        $this->refused('', function () use ($cut, $u) { notice_resend($cut, $u, $this->n('cut')); }); // a live notice keeps its words
        $this->refused('expires_at', function () use ($lost, $u) { notice_extend($lost, $u, ['expires_at' => date('Y-m-d', strtotime('+7 days'))]); });
        notice_extend($lost, $u, ['expires_at' => date('Y-m-d', strtotime('+30 days'))]);
        $this->assertSame(date('Y-m-d', strtotime('+30 days')), notice_get($lost)['expires_at']);
        $this->refused('ends_at', function () use ($cut, $u) { notice_extend($cut, $u, ['ends_at' => $this->time('+1 day')]); });
        $this->refused('ends_at', function () use ($cut, $u) { notice_extend($cut, $u, []); });
        notice_extend($cut, $u, ['ends_at' => $this->time('+3 days')]);
        $this->assertSame([substr($this->time('+3 days'), 0, 10), str_replace('T', ' ', $this->time('+3 days')) . ':00', 'approved'], [notice_get($cut)['expires_at'], notice_get($cut)['ends_at'], notice_get($cut)['status']]);
        $death = $this->live($u, $this->n('death'));
        $this->refused('', function () use ($death, $u) { notice_extend($death, $u, ['expires_at' => date('Y-m-d', strtotime('+30 days'))]); });

        notice_solve($lost, $u);
        $this->refused('', function () use ($lost) { notice_set_status($lost, 'approved'); });
        $copy = notice_create($u, $this->n('lost'), [], $lost); // the copy has its own picture
        $this->assertNotSame(notice_get($lost)['photos'], notice_get($copy)['photos']);
        $this->assertSame(2, $this->onDisk());
        $this->refused('', function () use ($lost, $other) { notice_create($other, $this->n('lost'), [], $lost); });
        $drop = notice_get($copy)['photos'][0];
        notice_resend($copy, $u, $this->n('lost', ['drop' => $drop]));
        $this->assertSame([[], 1], [notice_get($copy)['photos'], $this->onDisk()]);
    }

    public function test_urgent_first_and_warnings(): void
    {
        $u = $this->makeUser();
        $old = notice_create($u, $this->n('other', ['title' => 'Sent first long ago']));
        db()->exec("UPDATE notices SET created_at = created_at - INTERVAL 2 DAY WHERE id = $old");
        $urgent = notice_create($u, $this->n('cut', ['starts_at' => $this->time('+5 hours')]));
        $this->assertSame([$urgent, $old], array_map(function ($i) { return (int)$i['row']['id']; }, admin_inbox()));
        $this->assertSame([], notice_warnings(notice_get($urgent)));
        foreach (['Winter sale starts Monday', 'Get 20% off today', 'کپڑوں پر خاص رعایت'] as $title) $this->assertCount(1, notice_warnings(notice_get(notice_create($u, $this->n('other', ['title' => $title])))), $title);
        foreach (['Prayers offered at Asr', 'Wholesale market closed'] as $title) $this->assertSame([], notice_warnings(notice_get(notice_create($u, $this->n('other', ['title' => $title])))), $title);
    }

    public function test_app_1_2_keeps_working(): void
    {
        $u = $this->makeUser();
        $old = ['title' => 'Water off Sunday', 'body' => 'No water in Saddar.', 'expires_at' => date('Y-m-d', strtotime('+3 days'))];
        $id = notice_create($u, $old);
        $n = notice_get($id);
        $this->assertSame(['other', null], [$n['type'], $n['area']]);
        notice_resend($id, $u, ['title' => 'Water off Monday'] + $old);
        $this->assertSame('Water off Monday', notice_get($id)['title']);
        foreach (['title', 'body', 'poster', 'expires_at', 'created_at', 'sponsored'] as $k) $this->assertArrayHasKey($k, api_notice_format(notice_get($id)));
        $cut = notice_create($u, $this->n('cut'));
        $this->refused('', function () use ($cut, $u, $old) { notice_resend($cut, $u, $old); }); // it would lose its times
        $this->assertSame('cut', notice_get($cut)['type']);
    }

    public function test_database_file_can_run_again_with_every_status(): void
    {
        $u = $this->makeUser();
        $n = $this->live($u, $this->n('lost'));
        notice_solve($n, $u);
        db()->exec("INSERT INTO jobs (user_id, title, employer, area, description, contact, expires_at, status) VALUES ($u, 't', 'e', 'a', 'd', 'c', CURDATE(), 'filled')");
        foreach (preg_grep('/^ALTER TABLE (jobs|notices) /m', explode(";\n", file_get_contents(__DIR__ . '/../schema.sql'))) as $sql) db()->exec($sql);
        $this->assertSame(['solved', 'filled'], [notice_get($n)['status'], db()->query('SELECT status FROM jobs')->fetchColumn()]);
    }

    public function test_account_deletion_removes_pictures(): void
    {
        $u = $this->makeUser();
        $this->live($u, $this->n('lost'), $this->files(2));
        user_delete($u, 'password1');
        $this->assertSame([0, 0], [$this->onDisk(), (int)db()->query('SELECT COUNT(*) FROM notice_photos')->fetchColumn()]);
    }

    public function test_when(): void
    {
        $day = function (int $n) { return date('Y-m-d', strtotime("+$n days")); };
        $w = function (?string $a, ?string $b) use ($day) { return str_replace(["\u{2066}", "\u{2069}"], '', notice_when(['starts_at' => $a, 'ends_at' => $b, 'expires_at' => $day(3)])); };
        $this->assertSame('Tomorrow, 9am to 2:30pm', $w($day(1) . ' 09:00:00', $day(1) . ' 14:30:00'));
        $this->assertSame('Today, 9am to Tomorrow, 2pm', $w($day(0) . ' 09:00:00', $day(1) . ' 14:00:00'));
        $this->assertSame('Tomorrow, 5pm', $w($day(1) . ' 17:00:00', null));
        $this->assertSame('Until ' . fmt_date($day(3)), $w(null, null));
    }

    public function test_lehar_finds_notices_by_type_and_area(): void
    {
        $u = $this->makeUser();
        $power = $this->live($u, $this->n('cut', ['title' => 'Bijli band rahegi', 'body' => 'Power line repair work.', 'area' => 'Saddar']));
        $lost = $this->live($u, $this->n('lost', ['title' => 'Lost brown bag', 'area' => 'Cantt']));
        $ask = function (string $q) { [$l, $hit] = notices_for_question($q); return [array_map('intval', array_column($l, 'id')), $hit]; };
        $this->assertSame([[$power], true], $ask('Is there a power cut in Saddar?'));
        $this->assertSame([[$power], true], $ask('صدر میں بجلی کب آئے گی'));
        $this->assertSame([[$lost], true], $ask('lost bag notice'));
        $this->assertFalse($ask('gas notice')[1]); // a power cut does not answer a question about gas
        $this->assertFalse($ask('bijli cantt')[1]);
        $this->assertNull($ask('latest notices')[1]);
        $plain = $this->live($u, $this->n('cut', ['title' => 'Line repair on Sunday', 'body' => 'Repair work from nine to two.', 'area' => 'Topanwala']));
        $this->assertSame([[$plain], true], $ask('gas cut topanwala')); // it does not say which supply, so it is shown
        notice_remove($plain, ['id' => $u, 'is_admin' => 0]);
        foreach (['power cut in Saddar', 'gumshuda', 'janaza kab hai', 'road closed'] as $q) $this->assertSame('notices', assistant_parse($q)['intent'], $q);
        $html = assistant_answer('power cut in Saddar', null)['html'];
        $this->assertStringContainsString("notice.php?id=$power", $html);
        $this->assertStringContainsString('Shared by a member', $html);
        notice_mark($power, true, false);
        $this->assertStringContainsString('Official', assistant_answer('power cut in Saddar', null)['html']);
        $this->assertStringContainsString('does not mean', assistant_answer('gas notice', null)['html']);
        $this->assertSame([$power], array_column(api_ask_structured('power cut in Saddar', null)['notices'], 'id'));
    }
}
