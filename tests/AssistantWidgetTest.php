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
            $this->assertMatchesRegularExpression('/src="assistant\.js\?v=\d+"/', $h, $p);
        }
    }

    public function test_pages_use_the_new_names_only(): void
    {
        foreach (['index.php?lang=en' => 'Ask Lehar', 'index.php?lang=ur' => 'لہر سے پوچھیں'] as $p => $ask) {
            $h = $this->page($p);
            $this->assertStringContainsString($ask, $h, $p);
            $text = strip_tags(preg_replace('~<(script|style)\b.*?</\1>~s', '', $h));
            $this->assertDoesNotMatchRegularExpression('/\bDIS\b|Ask AI|D\.I\. Khan Directory/', $text, $p);
        }
    }

    public function test_welcome_orb_and_progress_steps(): void
    {
        $h = $this->page('index.php?lang=ur');
        $this->assertStringContainsString('class="orb orb-lg"', $h);
        $this->assertMatchesRegularExpression('/data-steps="([^"]+)"/', $h);
        preg_match('/data-steps="([^"]+)"/', $h, $m);
        $steps = json_decode(html_entity_decode($m[1], ENT_QUOTES), true);
        $this->assertCount(3, $steps);
        foreach ($steps as $s) $this->assertMatchesRegularExpression('/\p{Arabic}/u', $s);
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
        $hasScript = (bool)preg_match('/src="voice\.js\?v=\d+"/', $h);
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

    public function test_input_has_autocomplete_list_filled_safely(): void
    {
        $h = $this->page('index.php');
        $this->assertMatchesRegularExpression('/<input id="ask-q"[^>]*list="ask-hints"/', $h);
        $this->assertStringContainsString('<datalist id="ask-hints"></datalist>', $h);
        $js = file_get_contents(__DIR__ . '/../public/assistant.js');
        $this->assertStringContainsString("fetch('ask_hints.php'", $js);
        $this->assertStringContainsString('.value = h', $js); // hints are set as values, never as HTML
    }
}
