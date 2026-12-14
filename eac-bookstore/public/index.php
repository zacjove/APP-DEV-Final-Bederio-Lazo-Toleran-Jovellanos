<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        handle_action();
    } catch (PDOException $e) {
        error_log('Database action error: ' . $e->getMessage());
        $message = str_contains($e->getMessage(), 'Duplicate entry')
            ? 'That email, student ID, category, or record already exists.'
            : 'The request could not be saved. Please check the information and try again.';
        flash('danger', $message);
        $back = preg_replace('/[^a-z_]/', '', (string)($_GET['page'] ?? 'dashboard')) ?: 'dashboard';
        redirect($back);
    } catch (Throwable $e) {
        error_log('Application action error: ' . $e->getMessage());
        flash('danger', $e instanceof RuntimeException ? $e->getMessage() : 'Something went wrong. Please try again or contact the administrator.');
        $back = preg_replace('/[^a-z_]/', '', (string)($_GET['page'] ?? 'dashboard')) ?: 'dashboard';
        redirect($back);
    }
}

$page = preg_replace('/[^a-z_]/', '', (string)($_GET['page'] ?? 'dashboard')) ?: 'dashboard';
$guestPages = ['login', 'register'];
$routes = [
    'dashboard' => ['customer', 'staff', 'admin'],
    'catalog' => ['customer', 'admin'],
    'cart' => ['customer'],
    'orders' => ['customer'],
    'orders_admin' => ['staff', 'admin'],
    'order_detail' => ['customer', 'staff', 'admin'],
    'inventory' => ['staff', 'admin'],
    'products' => ['admin'],
    'restocks' => ['staff', 'admin'],
    'pickup' => ['staff', 'admin'],
    'walkin' => ['staff', 'admin'],
    'users' => ['admin'],
    'reports' => ['admin'],
    'settings' => ['admin'],
    'audit' => ['admin'],
    'notifications' => ['customer', 'staff', 'admin'],
    'profile' => ['customer', 'staff', 'admin'],
    'bundles' => ['customer', 'staff', 'admin'],
    'requests' => ['staff', 'admin'],
    'refunds' => ['staff', 'admin'],
];

try {
    if (is_logged_in() && in_array($page, $guestPages, true)) {
        redirect('dashboard');
    }
    if (!is_logged_in() && !in_array($page, $guestPages, true)) {
        flash('warning', 'Please log in to access the bookstore system.');
        redirect('login');
    }
    $user = is_logged_in() ? require_login() : null;
    if ($user && isset($routes[$page]) && !in_array($user['role'], $routes[$page], true)) {
        http_response_code(403);
        $page = 'forbidden';
    }
    if (!in_array($page, array_merge($guestPages, array_keys($routes), ['forbidden']), true)) {
        http_response_code(404);
        $page = 'not_found';
    }
    $titles = [
        'dashboard' => 'Dashboard', 'catalog' => 'Product Catalog', 'cart' => 'Shopping Cart',
        'orders' => 'My Orders', 'orders_admin' => 'Order Management', 'order_detail' => 'Order Details',
        'inventory' => 'Inventory Management', 'products' => 'Product Management', 'restocks' => 'Restocking',
        'pickup' => 'Order Pickup', 'walkin' => 'Walk-in Sales', 'users' => 'User Management',
        'reports' => 'Reports', 'settings' => 'System Settings', 'audit' => 'Audit Logs',
        'notifications' => 'Notifications', 'profile' => 'My Profile', 'bundles' => 'Booklists & Bundles',
        'requests' => 'Out-of-stock Requests', 'refunds' => 'Refund Requests', 'login' => 'Sign In',
        'register' => 'Create Account', 'forbidden' => 'Access Denied', 'not_found' => 'Page Not Found',
    ];
    $pageTitle = $titles[$page] ?? app_name();
    require dirname(__DIR__) . '/app/views/header.php';
    $viewFile = dirname(__DIR__) . '/app/views/' . $page . '.php';
    if (is_file($viewFile)) {
        require $viewFile;
    } else {
        echo '<section class="panel"><h2>Page not found</h2><p>The requested page is not available.</p></section>';
    }
    require dirname(__DIR__) . '/app/views/footer.php';
} catch (PDOException $e) {
    error_log('Database connection/page error: ' . $e->getMessage());
    http_response_code(503);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Database setup required</title><link rel="stylesheet" href="assets/style.css"></head><body><main class="auth-shell"><section class="auth-card"><div class="brand-mark">EAC</div><h1>Database connection required</h1><p>The application could not connect to MySQL. Import <code>database/schema.sql</code>, configure <code>app/config.php</code>, and run <code>scripts/seed.php</code>.</p><p class="muted">Technical details have been written to the PHP error log.</p></section></main></body></html>';
}
