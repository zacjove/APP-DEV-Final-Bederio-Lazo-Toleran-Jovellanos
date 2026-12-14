<?php
declare(strict_types=1);

/**
 * Local configuration. Prefer environment variables for deployed installations.
 * For XAMPP defaults, create a database named eac_bookstore and use root with
 * an empty password unless your MySQL installation is configured differently.
 */
return [
    'app_name' => getenv('APP_NAME') ?: 'EAC Bookstore',
    'timezone' => getenv('APP_TIMEZONE') ?: 'Asia/Manila',
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: '3306',
        'name' => getenv('DB_NAME') ?: 'eac_bookstore',
        'user' => getenv('DB_USER') ?: 'root',
        'pass' => getenv('DB_PASS') ?: '',
        'charset' => 'utf8mb4',
    ],
];
