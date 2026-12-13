<?php
/** Autocomplete hints for the chat, and the admin tools that turn repeated questions into free answers. */
class AskHintsTest extends TestCase
{
    private function fake(string $answer, int &$calls): callable
    {
        return function () use ($answer, &$calls) { $calls++; return ['result' => ['response' => $answer]]; };
    }

    public function test_builtin_hints_in_both_languages(): void
    {
        $hints = ask_hints();
        foreach (['Pharmacy', 'میڈیکل', 'Doctor', 'ڈاکٹر', 'Tomato price', 'ٹماٹر کی قیمت', 'O+ blood', 'O+ خون', 'Next prayer', 'نماز کا وقت'] as $h) {
            $this->assertContains($h, $hints);
        }
        $this->assertSame(count($hints), count(array_unique($hints)));
    }

    public function test_every_builtin_hint_is_understood_without_ai(): void
    {
        foreach (ask_hints() as $h) {
            $this->assertNotSame('unknown', assistant_parse($h)['intent'], $h);
        }
    }

    public function test_only_pinned_answers_become_hints(): void
    {
        $calls = 0;
        ai_answer('how to get domicile', $this->fake('A', $calls));
        ai_answer('some rude text', $this->fake('B', $calls));
        $this->assertNotContains('how to get domicile', ask_hints());
        ai_saved_pin(hash('sha256', assistant_normalize('how to get domicile')));
        $hints = ask_hints();
        $this->assertContains('how to get domicile', $hints);
        $this->assertNotContains('some rude text', $hints);
    }

    public function test_pin_keeps_answer_text(): void
    {
        $calls = 0;
        ai_answer('passport office', $this->fake('Circular Road.', $calls));
        ai_saved_pin(ai_saved()[0]['q_hash']);
        $row = ai_saved()[0];
        $this->assertSame(1, (int)$row['pinned']);
        $this->assertSame('Circular Road.', $row['answer']);
    }

    public function test_admin_adds_own_answer_served_free(): void
    {
        ai_saved_add('Where is the passport office?', 'Circular Road, near GPO.');
        $calls = 0;
        $this->assertSame('Circular Road, near GPO.', ai_answer('where is the passport office', $this->fake('x', $calls)));
        $this->assertSame(0, $calls);
        $this->assertContains('Where is the passport office?', ask_hints());
        $this->assertSame(1, (int)ai_saved()[0]['pinned']);
    }

    public function test_admin_add_validates(): void
    {
        foreach ([['  ', 'ok'], ['q', ''], ['q', 'फ़ॉर्म'], [str_repeat('q', 301), 'ok']] as [$q, $a]) {
            try {
                ai_saved_add($q, $a);
                $this->fail("accepted: $q / $a");
            } catch (InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
        $this->assertSame([], ai_saved());
    }

    public function test_saved_answers_show_times_asked_most_first(): void
    {
        $calls = 0;
        ai_answer('cnic renewal', $this->fake('A', $calls));
        ai_answer('b form', $this->fake('B', $calls));
        foreach (['B Form', 'b form', 'cnic renewal'] as $q) assistant_log($q, 'unknown', false, true);
        $rows = ai_saved();
        $this->assertSame(['b form', 'cnic renewal'], array_column($rows, 'question'));
        $this->assertSame([2, 1], array_map('intval', array_column($rows, 'n')));
    }

    public function test_hints_endpoint_returns_json_list(): void
    {
        $body = @file_get_contents('http://localhost/DIS/public/ask_hints.php');
        if ($body === false) $this->markTestSkipped('Apache not reachable');
        $list = json_decode($body, true);
        $this->assertIsArray($list);
        $this->assertContains('Next prayer', $list);
    }
}
