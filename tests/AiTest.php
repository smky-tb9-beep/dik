<?php
class AiTest extends TestCase
{
    public function test_scrub_removes_phones_and_emails_keeps_words(): void
    {
        $this->assertSame('call [phone] or [email] about plumber', ai_scrub('call 0300-1234567 or ali@x.pk about plumber'));
        $this->assertSame('[phone] کس کا نمبر ہے', ai_scrub('+92 300 1234567 کس کا نمبر ہے'));
        $this->assertSame('O+ blood in 2026', ai_scrub('O+ blood in 2026')); // short numbers stay
    }

    public function test_parse_both_result_shapes_and_strips_thinking(): void
    {
        $this->assertSame('Hi', ai_parse(['result' => ['response' => ' Hi ']]));
        $this->assertSame('Salam', ai_parse(['result' => ['choices' => [['message' => ['content' => "<think>x\ny</think>\nSalam"]]]]]));
        $this->assertNull(ai_parse(['success' => false, 'errors' => [['message' => 'bad token']]]));
        $this->assertNull(ai_parse(null));
        $this->assertNull(ai_parse(['result' => ['response' => '   ']]));
        $this->assertNull(ai_parse(['result' => ['response' => 'فارم भरنا ہوگا']])); // Hindi letters rejected
        $this->assertSame('NADRA جائیں', ai_parse(['result' => ['response' => 'NADRA جائیں']])); // Latin names are fine
    }

    public function test_off_without_token(): void
    {
        $this->assertSame('', AI_TOKEN);
        $this->assertNull(ai_answer('anything'));
    }

    private function fakeAi(string $answer, int &$calls): callable
    {
        return function () use ($answer, &$calls) { $calls++; return ['result' => ['response' => $answer]]; };
    }

    public function test_same_question_reuses_saved_answer_without_calling_cloudflare(): void
    {
        $calls = 0;
        $this->assertSame('Go to NADRA.', ai_answer('How do I renew my CNIC?', $this->fakeAi('Go to NADRA.', $calls)));
        $this->assertSame('Go to NADRA.', ai_answer('  how do i RENEW my cnic ', $this->fakeAi('other', $calls))); // case, spaces, punctuation ignored
        $this->assertSame(1, $calls);
        $this->assertSame(['calls' => 1, 'reused' => 1], ai_usage_today());
    }

    public function test_saved_answers_expire_and_store_no_question_text(): void
    {
        $calls = 0;
        ai_answer('passport renewal', $this->fakeAi('A', $calls));
        $this->assertStringNotContainsString('passport', implode(' ', db()->query('SELECT * FROM ai_answers')->fetch(PDO::FETCH_NUM)));
        db()->exec('UPDATE ai_answers SET created_at = NOW() - INTERVAL ' . (AI_CACHE_DAYS + 1) . ' DAY');
        ai_answer('passport renewal', $this->fakeAi('B', $calls));
        $this->assertSame(2, $calls);
    }

    public function test_daily_cap_stops_calls(): void
    {
        db()->prepare('INSERT INTO ai_usage (day, calls) VALUES (?, ?)')->execute([gmdate('Y-m-d'), AI_DAILY_CAP]);
        $calls = 0;
        $this->assertNull(ai_answer('anything new', $this->fakeAi('x', $calls)));
        $this->assertSame(0, $calls);
        db()->exec('UPDATE ai_usage SET day = day - INTERVAL 1 DAY'); // yesterday full, today fresh
        $this->assertSame('x', ai_answer('anything new', $this->fakeAi('x', $calls)));
    }

    public function test_rejected_answer_retried_once_and_both_calls_counted(): void
    {
        $calls = 0;
        $this->assertNull(ai_answer('ب فارم', $this->fakeAi('फ़ॉर्म', $calls)));
        $this->assertSame(2, $calls);
        $this->assertSame(2, ai_usage_today()['calls']);
        $this->assertSame(0, (int)db()->query('SELECT COUNT(*) FROM ai_answers')->fetchColumn()); // bad answers are not saved
    }
}
