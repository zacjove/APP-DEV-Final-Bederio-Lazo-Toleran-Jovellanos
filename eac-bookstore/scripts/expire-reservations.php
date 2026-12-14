<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this script from the command line only.\n");
}
require dirname(__DIR__) . '/app/bootstrap.php';
$count = expire_reservations();
$reminders = notify_expiring_reservations();
echo "Expired reservations processed: {$count}\n";
echo "Expiring-soon reminders created: {$reminders}\n";
