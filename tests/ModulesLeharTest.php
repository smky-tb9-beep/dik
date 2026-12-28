<?php
/** Lehar inside one module of the app: a bare question is about that module, and "See all" opens the same list. */
class ModulesLeharTest extends TestCase
{
    private function shop(string $name, string $cat, array $over = []): int
    {
        return $this->makeBusiness($over + ['name' => $name, 'category' => $cat, 'area' => null]);
    }

    private function ask(string $q, string $module = '', array $history = []): array
    {
        return api_ask_structured($q, null, null, null, $history, $module);
    }

    private function names(array $r): array
    {
        $n = array_column($r['cards'], 'name');
        sort($n);
        return $n;
    }

    private function sample(): void
    {
        $this->shop('Sample Karahi', 'restaurant', ['address' => 'Bannu Road', 'phone' => '0966-111111']);
        $this->shop('Sample Diner', 'restaurant', ['address' => 'Circular Road']);
        $this->shop('Sample Pharmacy', 'pharmacy', ['address' => 'Bannu Road']);
        $this->shop('Dr Sample', 'doctor', ['address' => 'Bannu Road']);
    }

    private function job(string $title, string $area = 'Bannu Road', string $type = 'other'): void
    {
        $u = $this->makeUser(uniqid() . '@x.com');
        $id = job_create($u, ['kind' => 'private', 'employer' => 'Sample Office', 'area' => $area, 'expires_at' => date('Y-m-d', strtotime('+7 days')),
            'contact' => '03001234567', 'phone' => '03001234567', 'apply_phone' => '1', 'description' => 'Office work every day of the week.', 'posts' => [['name' => $title, 'type' => $type]]]);
        job_set_status($id, 'approved');
    }

    public function test_a_bare_question_uses_the_module(): void
    {
        $this->sample();
        $this->assertSame(['Sample Karahi'], $this->names($this->ask('bannu road', 'restaurant')));
        $this->assertSame(['Sample Pharmacy'], $this->names($this->ask('bannu road', 'pharmacy')));
        $this->assertSame(['Sample Diner', 'Sample Karahi'], $this->names($this->ask('sasta?', 'restaurant')));
        $this->assertSame('jobs', $this->ask('saddar', 'jobs')['intent']);
        $this->assertSame('notices', $this->ask('saddar', 'notices')['intent']);
        $this->assertSame('donors', $this->ask('saddar', 'blood')['intent']);
    }

    public function test_a_follow_up_keeps_the_module(): void
    {
        $this->sample();
        $r = $this->ask('phone number', 'restaurant', [['role' => 'user', 'content' => 'bannu road'], ['role' => 'assistant', 'content' => 'I found 1 place:']]);
        $this->assertStringContainsString('0966', json_encode($r));
        $this->assertSame(['Sample Karahi'], $this->names($r));
    }

    public function test_another_subject_and_emergencies_are_never_changed(): void
    {
        $this->sample();
        foreach (['blood chahiye', 'doctor', 'eid kab hai', 'gold rate', 'accident ho gaya', 'aag lag gayi', 'hello', 'Sample Pharmacy', 'jobs', 'what is python', 'who is the prime minister', 'namaz ka waqt'] as $q) {
            foreach (['restaurant', 'jobs', 'notices', 'mandi'] as $m) $this->assertEquals($this->ask($q), $this->ask($q, $m), "$q in $m");
        }
    }

    public function test_an_unknown_module_is_ignored(): void
    {
        $this->sample();
        foreach (['nonsense', "restaurant' OR 1", 'calendar'] as $m) $this->assertEquals($this->ask('bannu road'), $this->ask('bannu road', $m));
        $this->assertSame('bannu road', module_question('bannu road', 'nonsense'));
    }

