<?php
declare(strict_types=1);

// Map Plesk protected-directory usernames, not Plesk panel accounts.
// Copy outside httpdocs to private/probiyom-st/staff.php and edit locally on Plesk.
return [
    'latif' => ['role' => 'admin', 'workspace' => 'yonetim'],
    'calisan1' => ['role' => 'employee', 'workspace' => 'calisan1'],
];
