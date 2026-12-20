<?php
require_once __DIR__ . '/includes/auth.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

$user = current_user();
echo json_encode([
    'logged_in' => $user !== null,
    'name' => $user['name'] ?? '',
    'role' => $user['role'] ?? '',
    'dashboard_url' => $user
        ? BASE_URL . ($user['role'] === 'admin' ? '/admin/index.php' : '/customer/dashboard.php')
        : '',
]);
