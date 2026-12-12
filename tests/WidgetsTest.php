<?php
class WidgetsTest extends PHPUnit\Framework\TestCase
{
    private string $url = 'https://example.test/data';

    protected function setUp(): void
    {
        foreach (glob(CACHE_DIR . '/*.json') ?: [] as $f) unlink($f);
    }

    public function test_fetches_and_caches(): void
    {
        $this->assertSame(['a' => 1], cached_json($this->url, 60, function () { return '{"a":1}'; }));
        $calls = 0;
        $r = cached_json($this->url, 60, function () use (&$calls) { $calls++; return '{"a":2}'; });
        $this->assertSame(0, $calls);
        $this->assertSame(['a' => 1], $r);
    }

    public function test_stale_cache_used_when_fetch_fails(): void
    {
        cached_json($this->url, 60, function () { return '{"a":1}'; });
        touch(CACHE_DIR . '/' . sha1($this->url) . '.json', time() - 3600);
        $this->assertSame(['a' => 1], cached_json($this->url, 60, function () { return null; }));
    }

    public function test_invalid_json_counts_as_failure(): void
    {
        $this->assertNull(cached_json($this->url, 60, function () { return '<html>error</html>'; }));
    }

    public function test_null_when_no_cache_and_fetch_fails(): void
    {
        $this->assertNull(cached_json($this->url, 60, function () { return null; }));
    }

    public function test_weather_label(): void
    {
        $this->assertSame('Clear', weather_label(0));
        $this->assertSame('Partly cloudy', weather_label(2));
        $this->assertSame('Rain', weather_label(61));
        $this->assertSame('Thunderstorm', weather_label(95));
        $this->assertSame('—', weather_label(500));
    }

    public function test_failed_refresh_backs_off_instead_of_retrying_every_request(): void
    {
        cached_json($this->url, 60, function () { return '{"a":1}'; });
        touch(CACHE_DIR . '/' . sha1($this->url) . '.json', time() - 3600);
        cached_json($this->url, 60, function () { return null; });
        $calls = 0;
        $r = cached_json($this->url, 60, function () use (&$calls) { $calls++; return null; });
        $this->assertSame(0, $calls);
        $this->assertSame(['a' => 1], $r);
    }
}
