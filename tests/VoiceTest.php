<?php
class VoiceTest extends TestCase
{
    public function test_parse_text(): void
    {
        $this->assertSame('سب سے قریب فارمیسی کہاں ہے؟', voice_parse(['result' => ['text' => ' سب سے قریب فارمیسی کہاں ہے؟ ']]));
        $this->assertSame('What is the tomato price?', voice_parse(['result' => ['text' => 'What is the tomato price?']]));
    }

    public function test_parse_rejects_devanagari_and_empty(): void
    {
        $this->assertNull(voice_parse(['result' => ['text' => 'दी आई खान में O positive blood चाहिए']]));
        $this->assertNull(voice_parse(['result' => ['text' => '   ']]));
        $this->assertNull(voice_parse(['success' => false]));
        $this->assertNull(voice_parse(null));
    }

    public function test_parse_trims_to_300(): void
    {
        $this->assertSame(300, mb_strlen(voice_parse(['result' => ['text' => str_repeat('ب', 400)]])));
    }

    public function test_transcribe_sends_urdu_hint(): void
    {
        $sent = null;
        $text = voice_transcribe('abc', function (array $body) use (&$sent) { $sent = $body; return ['result' => ['text' => 'ok']]; });
        $this->assertSame('ok', $text);
        $this->assertSame('ur', $sent['language']);
        $this->assertSame(VOICE_PROMPT, $sent['initial_prompt']);
        $this->assertSame(base64_encode('abc'), $sent['audio']);
        $this->assertDoesNotMatchRegularExpression('/[A-Za-z]/', VOICE_PROMPT); // Latin words bring Hindi script back
    }

    public function test_transcribe_counts_call(): void
    {
        voice_transcribe('abc', function () { return ['result' => ['text' => 'ok']]; });
        $this->assertSame(2, ai_usage_today()['calls']); // detect, then the Urdu pass
    }

    public function test_english_speech_stays_english(): void
    {
        $bodies = [];
        $text = voice_transcribe('abc', function (array $body) use (&$bodies) {
            $bodies[] = $body;
            return ['result' => ['text' => 'Hi, how are you?', 'transcription_info' => ['language' => 'en', 'language_probability' => 0.99]]];
        });
        $this->assertSame('Hi, how are you?', $text);
        $this->assertCount(1, $bodies);
        $this->assertArrayNotHasKey('language', $bodies[0]);
        $this->assertSame(1, ai_usage_today()['calls']);
    }

    public function test_unsure_english_goes_to_the_urdu_pass(): void
    {
        $text = voice_transcribe('abc', function (array $body) {
            return isset($body['language'])
                ? ['result' => ['text' => 'ٹماٹر کی قیمت']]
                : ['result' => ['text' => 'Tomato key', 'transcription_info' => ['language' => 'en', 'language_probability' => 0.4]]];
        });
        $this->assertSame('ٹماٹر کی قیمت', $text);
    }

    public function test_no_second_request_after_a_failed_one(): void
    {
        $n = 0;
        $this->assertNull(voice_transcribe('abc', function () use (&$n) { $n++; return null; }));
        $this->assertSame(1, $n);
    }

    public function test_transcribe_stops_at_cap(): void
    {
        db()->prepare('INSERT INTO ai_usage (day, calls) VALUES (?, ?)')->execute([gmdate('Y-m-d'), AI_DAILY_CAP]);
        $called = false;
        $this->assertNull(voice_transcribe('abc', function () use (&$called) { $called = true; return ['result' => ['text' => 'x']]; }));
        $this->assertFalse($called);
    }

    public function test_off_without_token(): void
    {
        $this->assertNull(voice_transcribe('abc'));
    }

    private function post(array $fields, ?string $cookieJar = null): int
    {
        $ch = curl_init('http://localhost/DIS/public/listen.php');
        $opts = [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $fields, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20];
        if ($cookieJar) $opts += [CURLOPT_COOKIEFILE => $cookieJar, CURLOPT_COOKIEJAR => $cookieJar];
        curl_setopt_array($ch, $opts);
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code === 0) $this->markTestSkipped('Apache not reachable');
        return $code;
    }

    public function test_listen_rejects_without_csrf(): void
    {
        $f = tempnam(sys_get_temp_dir(), 'v');
        file_put_contents($f, str_repeat('a', 5000));
        $this->assertSame(400, $this->post(['audio' => new CURLFile($f, 'audio/webm'), 'csrf' => 'nope']));
        unlink($f);
    }

    public function test_listen_rejects_big_upload(): void
    {
        $jar = tempnam(sys_get_temp_dir(), 'jar');
        $ch = curl_init('http://localhost/DIS/public/index.php');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_TIMEOUT => 20]);
        $html = (string)curl_exec($ch);
        unset($ch); // PHP 8: the cookie jar is written when the handle is freed (curl_close is a no-op)
        if (!preg_match('/<meta name="csrf" content="([a-f0-9]{64})">/', $html, $m)) $this->markTestSkipped('Apache not reachable');
        $f = tempnam(sys_get_temp_dir(), 'v');
        file_put_contents($f, str_repeat('a', 1100 * 1024));
        $code = $this->post(['audio' => new CURLFile($f, 'audio/webm'), 'csrf' => $m[1]], $jar);
        unlink($f);
        unlink($jar);
        $this->assertSame(413, $code);
    }
}
