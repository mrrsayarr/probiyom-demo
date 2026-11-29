<?php
declare(strict_types=1);

require __DIR__ . '/st-staff-auth.php';
$roles = [
    'ali' => ['role' => 'employee', 'workspace' => 'ali'],
    'latif' => ['role' => 'admin', 'workspace' => 'yonetim'],
];
$tests = [
    [['REMOTE_USER' => 'ali', 'AUTH_TYPE' => 'Basic'], 'employee'],
    [['REMOTE_USER' => 'latif', 'AUTH_TYPE' => 'basic'], 'admin'],
    [['HTTP_REMOTE_USER' => 'latif', 'AUTH_TYPE' => 'Basic'], null],
    [['PHP_AUTH_USER' => 'latif', 'AUTH_TYPE' => 'Basic'], null],
    [['REMOTE_USER' => 'latif'], null],
    [['REMOTE_USER' => 'nobody', 'AUTH_TYPE' => 'Basic'], null],
    [['REMOTE_USER' => 'ali', 'AUTH_TYPE' => 'Digest'], null],
];
foreach ($tests as [$server, $expected]) {
    $identity = stStaffIdentity($server, $roles);
    if (($identity['role'] ?? null) !== $expected) {
        throw new RuntimeException('Staff identity test failed.');
    }
}
echo "PASS: only configured web-server-authenticated users are resolved.\n";
