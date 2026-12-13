<?php
/** The chat panel is on every page and works for guests (needs a CSRF token in the page). */
class AssistantWidgetTest extends PHPUnit\Framework\TestCase
{
    private function page(string $path): string
    {
        $h = @file_get_contents("http://localhost/DIS/public/$path");
        if ($h === false) $this->markTestSkipped('Apache not reachable');
        return $h;
    }

    public function test_widget_and_token_on_guest_pages(): void
    {
        foreach (['index.php', 'directory.php', 'jobs.php?lang=ur'] as $p) {
            $h = $this->page($p);
            $this->assertMatchesRegularExpression('/<meta name="csrf" content="[a-f0-9]{64}">/', $h, $p);
            $this->assertStringContainsString('<dialog id="ask"', $h, $p);
            $this->assertStringContainsString('src="assistant.js"', $h, $p);
        }
    }

    public function test_script_never_builds_html_from_user_text(): void
    {
        $js = file_get_contents(__DIR__ . '/../public/assistant.js');
        $this->assertLessThan(120, substr_count($js, "\n"));
        // user's own text is only ever set via textContent
        $this->assertStringContainsString('textContent = q', $js);
        $this->assertStringNotContainsString('innerHTML = q', $js);
    }
    public function test_voice_script_and_mic_only_with_ai(): void
    {
        $h = $this->page('index.php');
        $hasScript = strpos($h, 'src="voice.js"') !== false;
        $hasMic = strpos($h, 'class="mic"') !== false;
        $this->assertSame($hasScript, $hasMic);
        $this->assertTrue($hasMic, 'local Apache has an AI token (storage/secrets.php), so the mic should show');
    }

    public function test_voice_script_never_builds_html_from_transcript(): void
    {
        $js = file_get_contents(__DIR__ . '/../public/voice.js');
        $this->assertStringNotContainsString('innerHTML', $js);
        $this->assertStringContainsString('ask:question', $js);
    }
}
