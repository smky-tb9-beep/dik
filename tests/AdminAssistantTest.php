<?php
class AdminAssistantTest extends TestCase
{
    private function fake(string $answer, int &$calls): callable
    {
        return function () use ($answer, &$calls) { $calls++; return ['result' => ['response' => $answer]]; };
    }

    public function test_ai_flag_logged_and_listed(): void
    {
        assistant_log('domicile kaise banta hai', 'unknown', false, true);
        assistant_log('zzqq', 'unknown', false);
        $rows = array_column(assistant_unanswered(), 'ai', 'question');
        $this->assertSame(1, $rows['domicile kaise banta hai']);
        $this->assertSame(0, $rows['zzqq']);
    }

    public function test_question_stored_with_saved_answer(): void
    {
        $calls = 0;
        ai_answer('Call 0300-1234567 about passport', $this->fake('Visit the passport office.', $calls));
        $row = ai_saved()[0];
        $this->assertSame('Call [phone] about passport', $row['question']); // scrubbed, like what was sent
        $this->assertSame('Visit the passport office.', $row['answer']);
    }

    public function test_pinned_answer_survives_expiry(): void
    {
        $calls = 0;
        ai_answer('passport renewal', $this->fake('A', $calls));
        ai_answer('cnic renewal', $this->fake('B', $calls));
        ai_saved_update(ai_saved()[0]['q_hash'], 'Checked answer.');
        db()->exec('UPDATE ai_answers SET created_at = NOW() - INTERVAL ' . (AI_CACHE_DAYS + 5) . ' DAY');
        ai_answer('something else', $this->fake('C', $calls)); // runs the expiry cleanup
        $this->assertSame(['Checked answer.', 'C'], array_column(ai_saved(), 'answer'));
    }

    public function test_saved_answer_edit_validates(): void
    {
        $calls = 0;
        ai_answer('b form', $this->fake('A', $calls));
        $hash = ai_saved()[0]['q_hash'];
        foreach (['   ', 'फ़ॉर्म भरें'] as $bad) {
            try {
                ai_saved_update($hash, $bad);
                $this->fail("accepted: $bad");
            } catch (InvalidArgumentException $e) {
                $this->assertSame(t('Please enter a valid answer.'), $e->getMessage());
            }
        }
        $this->expectException(InvalidArgumentException::class);
        ai_saved_update(str_repeat('0', 64), 'fine'); // unknown hash
    }

    public function test_edit_pins_and_is_served(): void
    {
        $calls = 0;
        ai_answer('How do I renew my CNIC?', $this->fake('Model text', $calls));
        ai_saved_update(ai_saved()[0]['q_hash'], 'Go to NADRA Mega Center, Circular Road.');
        $this->assertSame(1, (int)ai_saved()[0]['pinned']);
        $this->assertSame('Go to NADRA Mega Center, Circular Road.', ai_answer('how do i renew my cnic', $this->fake('x', $calls)));
        $this->assertSame(1, $calls);
    }

    public function test_saved_answers_served_even_when_ai_is_off(): void
    {
        $calls = 0;
        ai_answer('cnic renewal', $this->fake('Saved.', $calls));
        $this->assertSame('', AI_TOKEN);
        $this->assertSame('Saved.', ai_answer('cnic renewal'));
        $this->assertNull(ai_answer('never asked before'));
    }

    public function test_delete_removes(): void
    {
        $calls = 0;
        ai_answer('q1', $this->fake('A', $calls));
        ai_saved_delete(ai_saved()[0]['q_hash']);
        $this->assertSame([], ai_saved());
    }

    public function test_usage_days_fills_gaps(): void
    {
        db()->prepare('INSERT INTO ai_usage (day, calls, reused) VALUES (?, 5, 2)')->execute([gmdate('Y-m-d', strtotime('-2 days'))]);
        $days = ai_usage_days(7);
        $this->assertCount(7, $days);
        $this->assertSame(['day' => gmdate('Y-m-d'), 'calls' => 0, 'reused' => 0], $days[0]);
        $this->assertSame(['day' => gmdate('Y-m-d', strtotime('-2 days')), 'calls' => 5, 'reused' => 2], $days[2]);
    }
}
