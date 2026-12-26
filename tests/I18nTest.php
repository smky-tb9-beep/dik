<?php
class I18nTest extends PHPUnit\Framework\TestCase
{
    protected function tearDown(): void
    {
        set_lang('en');
    }

    public function test_english_is_identity(): void
    {
        set_lang('en');
        $this->assertSame('Directory', t('Directory'));
    }

    public function test_urdu_translation(): void
    {
        set_lang('ur');
        $this->assertSame('ڈائریکٹری', t('Directory'));
        $this->assertSame('rtl', text_dir());
    }

    public function test_missing_urdu_falls_back_to_english(): void
    {
        set_lang('ur');
        $this->assertSame('Not a real string xyz', t('Not a real string xyz'));
    }

    public function test_placeholders(): void
    {
        set_lang('en');
        $this->assertSame('Added: Shop A', t('Added: {name}', ['name' => 'Shop A']));
        set_lang('ur');
        $this->assertStringContainsString('Shop A', t('Added: {name}', ['name' => 'Shop A']));
    }

    public function test_lang_only_accepts_en_or_ur(): void
    {
        $this->assertSame('en', pick_lang('fr', null));
        $this->assertSame('ur', pick_lang('ur', 'en'));
        $this->assertSame('ur', pick_lang(null, 'ur'));
        $this->assertSame('en', pick_lang(null, '<script>'));
    }

    public function test_category_label_translated(): void
    {
        set_lang('ur');
        $this->assertNotSame('Pharmacies', category_label('pharmacy'));
        set_lang('en');
        $this->assertSame('Pharmacies', category_label('pharmacy'));
    }

    /** Every t('literal') in the code base has an Urdu entry. */
    public function test_every_string_has_urdu(): void
    {
        $ur = require __DIR__ . '/../lang/ur.php';
        $files = array_merge(glob(__DIR__ . '/../src/*.php'), glob(__DIR__ . '/../public/*.php'));
        $missing = [];
        foreach ($files as $f) {
            preg_match_all("/\\bt\\('((?:[^'\\\\]|\\\\.)*)'/", file_get_contents($f), $m);
            if (preg_match('/\\bt\\("/', file_get_contents($f))) $missing[] = basename($f) . ': use single quotes in t() so this test can see the string';
            foreach ($m[1] as $s) {
                $s = stripslashes($s);
                if (!isset($ur[$s])) $missing[] = basename($f) . ': ' . $s;
            }
        }
        foreach (review_reasons_en() as $r) if (!isset($ur[$r])) $missing[] = "reason: $r";
        foreach (CATEGORIES as $label) if (!isset($ur[$label])) $missing[] = "category: $label";
        $this->assertSame([], array_values(array_unique($missing)));
    }

    public function test_dates_use_urdu_month_names(): void
    {
        set_lang('en');
        $this->assertSame('12 Dec 2026', fmt_date('2026-12-12'));
        set_lang('ur');
        $this->assertSame('12 دسمبر 2026', fmt_date('2026-12-12'));
    }
}
