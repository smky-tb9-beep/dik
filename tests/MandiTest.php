<?php
class MandiTest extends TestCase
{
    protected function tearDown(): void // items are not emptied between tests
    {
        db()->exec('DELETE FROM mandi_rates');
        db()->exec("DELETE FROM mandi_items WHERE id > 25");
        db()->exec("UPDATE mandi_items SET name_en = 'Tomato', name_ur = 'ٹماٹر', unit_en = 'kg', unit_ur = 'کلو', whole_unit_en = '10 kg crate', whole_unit_ur = '10 کلو کریٹ', hidden = 0 WHERE id = 1");
        $GLOBALS['__lexicon_cache'] = null;
        set_lang('en');
    }

    private function item(string $name): int
    {
        $q = db()->prepare('SELECT id FROM mandi_items WHERE name_en = ?');
        $q->execute([$name]);
        return (int)$q->fetchColumn();
    }

    private function ago(int $days): string
    {
        return date('Y-m-d', strtotime("-$days days"));
    }

    private function put(string $item, int $ago, string $min, string $max = '', string $list = 'shop', ?int $by = null): void
    {
        mandi_save_day($this->ago($ago), [$this->item($item) => ['min' => $min, 'max' => $max, 'sure' => '1']], $list, $by);
    }

    private function fails(callable $f, string $class = InvalidArgumentException::class): Throwable
    {
        try {
            $f();
        } catch (InvalidArgumentException $e) {
            $this->assertInstanceOf($class, $e);
            return $e;
        }
        $this->fail('nothing was refused');
    }

    private function user(int $id): array
    {
        $_SESSION = ['uid' => $id, 'pwv' => password_version(db()->query("SELECT password_hash FROM users WHERE id = $id")->fetchColumn())];
        return current_user();
    }

    public function test_items_have_a_group_and_a_unit(): void
    {
        $this->assertGreaterThanOrEqual(25, count(mandi_items()));
        foreach (mandi_items() as $i) {
            $this->assertContains($i['grp'], MANDI_GROUPS);
            $this->assertNotSame('', $i['unit_en'] . $i['whole_unit_en'], $i['name_en']);
            $this->assertSame($i['whole_unit_en'] === '', $i['whole_unit_ur'] === '', $i['name_en']);
        }
        $this->assertContains('Tomato', array_column(mandi_items('whole'), 'name_en'));
        $this->assertNotContains('Milk', array_column(mandi_items('whole'), 'name_en'));
    }

    public function test_running_the_schema_again_keeps_the_admins_changes(): void
    {
        mandi_item_save(1, ['name_en' => 'Red tomato', 'name_ur' => 'لال ٹماٹر', 'grp' => 'veg', 'unit_en' => 'kg', 'unit_ur' => 'کلو']);
        $this->put('Onion', 0, '70', '80');
        db()->exec(file_get_contents(__DIR__ . '/../schema.sql'));
        $i = mandi_item(1);
        $this->assertSame(['Red tomato', ''], [$i['name_en'], $i['whole_unit_en']]);
        $this->assertSame(0, $this->item('Tomato'));
        $this->assertCount(1, mandi_list('shop')['rows']);
    }

    public function test_save_twice_updates_and_clearing_deletes(): void
    {
        $this->put('Tomato', 0, '80', '100');
        $this->put('Tomato', 0, '90', '110');
        $rows = db()->query('SELECT * FROM mandi_rates')->fetchAll();
        $this->assertCount(1, $rows);
        $this->assertEquals(90, $rows[0]['price_min']);
        $this->put('Tomato', 0, '', '');
        $this->assertNull(mandi_list('shop'));
        $this->put('Tomato', 0, '80');
        $this->assertSame('80', mandi_range(mandi_list('shop')['rows'][0]['price_min'], null));
    }

