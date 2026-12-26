<?php
class UpgradesTest extends TestCase
{
    public function test_whatsapp_and_directions_urls(): void
    {
        $this->assertSame('https://wa.me/923001234567', whatsapp_url('0300-1234567'));
        $this->assertSame('https://wa.me/923331234567', whatsapp_url('+92 333 1234567'));
        $this->assertNull(whatsapp_url('0966-712345')); // landline
        $this->assertNull(whatsapp_url(null));

        $this->assertSame('https://www.google.com/maps/dir/?api=1&destination=31.8313%2C70.9017', directions_url(31.8313, 70.9017));
        $this->assertNull(directions_url(null, 70.9017));
    }

    public function test_multi_word_and_roman_urdu_variant_search(): void
    {
        $this->makeBusiness(['name' => 'Shifa Pharmacy', 'area' => 'Saddar', 'category' => 'pharmacy']);
        $this->makeBusiness(['name' => 'City Hospital', 'area' => 'Circular Road', 'category' => 'hospital']);

        $r1 = listing_search('shifa sadar', null); // multi-word across name+area + Roman Urdu variant
        $this->assertSame(1, $r1['total']);
        $this->assertSame('Shifa Pharmacy', $r1['items'][0]['name']);

        $r2 = listing_search('haspatal sarkular', null);
        $this->assertSame(1, $r2['total']);
        $this->assertSame('City Hospital', $r2['items'][0]['name']);
    }

    public function test_near_me_distance_sorting(): void
    {
        $this->makeBusiness(['name' => 'Far Place', 'lat' => 31.9000, 'lng' => 70.9500]);
        $this->makeBusiness(['name' => 'Close Place', 'lat' => 31.8315, 'lng' => 70.9019]);
        $this->makeBusiness(['name' => 'No Coords', 'lat' => null, 'lng' => null]);

        $r = listing_search(null, null, 1, 20, 31.8313, 70.9017);
        $names = array_column($r['items'], 'name');
        $this->assertSame(['Close Place', 'Far Place', 'No Coords'], $names);
        $this->assertNotNull($r['items'][0]['distance_km']);
        $this->assertNull($r['items'][2]['distance_km']);
    }

    public function test_smart_cache_reuses_rephrased_and_pinned_questions(): void
    {
        ai_saved_add('How to apply for domicile certificate in DI Khan?', 'Visit the DC Office in D.I. Khan.');
        $calls = 0;
        $fake = function () use (&$calls) { $calls++; return ['result' => ['response' => 'fresh']]; };

        // Rephrased with same content words / high overlap -> hits pinned answer for 0 calls
        $ans = ai_answer('domicile certificate apply DI Khan', $fake);
        $this->assertSame('Visit the DC Office in D.I. Khan.', $ans);
        $this->assertSame(0, $calls);
        $this->assertSame(1, ai_usage_today()['reused']);
    }

    public function test_multi_turn_history_and_followup_retrieval(): void
    {
        $this->makeBusiness([
            'name' => 'Kashmir Tyre Works',
            'category' => 'other',
            'area' => 'Circular Road',
            'phone' => '0300-1234567',
            'hours' => '8am-9pm',
        ]);
        $seenSystem = '';
        $seenHistory = [];
        $history = [
            ['role' => 'user', 'content' => 'Where is Kashmir Tyre Works? My phone is 0311-9999999'],
            ['role' => 'assistant', 'content' => 'Kashmir Tyre Works is on Circular Road.'],
        ];
        $ans = ai_answer('What are their opening hours?', function ($s, $q, $h) use (&$seenSystem, &$seenHistory) {
            $seenSystem = $s;
            $seenHistory = $h;
            return ['result' => ['response' => 'Kashmir Tyre Works is open 8am-9pm.']];
        }, $history);

        $this->assertSame('Kashmir Tyre Works is open 8am-9pm.', $ans);
        $this->assertStringContainsString('8am-9pm', $seenSystem);
        $this->assertCount(2, $seenHistory);
        $this->assertStringNotContainsString('0311-9999999', $seenHistory[0]['content']); // PII scrubbed in history
        $this->assertSame(0, (int)db()->query('SELECT COUNT(*) FROM ai_answers')->fetchColumn()); // follow-up not cached globally
    }

