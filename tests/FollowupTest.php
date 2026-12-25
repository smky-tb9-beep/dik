<?php
class FollowupTest extends TestCase
{
    private function talk(string ...$qs): array
    {
        $h = [];
        foreach ($qs as $q) {
            $r = api_ask_structured($q, null, null, null, $h);
            $h[] = ['role' => 'user', 'content' => $q];
            $h[] = ['role' => 'assistant', 'content' => $r['text']];
        }
        return $r;
    }

    public function test_what_counts_as_a_follow_up(): void
    {
        foreach (['what is its phone number' => 'phone', 'iska number do' => 'phone', 'ان کا نمبر' => 'phone', 'and its address' => 'address', 'is it open now' => 'hours', 'fee kitni hai' => 'price',
            'which one is the best' => 'best', 'which is closest' => 'closest', 'کوئی اور' => 'more', 'is there another' => 'more', 'the second one' => 'details'] as $q => $want) {
            $this->assertSame($want, followup_aspect($q)[0] ?? null, $q);
        }
        foreach (['phone number of Rose Hotel', 'when was it established', 'pharmacy near me', 'mobile shop', 'eid kab hai', 'hello', 'thanks'] as $q) $this->assertNull(followup_aspect($q), $q);
    }

    public function test_details_come_from_the_listing_asked_about(): void
    {
        $this->makeBusiness(['name' => 'Rose Hotel', 'category' => 'hotel', 'phone' => '0300-1111111', 'address' => 'Circular Road']);
        $this->makeBusiness(['name' => 'Al Madina book center', 'category' => 'other', 'phone' => '0300-2222222', 'address' => 'its lane']);
        $r = $this->talk('Rose Hotel', 'what is its phone number');
        $this->assertSame(['Rose Hotel'], array_column($r['cards'], 'name'));
        $this->assertStringContainsString('0300-1111111', $r['text']);
        $r = $this->talk('Rose Hotel', 'phone number', 'address'); // the subject is two questions back
        $this->assertStringContainsString('Circular Road', $r['text']);
        $this->assertStringContainsString('opening hours', $this->talk('Rose Hotel', 'is it open now')['text']);
        $this->assertStringContainsString('do not have prices', $this->talk('hotels', 'which one is cheapest')['text']);
        $this->assertStringContainsString('all we have', $this->talk('hotels', 'is there another')['text']);
        $this->assertStringContainsString('do not have prices', $this->talk('domicile kaise banega', 'fee kitni hai')['text']);
        $this->assertStringContainsString('not a forecast', $this->talk('what is the weather', 'and tomorrow')['text']);
        $this->assertNull(followup_answer('its number', null, null, null, [])); // nothing to refer to
        $this->assertStringContainsString('Which place', followup_answer('its number', null, null, null, [['role' => 'user', 'content' => ['x']], 'bad'])['html']);
    }

    public function test_more_results_and_position(): void
    {
        foreach (range(1, 7) as $i) $this->makeBusiness(['name' => "Bank $i", 'category' => 'bank', 'phone' => "0300-000000$i"]);
        $this->assertSame(['Bank 6', 'Bank 7'], array_column($this->talk('banks', 'koi aur')['cards'], 'name'));
        $this->assertSame(['Bank 2'], array_column($this->talk('banks', 'second one number')['cards'], 'name'));
    }

    public function test_other_wrong_turns(): void
    {
        $this->makeBusiness(['name' => 'Quetta Chai Cafe', 'category' => 'restaurant']);
        $this->makeBusiness(['name' => 'Al Noor Fast Food', 'category' => 'restaurant', 'lat' => 31.83, 'lng' => 70.91]);
        $this->makeBusiness(['name' => 'DHQ Hospital', 'category' => 'hospital', 'lat' => 31.83, 'lng' => 70.91]);
        $this->makeBusiness(['name' => 'Dinar Cancer Hospital', 'category' => 'hospital']);
        $this->assertStringContainsString('Quetta Chai Cafe', assistant_answer('Quetta Chai Cafe', null)['html']);
        $this->assertSame('out_of_scope', assistant_answer('hotels in Quetta', null)['intent']);
        $this->assertStringContainsString('No Hospitals found', assistant_answer('address of Al Noor Hospital DI Khan', null)['html']);
        $this->assertStringNotContainsString('Dinar', assistant_answer('government hospital', null)['html']);
        $this->assertStringContainsString('do not have this price', assistant_answer('gold price today', null)['html']);
        $this->assertNotSame('Eggs', assistant_parse('petrol price today')['item']);
        $this->assertStringContainsString('1199', assistant_answer('sui gas helpline number', null)['html']);
        $this->assertStringContainsString('نکاح نامہ', assistant_answer('میرج سرٹیفکیٹ کیسے بنتا ہے', null)['html']);
        $this->assertStringContainsString('current fee', assistant_answer('driving license fee in DI Khan', null)['html']);
        $this->assertSame('I do not have that information.', ai_fix_refusal('Sorry, I can only help with D.I. Khan.', 'who is the MNA of DI Khan'));
        $this->assertSame('Sorry, I can only help with D.I. Khan.', ai_fix_refusal('Sorry, I can only help with D.I. Khan.', 'tell me a joke'));
        $this->assertNull(ai_parse(['result' => ['response' => 'کافر کوٹ بilot قلعہ']]));
    }
}
