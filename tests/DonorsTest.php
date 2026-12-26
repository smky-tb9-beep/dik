<?php
class DonorsTest extends TestCase
{
    private function d(array $over = []): array
    {
        return $over + ['healthy' => '1', 'agree' => '1', 'blood_group' => 'O+', 'area' => 'Muslim Bazar', 'phone' => '0300-1234567', 'available' => '1', 'last_donated' => ''];
    }

    public function test_save_then_update_keeps_one_row(): void
    {
        $u = $this->makeUser();
        donor_save($u, $this->d());
        donor_save($u, $this->d(['healthy' => '1', 'agree' => '1', 'blood_group' => 'A-', 'area' => 'Saddar']));
        $rows = db()->query('SELECT * FROM donors')->fetchAll();
        $this->assertCount(1, $rows);
        $this->assertSame('A-', $rows[0]['blood_group']);
        $this->assertSame('A-', donor_get($u)['blood_group']);
    }

    public function test_invalid_group_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        donor_save($this->makeUser(), $this->d(['blood_group' => 'C+']));
    }

    public function test_invalid_phone_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        donor_save($this->makeUser(), $this->d(['phone' => '12']));
    }

    public function test_future_last_donated_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        donor_save($this->makeUser(), $this->d(['last_donated' => date('Y-m-d', strtotime('+3 days'))]));
    }

    public function test_unavailable_hidden_and_group_filter(): void
    {
        donor_save($this->makeUser('a@x.com'), $this->d(['blood_group' => 'O+']));
        donor_save($this->makeUser('b@x.com'), $this->d(['blood_group' => 'B+']));
        donor_save($this->makeUser('c@x.com'), $this->d(['blood_group' => 'O+', 'available' => '']));
        $this->approveDonors();
        $this->assertCount(2, donors_search(null, null));
        $this->assertSame(['O+'], array_column(donors_search('O+', null), 'blood_group'));
        $this->assertCount(2, donors_search('weird', null)); // unknown group = no filter
    }

    public function test_area_match_first_then_longest_since_donation(): void
    {
        donor_save($this->makeUser('a@x.com'), $this->d(['area' => 'Saddar', 'last_donated' => date('Y-m-d', strtotime('-100 days'))]));
        donor_save($this->makeUser('b@x.com'), $this->d(['area' => 'Saddar', 'last_donated' => date('Y-m-d', strtotime('-200 days'))]));
        donor_save($this->makeUser('c@x.com'), $this->d(['area' => 'Topanwala']));
        $this->approveDonors();
        $r = donors_search(null, 'topan');
        $this->assertSame('Topanwala', $r[0]['area']);
        $this->assertSame(date('Y-m-d', strtotime('-200 days')), $r[1]['last_donated']);
    }

    public function test_delete(): void
    {
        $u = $this->makeUser();
        donor_save($u, $this->d());
        donor_delete($u);
        $this->assertNull(donor_get($u));
        $this->assertSame([], donors_search(null, null));
    }
}
