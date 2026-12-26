<?php
class SuggestionsTest extends TestCase
{
    private function biz(int $id): array
    {
        return db()->query("SELECT * FROM businesses WHERE id = $id")->fetch();
    }

    public function test_blank_suggestion_rejected(): void
    {
        $id = $this->makeBusiness();
        $this->expectException(InvalidArgumentException::class);
        suggestion_create($id, ['phone' => '  ', 'hours' => ' ', 'address' => '', 'note' => '   ']);
    }

    public function test_bad_phone_rejected(): void
    {
        $id = $this->makeBusiness();
        $this->expectException(InvalidArgumentException::class);
        suggestion_create($id, ['phone' => 'call me']);
    }

    public function test_unknown_or_hidden_business_rejected(): void
    {
        $hidden = $this->makeBusiness(['status' => 'rejected']);
        foreach ([999999, $hidden] as $id) {
            try {
                suggestion_create($id, ['hours' => '9-5']);
                $this->fail("accepted for $id");
            } catch (InvalidArgumentException $e) {
                $this->assertSame(t('Not found.'), $e->getMessage());
            }
        }
    }

    public function test_nothing_changes_until_applied(): void
    {
        $id = $this->makeBusiness(['hours' => 'old']);
        suggestion_create($id, ['hours' => 'Fri 9am-1pm']);
        $this->assertSame('old', $this->biz($id)['hours']);
        $this->assertCount(1, suggestions_pending());
        $this->assertSame('old', suggestions_pending()[0]['current_hours']);
    }

    public function test_apply_copies_only_filled_fields(): void
    {
        $id = $this->makeBusiness(['hours' => 'keep', 'source' => 'osm', 'osm_id' => 'node/9']);
        $s = suggestion_create($id, ['phone' => '0300-1112223', 'hours' => '']);
        suggestion_apply($s);
        $b = $this->biz($id);
        $this->assertSame('03001112223', $b['phone_norm']);
        $this->assertSame('keep', $b['hours']);
        $this->assertSame('admin', $b['source']); // protected from the next OSM import
        $this->assertSame([], suggestions_pending());
    }

    public function test_closed_hides_listing(): void
    {
        $id = $this->makeBusiness();
        suggestion_apply(suggestion_create($id, ['closed' => '1']));
        $this->assertSame('rejected', $this->biz($id)['status']);
    }

    public function test_dismiss_leaves_listing(): void
    {
        $id = $this->makeBusiness(['hours' => 'old']);
        $s = suggestion_create($id, ['hours' => 'Fri 9am-1pm', 'closed' => '1']);
        suggestion_dismiss($s);
        $b = $this->biz($id);
        $this->assertSame('old', $b['hours']);
        $this->assertSame('approved', $b['status']);
        $this->expectException(InvalidArgumentException::class);
        suggestion_apply($s); // no longer pending
    }

    public function test_apply_to_hidden_listing_keeps_it_hidden(): void
    {
        $id = $this->makeBusiness();
        $s = suggestion_create($id, ['hours' => 'Mon-Fri 10am-6pm']);
        listing_set_status($id, 'rejected');
        suggestion_apply($s);
        $b = $this->biz($id);
        $this->assertSame('Mon-Fri 10am-6pm', $b['hours']);
        $this->assertSame('rejected', $b['status']);
    }

    public function test_counts_include_pending_corrections(): void
    {
        $id = $this->makeBusiness();
        suggestion_create($id, ['note' => 'moved next door']);
        $this->assertSame(1, admin_quality_counts()['corrections']);
    }
}
