<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../app/bootstrap.php';
$id = create_user(readline('Name: '), readline('Email: '), readline('Password (visible as you type): '));
q('DELETE FROM client_profiles WHERE user_id=?', [$id]);
q("UPDATE users SET role='trainer' WHERE id=?", [$id]);
echo "Trainer created.\n";
