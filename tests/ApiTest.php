<?php
final class ApiTest extends TestCase
{
    public function test_token_issue_resolve_and_revoke(): void
    {
        $uid = $this->makeUser('mobile@x.com');
        $tok = api_token_issue($uid, 'Pixel 7');
        $this->assertSame(64, strlen($tok['token']));

        $u = api_token_user($tok['token']);
        $this->assertNotNull($u);
        $this->assertSame($uid, $u['id']);
        $this->assertSame('mobile@x.com', $u['email']);
        $this->assertArrayNotHasKey('password_hash', $u);

        api_token_revoke($tok['token']);
        $this->assertNull(api_token_user($tok['token']));
    }

    public function test_password_change_invalidates_api_tokens(): void
    {
        $uid = $this->makeUser('pw@x.com');
        $tok = api_token_issue($uid, 'Samsung A14');
        $this->assertNotNull(api_token_user($tok['token']));

        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash('newpassword123', PASSWORD_DEFAULT), $uid]);

        $this->assertNull(api_token_user($tok['token']));
    }

    public function test_expired_token_is_rejected(): void
    {
        $uid = $this->makeUser('exp@x.com');
        $tok = api_token_issue($uid, 'Old Phone');
        db()->prepare('UPDATE api_tokens SET expires_at = NOW() - INTERVAL 1 MINUTE WHERE user_id = ?')
            ->execute([$uid]);

        $this->assertNull(api_token_user($tok['token']));
    }

    public function test_device_push_registration_upserts_and_filters_topics(): void
    {
        $uid = $this->makeUser('push@x.com');
        $fcm = str_repeat('a', 40);

        $guest = api_device_register(null, [
            'fcm_token' => $fcm,
            'platform' => 'android',
            'lang' => 'ur',
            'area' => 'Saddar',
            'topics' => ['mandi', 'blood', 'invalid_topic'],
        ]);
        $this->assertSame(['mandi', 'blood'], $guest['topics']);
        $this->assertSame('ur', $guest['lang']);

        // Upsert with authenticated user attaches user_id without duplicating row
        api_device_register($uid, [
            'fcm_token' => $fcm,
            'topics' => 'jobs,notices',
        ]);
        $row = db()->prepare('SELECT user_id, topics FROM device_push_tokens WHERE fcm_token = ?');
        $row->execute([$fcm]);
        $saved = $row->fetch();
        $this->assertSame($uid, (int)$saved['user_id']);
        $this->assertSame('jobs,notices', $saved['topics']);
    }

    public function test_bootstrap_payload_contains_categories_and_prayer_config(): void
    {
        $this->makeBusiness(['name' => 'City Care', 'category' => 'pharmacy']);
        $data = api_bootstrap_data(false);

        $this->assertSame(API_MIN_APP_VERSION, $data['app']['min_version']);
        $this->assertNotEmpty($data['categories']);
        $this->assertSame(BLOOD_GROUPS, $data['blood_groups']);
        $this->assertArrayHasKey('hanafi', $data['prayer']['adjustments']);
        $this->assertArrayHasKey('Fajr', $data['prayer']['adjustments']['hanafi']);

        $pharm = array_values(array_filter($data['categories'], function ($c) { return $c['slug'] === 'pharmacy'; }));
        $this->assertCount(1, $pharm);
        $this->assertSame(1, $pharm[0]['count']);
    }

    public function test_structured_ask_returns_native_cards_and_distance(): void
    {
        $id = $this->makeBusiness([
            'name' => 'Al-Shifa Pharmacy',
            'category' => 'pharmacy',
            'area' => 'Saddar',
            'phone' => '03001234567',
            'phone_norm' => '03001234567',
            'lat' => 31.8314,
            'lng' => 70.9019,
        ]);

        $res = api_ask_structured('pharmacy in saddar', null, 31.8320, 70.9020);
        $this->assertTrue($res['understood']);
        $this->assertSame('local', $res['source']);
        $this->assertNotEmpty($res['cards']);
        $this->assertSame($id, $res['cards'][0]['id']);
        $this->assertSame('Al-Shifa Pharmacy', $res['cards'][0]['name']);
        $this->assertNotNull($res['cards'][0]['distance_km']);
    }

    public function test_push_topic_counts_and_unconfigured_noop(): void
    {
        api_device_register(null, [
            'fcm_token' => str_repeat('b', 40),
            'lang' => 'ur',
            'topics' => ['mandi', 'blood'],
        ]);
        $this->assertSame(1, push_device_count());
        $this->assertSame(1, push_device_count('mandi'));
        $this->assertSame(0, push_device_count('jobs'));
        $this->assertCount(1, push_tokens_for_topic('blood', 'ur'));

        $res = push_broadcast_topic('mandi', 'Mandi', 'Updated');
        $this->assertFalse($res['sent']);
        $this->assertSame('not_configured', $res['reason']);
    }

    public function test_donor_phone_only_for_members(): void
    {
        $row = ['id' => 1, 'name' => 'A', 'blood_group' => 'O+', 'area' => 'Saddar', 'phone' => '03001234567', 'last_donated' => null, 'available' => 1];
        $row += ['whatsapp' => null, 'best_time' => 'any'];
        $this->assertNull(api_donor_format($row)['phone']);
        $this->assertSame('03001234567', api_donor_format($row, true)['phone']);
    }

    public function test_guests_on_different_ips_do_not_share_a_limit(): void
    {
        for ($i = 0; $i < 3; $i++) $this->assertTrue(api_rate_ok('ask', null, '1.1.1.1', 1, 3));
        $this->assertFalse(api_rate_ok('ask', null, '1.1.1.1', 1, 3));
        $this->assertTrue(api_rate_ok('ask', null, '2.2.2.2', 1, 3));
        $this->assertTrue(api_rate_ok('ask', ['id' => 9], '3.3.3.3', 1, 3));
        $this->assertFalse(api_rate_ok('ask', ['id' => 9], '4.4.4.4', 1, 3)); // a member's own limit follows them
    }

    public function test_every_open_write_endpoint_is_limited(): void
    {
        foreach (['ask' => 2, 'voice' => 2, 'auth' => 4, 'listings' => 2, 'devices' => 1] as $f => $n) {
            $this->assertSame($n, substr_count(file_get_contents(__DIR__ . "/../public/api/v1/$f.php"), 'api_rate_limit('), $f);
        }
    }

    public function test_app_text_leaves_listings_to_the_cards(): void
    {
        $this->makeBusiness(['name' => "Al-Shifa & Sons Pharmacy", 'category' => 'pharmacy', 'area' => 'Saddar']);
        $res = api_ask_structured('pharmacy', null);
        $this->assertSame('I found 1 place:', $res['text']);
        $this->assertCount(1, $res['cards']);
        donor_save($this->makeUser('d@x.com'), ['healthy' => '1', 'agree' => '1', 'blood_group' => 'O+', 'area' => 'City', 'phone' => '03001234567', 'available' => 1]);
        $this->approveDonors();
        $this->assertSame("Donors who can usually give to \u{2066}O+\u{2069}:\nO+ User \u{00B7} City \u{00B7} Same group\nThe hospital always tests and decides.", api_ask_structured('O+ blood donor', null)['text']);
        $this->assertSame("Tom & Jerry's", api_plain_text('<p>Tom &amp; Jerry&#039;s</p>'));
    }
}
