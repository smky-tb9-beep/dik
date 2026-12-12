<?php
class HeroAndColorsTest extends PHPUnit\Framework\TestCase
{
    /** CC BY-SA needs author, licence and source for every photo we show. */
    public function test_every_hero_photo_is_credited_and_present(): void
    {
        $photos = hero_photos();
        $this->assertCount(3, $photos);
        foreach ($photos as $p) {
            $this->assertFileExists(__DIR__ . '/../public/' . $p['src']);
            foreach (['place', 'author', 'license', 'license_url', 'source'] as $k) $this->assertNotEmpty($p[$k], $k);
            $this->assertStringStartsWith('https://commons.wikimedia.org/wiki/File:', $p['source']);
            $this->assertStringStartsWith('https://creativecommons.org/licenses/', $p['license_url']);
        }
    }

    public function test_every_category_has_its_own_colour(): void
    {
        $css = file_get_contents(__DIR__ . '/../public/style.css');
        $seen = [];
        foreach (array_keys(CATEGORIES) as $k) {
            $this->assertSame(1, preg_match('/\.cat-' . preg_quote($k, '/') . '\{--cbg:(#[0-9a-f]{6});--cfg:(#[0-9a-f]{6})\}/', $css, $m), "no colour for $k");
            $seen[] = $m[2];
        }
        $this->assertGreaterThanOrEqual(15, count(array_unique($seen)), 'categories should be easy to tell apart');
        $this->assertStringContainsString('class="ic cat-pharmacy"', '<span class="ic ' . category_class('pharmacy') . '">');
    }
}
