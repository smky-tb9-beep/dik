<?php
final class AccountDeleteTest extends TestCase
{
    private function rows(string $sql): int
    {
        return (int)db()->query("SELECT COUNT(*) FROM $sql")->fetchColumn();
    }

    public function test_removes_everything_of_the_user_and_nothing_of_others(): void
    {
        $me = $this->makeUser('me@x.com');
        $other = $this->makeUser('other@x.com');
        if (!is_dir(PROOF_DIR)) mkdir(PROOF_DIR, 0775, true);
        $photo = str_repeat('a', 32) . '.jpg';
        file_put_contents(PROOF_DIR . "/$photo", 'x');
        $added = $this->makeBusiness(['name' => 'Mine', 'source' => 'owner', 'owner_id' => $me, 'proof_photo' => $photo]);
        $claimed = $this->makeBusiness(['name' => 'Claimed', 'source' => 'osm', 'owner_id' => $me]);
        $theirs = $this->makeBusiness(['name' => 'Theirs', 'source' => 'owner', 'owner_id' => $other]);
        $db = db();
        $db->exec("INSERT INTO claims (business_id, user_id, note) VALUES ($claimed, $me, 'n'), ($added, $other, 'n'), ($claimed, $other, 'n')");
        $db->exec("INSERT INTO suggestions (business_id, note) VALUES ($added, 'n'), ($theirs, 'n')");
        rl_record_click($added);
        foreach ([$me, $other] as $u) {
            donor_save($u, ['healthy' => '1', 'agree' => '1', 'blood_group' => 'O+', 'area' => 'City', 'phone' => '03001234567']);
            $db->exec("INSERT INTO jobs (user_id, title, employer, area, description, contact, expires_at) VALUES ($u, 't', 'e', 'a', 'd', 'c', CURDATE())");
            $db->exec("INSERT INTO notices (user_id, title, body, expires_at) VALUES ($u, 't', 'b', CURDATE())");
            $db->exec("INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES ($u, 'h$u', NOW())");
            api_device_register($u, ['fcm_token' => str_repeat((string)$u, 40)]);
        }
        $token = api_token_issue($me)['token'];

        user_delete($me, 'password1');

        $this->assertNull(api_token_user($token));
        $this->assertFileDoesNotExist(PROOF_DIR . "/$photo");
        foreach (['users', 'donors', 'jobs', 'notices', 'password_resets', 'device_push_tokens', 'suggestions', 'claims'] as $t) {
            $this->assertSame(1, $this->rows($t), "$t: only the other user's row is left");
        }
        $this->assertSame(0, $this->rows("businesses WHERE id = $added"));
        $this->assertSame(1, $this->rows("businesses WHERE id = $claimed AND owner_id IS NULL"));
        $this->assertSame(1, $this->rows("businesses WHERE id = $theirs AND owner_id = $other"));
    }

    public function test_wrong_password_and_admin_are_refused(): void
    {
        foreach ([[$this->makeUser('a@x.com'), 'nope'], [$this->makeUser('b@x.com', true), 'password1']] as [$id, $pw]) {
            try {
                user_delete($id, $pw);
                $this->fail('should be refused');
            } catch (InvalidArgumentException $e) {
                $this->assertSame(1, $this->rows("users WHERE id = $id"));
            }
        }
    }

    public function test_question_log_keeps_no_phone_or_email(): void
    {
        assistant_log('call 0300-1234567 or a@b.pk', 'unknown', false);
        $this->assertSame('call [phone] or [email]', db()->query('SELECT question FROM assistant_log')->fetchColumn());
    }

    public function test_offline_cache_skips_donor_and_account_pages(): void
    {
        $this->assertMatchesRegularExpression('/\(admin\|account\|donors\|/', file_get_contents(__DIR__ . '/../public/sw.js'));
    }
}
