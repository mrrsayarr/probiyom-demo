<?php
declare(strict_types=1);

/** Resolve a web-server-authenticated directory user through the private role map. */
function stStaffIdentity(array $server, array $staff): ?array
{
    $user = $server['REMOTE_USER'] ?? null;
    $authType = $server['AUTH_TYPE'] ?? null;
    if (!is_string($user) || !preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $user)
        || !is_string($authType) || strcasecmp($authType, 'Basic') !== 0) {
        return null;
    }
    $record = $staff[$user] ?? null;
    if (!is_array($record) || !in_array($record['role'] ?? null, ['employee', 'admin'], true)
        || !is_string($record['workspace'] ?? null)
        || !preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D', $record['workspace'])) {
        return null;
    }
    return ['user' => $user, 'role' => $record['role'], 'workspace' => $record['workspace']];
}