    public function test_lists_are_separate(): void
    {
        $this->put('Tomato', 0, '90', '110');
        $this->put('Tomato', 0, '650', '800', 'whole');
        $this->assertEquals(90, mandi_list('shop')['rows'][0]['price_min']);
        $this->assertEquals(650, mandi_list('whole')['rows'][0]['price_min']);
        $this->put('Milk', 0, '200', '', 'whole'); // not on that list
        $this->assertCount(1, mandi_list('whole')['rows']);
    }

    public function test_price_input(): void
    {
        foreach (['1,850' => '1850.00', '12,50,000' => null, '۱۲۰' => '120.00', ' 90.5 ' => '90.50', '0' => null, '0.001' => null, '-5' => null, 'abc' => null, '80-100' => null, '1e3' => null, '1000000' => null] as $in => $want) {
            try {
                $got = mandi_price((string)$in);
            } catch (InvalidArgumentException $e) {
                $got = null;
            }
            $this->assertSame($want, $got, "$in");
        }
        $e = $this->fails(function () { $this->put('Tomato', 0, '120', '100'); }, FieldException::class);
        $this->assertSame('min_1', $e->field);
        $this->fails(function () { mandi_save_day('2026-13-45', []); });
        $this->fails(function () { mandi_save_day(date('Y-m-d', strtotime('+1 day')), []); });
    }

    public function test_only_what_was_changed_in_the_form_is_saved(): void
    {
        $a = $this->makeUser('a@x.com');
        $b = $this->makeUser('b@x.com');
        $this->put('Tomato', 0, '90', '110', 'shop', $a);
        // b opened the form before a saved: everything was empty then, and b fills in onion only
        $n = mandi_save_day($this->ago(0), mandi_posted(['min_1' => '', 'max_1' => '', 'was_1' => '|', 'min_2' => '70', 'max_2' => '', 'was_2' => '|', 'x' => ['y']]), 'shop', $b);
        $this->assertSame(1, $n);
        $by = db()->query('SELECT item_id, saved_by FROM mandi_rates')->fetchAll(PDO::FETCH_KEY_PAIR);
        $this->assertEquals([1 => $a, 2 => $b], $by);
        // a saved price that was shown and then cleared goes
        mandi_save_day($this->ago(0), mandi_posted(['min_1' => '', 'max_1' => '', 'was_1' => '90|110']), 'shop', $b);
        $this->assertCount(1, mandi_list('shop')['rows']);
    }

    public function test_change_against_the_price_before(): void
    {
        $this->put('Tomato', 5, '100', '120');
        $this->assertNull(mandi_list('shop')['rows'][0]['change']);
        $this->put('Tomato', 0, '90', '110');
        $this->put('Tomato', 0, '700', '', 'whole');
        $this->assertSame(-10.0, mandi_list('shop')['rows'][0]['change']);
        $this->assertNull(mandi_list('whole')['rows'][0]['change']);
    }

    public function test_large_change_asks_first(): void
    {
        $this->put('Tomato', 3, '100');
        $this->put('Tomato', 3, '700', '', 'whole');
        $try = function (string $v, array $more = []) { return mandi_save_day($this->ago(0), [1 => ['min' => $v] + $more, 2 => ['min' => '60']]); };
        $this->assertSame(2, $try('150')); // exactly half more
        $this->assertSame(2, $try('50'));
        $e = $this->fails(function () use ($try) { $try('151'); }, MandiDoubt::class);
        $this->assertSame([1 => ['name' => 'Tomato', 'was' => '100', 'now' => '151']], $e->items);
        $this->assertEquals(50, mandi_list('shop')['rows'][0]['price_min'], 'nothing is saved before the tick');
        $this->fails(function () use ($try) { $try('49'); }, MandiDoubt::class);
        $this->assertSame(2, $try('151', ['sure' => '1']));
        db()->exec("UPDATE mandi_rates SET rate_date = '" . $this->ago(31) . "' WHERE rate_date = '" . $this->ago(3) . "'");
        $this->assertSame(2, $try('900')); // the last price is too old to compare with
    }

