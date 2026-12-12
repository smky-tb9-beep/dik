<?php
class PhoneTest extends PHPUnit\Framework\TestCase
{
    /** @dataProvider cases */
    public function test_normalize(?string $in, ?string $out): void
    {
        $this->assertSame($out, normalize_phone($in));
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
