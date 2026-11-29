<?php
declare(strict_types=1);

// Copy outside httpdocs to private/probiyom-st/database.php and set the password there.
// Do not commit the resulting file or make it accessible to web clients.
return [
    'host' => 'localhost',
    'port' => 3306,
    'database' => 'probiyom_st',
    'username' => 'st_app',
    'password' => 'REPLACE_IN_PRIVATE_FILE',
];
