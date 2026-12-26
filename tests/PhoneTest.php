<?php
class PhoneTest extends PHPUnit\Framework\TestCase
{
    /** @dataProvider cases */
    public function test_normalize(?string $in, ?string $out): void
    {
        $this->assertSame($out, normalize_phone($in));
    }

    public function test_one_pattern_and_wrong_numbers_refused(): void
    {
        foreach (['+92 300 1234567' => '0300-1234567', '03001234567' => '0300-1234567', '(0966)920543' => '0966-920543', '021 34567890' => '02134567890', '0966111578578' => '0966-111578578', '111 578 578' => '111-578578'] as $in => $out) {
            $this->assertSame($out, phone_format((string)$in));
            $this->assertSame($out, phone_format($out));
        }
        foreach (['0333333333333', '0300-123456', '+23417944453', '096615', 'call me', ''] as $bad) $this->assertNull(phone_format($bad), $bad);
        $this->assertSame(['0333-3388880', '+9280074355'], [phone_tidy('+923333388880'), phone_tidy('+9280074355')]);
    }

    public function cases(): array
    {
        return [
            ['+92 300 1234567', '03001234567'],
            ['0300-1234567', '03001234567'],
            ['923001234567', '03001234567'],
            ['0966 712345', '0966712345'],
            ['12', null],
            [null, null],
        ];
    }
}