    public function test_multi_table_rag_includes_jobs_notices_and_mandi(): void
    {
        $uid = $this->makeUser('u@x.pk');
        db()->prepare("INSERT INTO jobs (user_id, title, employer, area, description, contact, expires_at, status)
            VALUES (?, 'Accountant Needed', 'Indus Traders', 'Saddar', 'Full time accountant', '0345-7654321', DATE_ADD(CURDATE(), INTERVAL 10 DAY), 'approved')")
            ->execute([$uid]);
        db()->prepare("INSERT INTO notices (user_id, title, body, expires_at, status)
            VALUES (?, 'Water Supply Maintenance', 'Supply off in Cantt tomorrow morning.', DATE_ADD(CURDATE(), INTERVAL 5 DAY), 'approved')")
            ->execute([$uid]);

        $seenSystem = '';
        $ans = ai_answer('Any accountant vacancy or water maintenance update?', function ($s) use (&$seenSystem) {
            $seenSystem = $s;
            return ['result' => ['response' => 'Indus Traders needs an Accountant (0345-7654321). Water supply maintenance is scheduled in Cantt.']];
        });

        $this->assertStringContainsString('Indus Traders', $seenSystem);
        $this->assertStringContainsString('Water Supply Maintenance', $seenSystem);
        $this->assertNotNull($ans); // job contact phone passes ai_phones_ok
    }

    public function test_assistant_geo_proximity_fallback_for_landmark(): void
    {
        $this->makeBusiness(['name' => 'Far Pharmacy', 'category' => 'pharmacy', 'lat' => 31.81826, 'lng' => 70.82344]);
        $this->makeBusiness(['name' => 'Capsule Pharmacy', 'category' => 'pharmacy', 'address' => 'Fowara Chowk', 'lat' => 31.83375, 'lng' => 70.91066]);
        $this->makeBusiness(['name' => 'Shayan Dawakhana', 'category' => 'pharmacy', 'address' => 'Chota Bazar', 'lat' => 31.82836, 'lng' => 70.90466]);

        $a = assistant_answer('what pharmacy are near the Saddar Market', null);
        $this->assertTrue($a['understood']);
        $this->assertStringContainsString('Closest Pharmacies near', $a['html']);
        $this->assertStringContainsString('0.1 km', $a['html']);
        // Capsule Pharmacy (0.1 km) must appear before Shayan Dawakhana (0.8 km), and 8.3 km Far Pharmacy excluded when within-5km matches exist
        $this->assertLessThan(strpos($a['html'], 'Shayan Dawakhana'), strpos($a['html'], 'Capsule Pharmacy'));
        $this->assertStringNotContainsString('Far Pharmacy', $a['html']);
    }

    public function test_multi_intent_compound_query_answers_all_parts(): void
    {
        $this->makeBusiness(['name' => 'Capsule Pharmacy', 'category' => 'pharmacy', 'area' => 'Saddar']);
        $uid = $this->makeUser('donor@x.pk');
        donor_save($uid, ['healthy' => '1', 'agree' => '1', 'blood_group' => 'O+', 'area' => 'Saddar', 'phone' => '0300-1112233', 'available' => '1']);
        $this->approveDonors();
        $potatoId = (int)db()->query("SELECT id FROM mandi_items WHERE name_en = 'Potato'")->fetchColumn();
        mandi_save_day(date('Y-m-d'), [$potatoId => ['min' => '70', 'max' => '90']]);

        $a = assistant_answer('tell me what pharmacy is near me and tell me what is pottatoes rate in mandi and any donor is avalble', null);
        $this->assertSame('multi', $a['intent']);
        $this->assertTrue($a['understood']);
        $this->assertStringContainsString('Capsule Pharmacy', $a['html']);
        $this->assertStringContainsString('70 – 90', $a['html']);
        $this->assertStringContainsString('O+', $a['html']);
    }

    public function test_voice_speak_picks_urdu_and_english_neural_voices(): void
    {
        $seen = [];
        $fake = function (string $ssml) use (&$seen): string { $seen[] = $ssml; return 'FAKE_MP3'; };
        $this->assertSame('FAKE_MP3', voice_speak('ڈی آئی خان میں خوش آمدید', $fake));
        $this->assertSame('FAKE_MP3', voice_speak('Welcome to D.I. Khan', $fake));
        $this->assertStringContainsString('ur-PK-UzmaNeural', $seen[0]);
        $this->assertStringContainsString('en-US-AriaNeural', $seen[1]);
    }
}
