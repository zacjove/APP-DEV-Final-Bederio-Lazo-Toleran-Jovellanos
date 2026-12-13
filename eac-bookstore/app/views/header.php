<?php
$flashMessage = pull_flash();
$nav = [];
if (!$user) {
    $nav = [['login', 'Sign In'], ['register', 'Create Account']];
} elseif ($user['role'] === 'customer') {
    $nav = [['dashboard', 'Home'], ['catalog', 'Catalog'], ['bundles', 'Booklists'], ['cart', 'Cart'], ['orders', 'My Orders'], ['notifications', 'Alerts'], ['profile', 'Profile']];
} elseif ($user['role'] === 'staff') {
    $nav = [['dashboard', 'Home'], ['orders_admin', 'Orders'], ['inventory', 'Inventory'], ['restocks', 'Restocks'], ['pickup', 'Pickup'], ['walkin', 'Walk-in Sale'], ['requests', 'Requests'], ['refunds', 'Refunds'], ['notifications', 'Alerts']];
} else {
    $nav = [['dashboard', 'Home'], ['catalog', 'Catalog'], ['products', 'Products'], ['inventory', 'Inventory'], ['orders_admin', 'Orders'], ['restocks', 'Restocks'], ['pickup', 'Pickup'], ['walkin', 'Walk-in Sale'], ['users', 'Users'], ['bundles', 'Booklists'], ['requests', 'Requests'], ['refunds', 'Refunds'], ['reports', 'Reports'], ['settings', 'Settings'], ['audit', 'Audit Logs']];
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#173b63">
    <title><?= e($pageTitle) ?> | <?= e(app_name()) ?></title>
    <link rel="stylesheet" href="assets/style.css">
    <script defer src="assets/app.js"></script>
</head>
<body>
<header class="topbar">
    <a class="brand" href="<?= e(url($user ? 'dashboard' : 'login')) ?>">
        <span class="brand-mark">EAC</span>
        <span><strong>EAC Bookstore</strong><small>Inventory & Ordering System</small></span>
    </a>
    <?php if ($user): ?>
        <div class="user-chip"><span class="user-avatar"><?= e(strtoupper(substr($user['name'], 0, 1))) ?></span><span><?= e($user['name']) ?><small><?= e(ucfirst($user['role'])) ?></small></span></div>
    <?php endif; ?>
</header>
<?php if ($nav): ?>
<nav class="main-nav" aria-label="Main navigation">
    <div class="nav-inner">
        <?php foreach ($nav as [$target, $label]): ?>
            <a class="nav-link<?= $page === $target ? ' active' : '' ?>" href="<?= e(url($target)) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
        <?php if ($user): ?>
            <form method="post" class="nav-logout">
                <?= csrf_field() ?><input type="hidden" name="action" value="logout">
                <button type="submit" class="nav-link logout-link">Log out</button>
            </form>
        <?php endif; ?>
    </div>
</nav>
<?php endif; ?>
<main class="page-wrap">
    <?php if ($flashMessage): ?>
        <div class="alert alert-<?= e($flashMessage['type']) ?>" role="status">
            <span><?= e($flashMessage['message']) ?></span><button type="button" class="alert-close" aria-label="Close">×</button>
        </div>
    <?php endif; ?>
    <div class="page-heading"><div><p class="eyebrow"><?= e(app_name()) ?></p><h1><?= e($pageTitle) ?></h1></div></div>
