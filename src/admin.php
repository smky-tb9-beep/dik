<?php
function admin_queue(): array
{
    return [
        'businesses' => db()->query("SELECT b.*, u.name AS user_name, u.email AS user_email FROM businesses b
            LEFT JOIN users u ON u.id = b.owner_id WHERE b.status = 'pending' ORDER BY b.created_at")->fetchAll(),
        'claims' => db()->query("SELECT c.*, b.name AS business_name, u.name AS user_name, u.email AS user_email
            FROM claims c JOIN businesses b ON b.id = c.business_id JOIN users u ON u.id = c.user_id
            WHERE c.status = 'pending' ORDER BY c.created_at")->fetchAll(),
        'notices' => db()->query("SELECT n.*, u.name AS user_name, u.email AS user_email FROM notices n
            JOIN users u ON u.id = n.user_id WHERE n.status = 'pending' ORDER BY n.created_at")->fetchAll(),
    ];
}