    public function test_see_all_opens_the_same_list(): void
    {
        for ($i = 1; $i <= 14; $i++) $this->shop("BBQ Place $i", 'restaurant');
        for ($i = 1; $i <= 3; $i++) $this->shop("Quiet Place $i", 'restaurant');
        foreach (['bbq restaurant' => 14, 'restaurant' => 17] as $q => $n) {
            $s = $this->ask($q)['see_all'];
            $this->assertSame([$n, 'restaurant'], [$s['total'], $s['module']], $q);
            $list = listing_search($s['q'], $s['module'], 1, 50, null, null, [null, null], true,
                array_merge(details_filters_from($s['module'], $s['filters']), submenu_filter($s['module'], $s['sub'])));
            $this->assertSame($n, $list['total'], $q);
        }
        $this->assertSame('bbq', $this->ask('bbq restaurant')['see_all']['sub']);
    }

    public function test_no_see_all_when_everything_is_shown(): void
    {
        $this->sample();
        $this->assertNull($this->ask('restaurant')['see_all']);
        $this->assertNull($this->ask('eid kab hai')['see_all']);
        $this->assertNull($this->ask('hello')['see_all']);
    }

    public function test_see_all_jobs(): void
    {
        for ($i = 1; $i <= 7; $i++) $this->job("Helper $i");
        $s = $this->ask('jobs')['see_all'];
        $this->assertSame(['jobs', 7], [$s['module'], $s['total']]);
    }

    public function test_paid_places_do_not_move_up(): void
    {
        for ($i = 1; $i <= 6; $i++) $this->shop("Place $i", 'restaurant', ['address' => 'Bannu Road']);
        $before = array_column($this->ask('bannu road', 'restaurant')['cards'], 'name');
        db()->exec("UPDATE businesses SET featured_until = CURDATE() + INTERVAL 9 DAY WHERE name = 'Place 6'");
        $this->assertSame($before, array_column($this->ask('bannu road', 'restaurant')['cards'], 'name'));
    }

    public function test_ordinary_sentences_are_never_changed(): void
    {
        $this->sample();
        $says = ['bacha beemar hai', 'bacha gum gaya', 'mera phone chori ho gaya', 'joke sunao', 'latifa sunao', 'cricket score', '1 dollar kitne ka', 'what about multan',
            'good night', 'shab bakhair', 'time kya hai', 'what time is it', 'haan', 'no', 'bohat acha', 'بچہ بیمار ہے', 'شب بخیر', 'وقت کیا ہے', 'بہت اچھا'];
        foreach ($says as $q) foreach (['mandi', 'restaurant', 'jobs', 'notices', 'blood'] as $m) $this->assertSame($q, module_question($q, $m), "$q in $m");
        foreach (['pottatoes', 'tamater', 'chiken'] as $q) $this->assertSame("mandi rate $q", module_question($q, 'mandi'));
        $this->assertSame('restaurant khula hai', module_question('khula hai', 'restaurant'));
    }

    public function test_see_all_without_a_type_and_for_matches(): void
    {
        for ($i = 1; $i <= 8; $i++) $this->shop("Place $i", $i % 2 ? 'restaurant' : 'bank', ['address' => 'Bannu Road']);
        $s = $this->ask('bannu road')['see_all'];
        $this->assertSame(['all', 'bannu road', 8], [$s['module'], $s['q'], $s['total']]);
        for ($i = 1; $i <= 6; $i++) $this->job("Driver $i", 'Cantt', 'driver');
        $this->job('Clerk', 'Cantt', 'office');
        $s = $this->ask('driver job')['see_all'];
        $this->assertSame(['jobs', 6, ['type' => 'driver']], [$s['module'], $s['total'], $s['filters']]);
        $u = $this->makeUser('n@x.com');
        for ($i = 1; $i <= 7; $i++) {
            $id = notice_create($u, ['type' => 'cut', 'title' => "Bijli band $i", 'body' => 'Line repair work in this area.', 'area' => 'Cantt', 'place' => 'Town Hall', 'starts_at' => date('Y-m-d\TH:i', strtotime('+1 day')),
                'ends_at' => date('Y-m-d\TH:i', strtotime('+1 day +2 hours')), 'expires_at' => date('Y-m-d', strtotime('+7 days')), 'source' => 'Power office letter', 'phone' => '03001234567']);
            notice_set_status($id, 'approved');
        }
        $s = $this->ask('bijli')['see_all'];
        $this->assertSame(['notices', 'cut', 7], [$s['module'], $s['sub'], $s['total']]);
    }
}
