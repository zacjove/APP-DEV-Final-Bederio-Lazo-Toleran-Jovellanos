<?php
declare(strict_types=1);

$config = require __DIR__ . '/config.php';
date_default_timezone_set($config['timezone']);

if (session_status() !== PHP_SESSION_ACTIVE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/domain.php';
require_once __DIR__ . '/actions.php';

// Expire overdue unpaid reservations during normal use. A CLI cron job is also
// provided for installations that need expiration to run even when nobody visits.
if (PHP_SAPI !== 'cli') {
    try {
        expire_reservations();
        notify_expiring_reservations();
    } catch (Throwable $e) {
        error_log('Reservation expiry check failed: ' . $e->getMessage());
    }
}