    public function test_old_prices_disappear_after_seven_days(): void
    {
        $this->put('Tomato', 7, '90');
        $this->put('Onion', 2, '70');
        $l = mandi_list('shop');
        $this->assertSame([2, ['Tomato', 'Onion']], [$l['age'], array_column($l['rows'], 'name_en')]);
        db()->exec("UPDATE mandi_rates SET rate_date = '" . $this->ago(8) . "' WHERE item_id = 1");
        $this->assertSame(['Onion'], array_column(mandi_list('shop')['rows'], 'name_en'));
        db()->exec("UPDATE mandi_rates SET rate_date = '" . $this->ago(9) . "' WHERE item_id = 2");
        $l = mandi_list('shop');
        $this->assertSame([$this->ago(8), []], [$l['date'], $l['rows']]);
        $this->assertSame('', mandi_share('shop'));
        $this->assertNull(mandi_list('whole'));
    }

    public function test_old_app_gets_one_fresh_day_of_shop_prices(): void
    {
        $this->put('Onion', 0, '900', '', 'whole');
        $this->assertNull(mandi_old_app());
        $this->put('Tomato', 2, '90');
        $this->assertNull(mandi_old_app());
        $this->put('Potato', 1, '60');
        $this->assertSame([$this->ago(1), ['Potato']], [mandi_old_app()['date'], array_column(mandi_old_app()['rows'], 'name_en')]);
    }

    public function test_history_and_share(): void
    {
        foreach ([40 => '50', 30 => '55', 29 => '100', 3 => '110', 0 => '120'] as $ago => $p) $this->put('Tomato', $ago, $p, (string)($p + 20));
        $this->put('Onion', 1, '70');
        $this->assertSame([$this->ago(29), $this->ago(3), $this->ago(0)], array_column(mandi_history(1, 'shop'), 'rate_date'));
        $text = mandi_share('shop');
        $this->assertStringContainsString("Tomato (kg): 120 – 140\nOnion (kg): 70 (Yesterday)\n", $text);
        $this->assertStringContainsString(fmt_date($this->ago(0)), $text);
        $this->assertStringEndsWith('/mandi.php', $text);
    }

    public function test_helper_rights(): void
    {
        $id = $this->makeUser('Helper@x.com');
        $admin = $this->makeUser('admin@x.com', true);
        $this->assertFalse(mandi_can_enter($this->user($id)));
        $this->assertFalse(mandi_can_enter(null));
        $this->fails(function () use ($id) { mandi_check_entry($this->user($id), $this->ago(0)); });
        $this->assertSame('email', $this->fails(function () { mandi_helper_add('nobody@x.com'); })->field);
        $this->fails(function () { mandi_helper_add('admin@x.com'); });
        mandi_helper_add(' helper@X.com ');
        mandi_check_entry($this->user($id), $this->ago(0));
        $this->assertTrue(mandi_can_enter(api_token_user(api_token_issue($id)['token'])), 'in the app too');
        $this->fails(function () use ($id) { mandi_check_entry($this->user($id), $this->ago(1)); });
        mandi_check_entry($this->user($admin), $this->ago(300));
        $this->fails(function () use ($admin) { mandi_check_entry($this->user($admin), $this->ago(-1)); });
        $this->put('Tomato', 0, '90', '', 'shop', $id);
        $this->assertSame([$this->ago(0)], array_column(mandi_helpers(), 'last_day'));
        user_update($id, ['name' => 'H', 'area' => 'City', 'phone' => '0300-1234567', 'use_look' => '1', 'is_admin' => '1', 'rates_helper' => '0']);
        mandi_helper_remove($id);
        $this->assertFalse(mandi_can_enter($this->user($id)));
        $this->assertCount(1, mandi_list('shop')['rows'], 'earlier prices stay');
    }

