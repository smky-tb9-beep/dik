<?php
class AdminDonorsTest extends TestCase
{
    private function donor(string $area = 'Paharpur'): int
    {
        $u = $this->makeUser("d$area@x.com");
        donor_save($u, ['healthy' => '1', 'agree' => '1', 'blood_group' => 'O+', 'area' => $area, 'phone' => '0333-7654321', 'available' => '1']);
        $this->approveDonors();
        return (int)donor_get($u)['id'];
    }

    public function test_hidden_donor_missing_from_search(): void
    {
        $id = $this->donor();
        $this->assertCount(1, donors_search('O+', null));
        donor_set_hidden($id, true);
        $this->assertCount(0, donors_search('O+', null));
    }

    public function test_hidden_donor_missing_from_assistant(): void
    {
        donor_set_hidden($this->donor('Paharpur'), true);
        $a = assistant_answer('O+ blood', null);
        $this->assertStringNotContainsString('Paharpur', $a['html']);
    }

    public function test_restore_shows_again(): void
    {
        $id = $this->donor();
        donor_set_hidden($id, true);
        donor_set_hidden($id, false);
        $this->assertCount(1, donors_search('O+', null));
    }

    public function test_hiding_keeps_available_flag_and_survives_donor_edit(): void
    {
        $u = $this->makeUser('self@x.com');
        donor_save($u, ['healthy' => '1', 'agree' => '1', 'blood_group' => 'A+', 'area' => 'Saddar', 'phone' => '0300-1112223', 'available' => '1']);
        $id = (int)donor_get($u)['id'];
        donor_set_hidden($id, true);
        $this->assertSame(1, (int)donor_get($u)['available']);
        donor_save($u, ['healthy' => '1', 'agree' => '1', 'blood_group' => 'A+', 'area' => 'Saddar Bazar', 'phone' => '0300-1112223', 'available' => '1']);
        $this->assertSame(1, (int)donor_get($u)['hidden']); // the donor cannot un-hide themselves
    }

    public function test_admin_list_includes_hidden(): void
    {
        $a = $this->donor('Alpha');
        donor_set_hidden($this->donor('Beta'), true);
        $rows = donors_admin();
        $this->assertCount(2, $rows);
        $this->assertArrayHasKey('name', $rows[0]);
    }
}
