<?php
class DbTest extends TestCase
{
    public function test_tables_exist(): void
    {
        $tables = db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        foreach (['users', 'businesses', 'claims', 'notices'] as $t) $this->assertContains($t, $tables);
    }

    public function test_utf8mb4_roundtrip(): void
    {
        $name = 'ڈیرہ اسماعیل خان';
        db()->prepare('INSERT INTO users (name,email,password_hash,area) VALUES (?,?,?,?)')->execute([$name, 'a@b.c', 'x', 'y']);
        $this->assertSame($name, db()->query('SELECT name FROM users')->fetchColumn());
    }
}
