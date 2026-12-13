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
}
