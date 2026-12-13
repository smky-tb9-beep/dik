<?php
class SettingsTest extends TestCase
{
    public function test_default_when_missing(): void
    {
        $this->assertSame('x', setting_get('nope', 'x'));
    }

    public function test_set_then_get_and_overwrite(): void
    {
        setting_set('a', '1');
        setting_set('a', '2');
        $this->assertSame('2', setting_get('a'));
    }

    public function test_set_many_is_atomic(): void
    {
        setting_set_many(['a' => '1', 'b' => '2']);
        $this->assertSame('1', setting_get('a'));
        $this->assertSame('2', setting_get('b'));
    }
}
