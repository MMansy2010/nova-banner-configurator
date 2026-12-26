<?php
/**
 * InfinityFree Local Database Override Template
 *
 * Copy this file to config.local.php on the live server (htdocs/config/config.local.php)
 * and fill in your actual InfinityFree MySQL credentials from the control panel.
 * Do NOT commit config.local.php to version control.
 */

declare(strict_types=1);

return [
    'db' => [
        'host'     => 'sqlXXX.infinityfree.com',
        'port'     => 3306,
        'dbname'   => 'if0_43615980_nova_banner',
        'username' => 'if0_43615980',
        'password' => 'YOUR_MYSQL_PASSWORD',
        'charset'  => 'utf8mb4',
    ],
];
