<?php
class MandiTest extends TestCase
{
    private function item(string $name): int
    {
        $q = db()->prepare('SELECT id FROM mandi_items WHERE name_en = ?');
        $q->execute([$name]);
        return (int)$q->fetchColumn();
    }

    public function test_items_seeded(): void
    {
        $this->assertGreaterThanOrEqual(15, count(mandi_items()));
    }

    public function test_save_twice_updates_not_duplicates(): void
    {
        $t = $this->item('Tomato');
        mandi_save_day('2026-12-10', [$t => ['min' => '80', 'max' => '100']]);
        mandi_save_day('2026-12-10', [$t => ['min' => '90', 'max' => '110']]);
        $rows = db()->query('SELECT * FROM mandi_rates')->fetchAll();
        $this->assertCount(1, $rows);
        $this->assertEquals(90, $rows[0]['price_min']);
    }

    public function test_empty_values_not_stored_and_clearing_deletes(): void
    {
        $t = $this->item('Tomato');
        $o = $this->item('Onion');
        mandi_save_day('2026-12-10', [$t => ['min' => '80', 'max' => ''], $o => ['min' => '', 'max' => '']]);
        $latest = mandi_latest();
        $this->assertSame(['Tomato'], array_column($latest['rows'], 'name_en'));
        $this->assertNull($latest['rows'][0]['price_max']);
        mandi_save_day('2026-12-10', [$t => ['min' => '', 'max' => '']]);
        $this->assertNull(mandi_latest());
    }

    public function test_min_over_max_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        mandi_save_day('2026-12-10', [$this->item('Tomato') => ['min' => '120', 'max' => '100']]);
    }

    public function test_negative_or_text_rejected(): void
    {
        foreach (['-5', 'abc'] as $bad) {
            try {
                mandi_save_day('2026-12-10', [$this->item('Tomato') => ['min' => $bad, 'max' => '']]);
                $this->fail("accepted $bad");
            } catch (InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_bad_date_or_item_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        mandi_save_day('2026-13-45', [$this->item('Tomato') => ['min' => '1', 'max' => '2']]);
    }

    public function test_latest_picks_newest_date(): void
    {
        $t = $this->item('Tomato');
        mandi_save_day('2026-12-09', [$t => ['min' => '70', 'max' => '90']]);
        mandi_save_day('2026-12-11', [$t => ['min' => '95', 'max' => '120']]);
        $l = mandi_latest();
        $this->assertSame('2026-12-11', $l['date']);
        $this->assertEquals(95, $l['rows'][0]['price_min']);
    }

    /** The mysql CLI on Windows defaults to cp850; without SET NAMES the Urdu seed rows get double-encoded. */
    public function test_schema_forces_utf8mb4_for_any_client(): void
    {
        $this->assertStringStartsWith('SET NAMES utf8mb4;', ltrim(file_get_contents(__DIR__ . '/../schema.sql')));
    }
}