    public function test_deleted_account_leaves_prices_without_a_name(): void
    {
        $id = $this->makeUser('h@x.com');
        $this->put('Tomato', 0, '90', '', 'shop', $id);
        $this->assertSame('User', mandi_entries()[0]['name']);
        db()->prepare('INSERT INTO mandi_photos VALUES (?,?,?)')->execute([$this->ago(0), str_repeat('a', 32) . '.jpg', $id]);
        user_delete($id, 'password1');
        $this->assertSame([null, 1], [mandi_entries()[0]['name'], (int)mandi_entries()[0]['n']]);
        $this->assertNotNull(mandi_photo());
    }

    public function test_photo_of_the_list(): void
    {
        $file = function (): array {
            $tmp = tempnam(sys_get_temp_dir(), 'mp');
            file_put_contents($tmp, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
            return ['error' => UPLOAD_ERR_OK, 'tmp_name' => $tmp, 'size' => filesize($tmp)];
        };
        $helper = ['is_admin' => 0, 'rates_helper' => 1];
        mandi_photo_save($this->ago(8), $file(), null);
        $old = mandi_photo_of($this->ago(8));
        $this->assertNull(mandi_photo());
        $this->assertFalse(mandi_photo_allowed($old, null));
        $this->assertTrue(mandi_photo_allowed($old, $helper));
        mandi_photo_save($this->ago(0), $file(), null);
        $first = mandi_photo()['file'];
        $this->assertTrue(mandi_photo_allowed($first, null));
        mandi_photo_save($this->ago(0), $file(), null); // a new one takes its place
        $this->assertFileDoesNotExist(PHOTO_DIR . "/$first");
        db()->exec("UPDATE mandi_photos SET rate_date = '" . $this->ago(31) . "' WHERE file = '$old'");
        $bad = $file();
        file_put_contents($bad['tmp_name'], 'text');
        $this->assertSame('photo', $this->fails(function () use ($bad) { mandi_photo_save($this->ago(0), $bad, null); })->field);
        $this->assertNotNull(mandi_photo(), 'a refused photo does not remove the saved one');
        mandi_photo_save($this->ago(0), null, null);
        $this->assertNull(mandi_photo());
        $this->assertFileDoesNotExist(PHOTO_DIR . "/$old");
        $this->assertFalse(mandi_photo_allowed('nothing.jpg', $helper));
    }

    public function test_item_form(): void
    {
        $new = ['name_en' => 'Turnip', 'name_ur' => 'شلجم', 'grp' => 'veg', 'unit_en' => 'kg', 'unit_ur' => 'کلو'];
        foreach (['name_en' => '', 'name_ur' => '', 'grp' => 'x', 'unit_ur' => '', 'whole_unit_en' => '40 kg'] as $k => $v) $this->fails(function () use ($new, $k, $v) { mandi_item_save(null, [$k => $v] + $new); }, FieldException::class);
        $this->fails(function () use ($new) { mandi_item_save(null, ['unit_en' => '', 'unit_ur' => ''] + $new); });
        $this->assertSame('name_en', $this->fails(function () use ($new) { mandi_item_save(null, ['name_en' => 'Tomato'] + $new); })->field);
        assistant_lexicon();
        mandi_item_save(null, $new);
        $this->put('Turnip', 0, '55');
        $this->assertStringContainsString('55', assistant_answer('turnip ka rate', null)['html']);
        $this->assertStringContainsString('55', assistant_answer('شلجم کی قیمت', null)['html']);
        mandi_item_save($this->item('Turnip'), ['hidden' => '1'] + $new);
        $this->assertNull(mandi_list('shop'));
        mandi_item_save($this->item('Turnip'), $new);
        $this->assertCount(1, mandi_list('shop')['rows'], 'prices come back with the item');
    }

    public function test_new_unit_deletes_only_that_lists_prices_after_a_tick(): void
    {
        $this->put('Tomato', 0, '90');
        $this->put('Tomato', 0, '700', '', 'whole');
        $d = ['name_en' => 'Tomatoes', 'name_ur' => 'ٹماٹر', 'grp' => 'veg', 'unit_en' => 'KG', 'unit_ur' => 'کلوگرام', 'whole_unit_en' => '40 kg', 'whole_unit_ur' => '40 کلو', 'sort' => 10];
        $this->assertSame('unit_sure', $this->fails(function () use ($d) { mandi_item_save(1, $d); })->field);
        $this->assertNotNull(mandi_list('whole'));
        mandi_item_save(1, $d + ['unit_sure' => '1']);
        $this->assertNull(mandi_list('whole'));
        $this->assertCount(1, mandi_list('shop')['rows']);
        $this->assertStringContainsString('90', assistant_answer('tamatar ka rate', null)['html'], 'a renamed item keeps its other names');
    }

    public function test_lehar_gives_the_right_list_with_its_date(): void
    {
        $say = function (string $q): string { return strip_tags(assistant_answer($q, null)['html']); };
        $this->put('Tomato', 1, '90', '110');
        $this->put('Tomato', 0, '650', '800', 'whole');
        $this->put('Garlic', 0, '420');
        foreach (['tamatar ka rate', 'ٹماٹر کی قیمت', 'mandi rate', 'aaj ka mandi rate'] as $q) {
            $this->assertStringContainsString('90 – 110', $say($q), $q);
            $this->assertStringNotContainsString('650', $say($q), $q);
        }
        $this->assertStringContainsString('Shop prices, ' . fmt_date($this->ago(1)), $say('tomato price'));
        foreach (['tomato wholesale price', 'tamatar mandi rate', 'منڈی میں ٹماٹر کا ریٹ', 'tamatar thok rate', 'wholesale rates', 'sabzi mandi rates'] as $q) {
            $this->assertStringContainsString('650 – 800', $say($q), $q);
            $this->assertStringNotContainsString('90 –', $say($q), $q);
        }
        $this->assertStringContainsString('Shop prices', $say('garlic wholesale price')); // only on that list
        $this->assertStringContainsString('420', $say('garlic wholesale price'));
        $this->assertStringContainsString('do not have a rate for Milk', $say('milk price'));
        db()->exec("UPDATE mandi_rates SET rate_date = '" . $this->ago(8) . "'");
        $this->assertStringContainsString('no new rate for Tomato since ' . fmt_date($this->ago(8)), $say('tomato price'));
        $this->assertStringContainsString('no new rates since', $say('mandi rate'));
        foreach (['tomato price', 'mandi rate', 'tomato wholesale price'] as $q) $this->assertDoesNotMatchRegularExpression('/90 –|650/', $say($q));
        $this->assertArrayNotHasKey('mandi', ai_extra_context('tomato price'));
    }

    public function test_the_written_ai_gets_list_and_date(): void
    {
        $this->put('Tomato', 1, '90', '110');
        $this->put('Tomato', 0, '650', '800', 'whole');
        $seen = '';
        $ask = function (string $q) use (&$seen) { ai_answer($q, function ($s) use (&$seen) { $seen = $s; return ['result' => ['response' => 'ok']]; }); };
        $ask('is tomato price higher than usual?');
        $this->assertStringContainsString('Tomato/kg: 90 – 110 on ' . $this->ago(1), $seen);
        $ask('is tomato wholesale higher than usual?');
        $this->assertStringContainsString('Tomato/10 kg crate: 650 – 800 on ' . $this->ago(0), $seen);
        $this->assertSame(0, (int)db()->query('SELECT COUNT(*) FROM ai_answers')->fetchColumn(), 'answers with prices are not saved for later');
    }

    /** The mysql CLI on Windows defaults to cp850; without SET NAMES the Urdu seed rows get double-encoded. */
    public function test_schema_forces_utf8mb4_for_any_client(): void
    {
        $this->assertStringStartsWith('SET NAMES utf8mb4;', ltrim(file_get_contents(__DIR__ . '/../schema.sql')));
    }
}
