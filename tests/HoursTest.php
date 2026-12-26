<?php
class HoursTest extends PHPUnit\Framework\TestCase
{
    public function test_every_style_becomes_one_pattern(): void
    {
        foreach (['Mo-Fr 08:00-14:00' => 'Mon-Fri 8am-2pm', 'Sa-Th 09:00-20:00' => 'Sat-Thu 9am-8pm', 'Sat-Thursday 10:00am to 06:00pm' => 'Sat-Thu 10am-6pm', 'Mon-Sat 5am to 9pm' => 'Mon-Sat 5am-9pm',
            'friday 9:15am-12pm' => 'Fri 9:15am-12pm', '24/7' => '24/7', 'Mon-Sun 24 hours' => '24/7', 'Mon-Fri 24 hours' => 'Mon-Fri 24 hours', 'Mon-Sat 6pm-12am' => 'Mon-Sat 6pm-12am',
            'Mo-Fr 08:00-14:00; Sa 08:00-12:00' => 'Mon-Fri 8am-2pm, Sat 8am-12pm', 'Fri 9am-12pm, Fri 3pm-9pm' => 'Fri 9am-12pm, Fri 3pm-9pm'] as $in => $out) {
            $this->assertSame($out, hours_tidy($in));
            $this->assertSame($out, hours_tidy($out));
        }
        foreach (['Mo-Fr', '8am-2pm', 'Mon-Sat 9-5', 'Mon-Sat 9:00-5pm', 'Mon-Sat 25:00-26:00', 'Mon-Fri 9am-5pm, Fri 9am-1pm', 'Sun 8pm-3am, Mon 1am-5am', '24/7, Fri 9am-1pm', 'Mon-Fri 9am-5pm, Sat', 'Xyz 9am-5pm', 'Mon 9am-9am'] as $bad) $this->assertNull(hours_parse($bad), $bad);
    }

    public function test_dropdowns(): void
    {
        $post = function (string $a, string $b, string $c, string $d) { return hours_post(['hours_from' => $a, 'hours_to' => $b, 'hours_open' => $c, 'hours_close' => $d]); };
        $this->assertSame('Mon-Sat 9am-5:30pm', $post('0', '5', '540', '1050')['hours']);
        $this->assertSame('24/7', $post('0', '6', '24h', '')['hours']);
        $this->assertSame('', $post('', '', '', '')['hours']);
        $this->assertArrayNotHasKey('hours', $post('keep', '', '', ''));
        foreach ([['0', '', '540', '1050'], ['0', '5', '540', ''], ['0', '9', '540', '1050'], ['0', '5', '540', '540'], ['keep', '5', '540', '1050']] as $bad) {
            try { $post(...$bad); $this->fail(json_encode($bad)); } catch (InvalidArgumentException $e) { $this->addToAssertionCount(1); }
        }
        $two = ['hours_from' => '0', 'hours_to' => '3', 'hours_open' => '540', 'hours_close' => '1020', 'hours_from3' => '4', 'hours_to3' => '4', 'hours_open3' => '540', 'hours_close3' => '780'];
        $this->assertSame('Mon-Thu 9am-5pm, Fri 9am-1pm', hours_post($two)['hours']);
        $this->assertSame(8, preg_match_all('/ selected/', hours_fields('Mon-Thu 9am-5pm, Fri 9am-1pm')));
        try { hours_post(['hours_to' => '4'] + $two); $this->fail('overlap'); } catch (InvalidArgumentException $e) { $this->addToAssertionCount(1); }
        $this->assertSame(4, preg_match_all('/ selected/', hours_fields('Mon-Sat 9:15am-5pm')));
        $this->assertStringContainsString('value="keep" selected', hours_fields('Mo-Fr'));
    }

    public function test_open_now_respects_the_days(): void
    {
        $at = function (string $h, string $when) { return assistant_is_open_now($h, strtotime($when)); }; // 2026-12-27 is a Sunday
        $this->assertTrue($at('Mon-Sat 9am-5pm', '2026-12-26 10:00'));
        $this->assertFalse($at('Mon-Sat 9am-5pm', '2026-12-27 10:00'));
        $this->assertTrue($at('Sat-Thu 9am-5pm', '2026-12-27 10:00'));
        $this->assertFalse($at('Mon-Thu 9am-5pm, Fri 9am-12pm, Fri 3pm-5pm', '2026-12-25 13:00')); // Friday break
        $this->assertTrue($at('Mon-Thu 9am-5pm, Fri 9am-12pm, Fri 3pm-5pm', '2026-12-25 16:00'));
        $this->assertTrue($at('Mon-Sat 6pm-2am', '2026-12-27 01:00'));
        $this->assertFalse($at('Mon-Sat 6pm-2am', '2026-12-28 01:00'));
    }
}
