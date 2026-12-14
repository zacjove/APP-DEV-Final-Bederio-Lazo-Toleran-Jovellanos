<?php
$flashMessage = pull_flash();
// Navigation is presentation only; public/index.php continues to enforce role permissions.
$groups = [];
if ($user) {
    $groups['Workspace'] = [['dashboard', 'Home']];
    if ($user['role'] === 'customer') {
        $groups['Bookstore'] = [['catalog', 'Catalog'], ['bundles', 'Booklists'], ['orders', 'My Orders']];
    } else {
        $groups['Bookstore'] = $user['role'] === 'admin' ? [['catalog', 'Catalog'], ['products', 'Products'], ['inventory', 'Inventory'], ['restocks', 'Restocks']] : [['inventory', 'Inventory'], ['restocks', 'Restocks']];
        $groups['Transactions'] = [['orders_admin', 'Orders'], ['pickup', 'Pickup'], ['walkin', 'Walk-in Sale'], ['requests', 'Requests'], ['refunds', 'Refunds']];
        if ($user['role'] === 'admin') {
            $groups['Administration'] = [['users', 'Users'], ['bundles', 'Booklists'], ['reports', 'Reports'], ['settings', 'Settings'], ['audit', 'Audit Logs']];
        }
    }
}
// Header shortcuts are derived from persisted data for the signed-in account.
$cartCount = $alertCount = 0;
if ($user) {
    if ($user['role'] === 'customer') {
        $count = db()->prepare("SELECT COALESCE(SUM(ci.quantity),0) FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.user_id = ? AND c.status = 'active'");
        $count->execute([$user['id']]);
        $cartCount = (int)$count->fetchColumn();
    }
    $count = db()->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND status = 'sent'");
    $count->execute([$user['id']]);
    $alertCount = (int)$count->fetchColumn();
}
$activeNav = $page === 'order_detail' ? ($user && $user['role'] === 'customer' ? 'orders' : 'orders_admin') : $page;
$roleLabel = $user ? ['customer'=>'Student', 'staff'=>'Staff', 'admin'=>'Administrator'][$user['role']] : '';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#961b32">
    <title><?= e($pageTitle) ?> | <?= e(app_name()) ?></title>
    <link rel="stylesheet" href="assets/style.css?v=3.1">
    <script defer src="assets/app.js?v=3.1"></script>
</head>
<body class="<?= $user ? 'app-layout' : 'guest-layout' ?>">
<?php if ($user): ?>
    <a class="skip-link" href="#main-content">Skip to content</a>
    <aside class="sidebar" id="sidebar" aria-label="Bookstore navigation">
        <a class="brand sidebar-brand" href="<?= e(url('dashboard')) ?>">
            <span class="brand-mark crest-mark"><img src="assets/eac-logo.png" alt="Emilio Aguinaldo College crest" width="48" height="51"></span><span><strong>EAC Bookstore</strong><small>Cavite Campus</small></span>
        </a>
        <button class="drawer-close icon-button" type="button" aria-label="Close navigation">×</button>
        <nav class="sidebar-nav" aria-label="Main navigation">
            <?php foreach ($groups as $group => $links): ?>
                <div class="nav-group"><p class="nav-caption"><?= e($group) ?></p>
                <?php foreach ($links as [$target, $label]): ?>
                    <a class="nav-link<?= $activeNav === $target ? ' active' : '' ?>" <?= $activeNav === $target ? 'aria-current="page"' : '' ?> href="<?= e(url($target)) ?>"><?= ui_icon($target) ?><span><?= e($label) ?></span></a>
                <?php endforeach; ?></div>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-bottom"><span class="campus-dot"></span><span><?= e($roleLabel) ?> workspace</span></div>
    </aside>
    <button class="sidebar-overlay" type="button" aria-label="Close navigation" hidden></button>
    <div class="app-main">
        <header class="topbar">
            <div class="topbar-start">
                <button class="icon-button sidebar-toggle" type="button" aria-label="Toggle navigation" aria-controls="sidebar" aria-expanded="true"><?= ui_icon('menu') ?></button>
                <div class="topbar-context"><strong>Bookstore</strong><small>Emilio Aguinaldo College – Cavite</small></div>
            </div>
            <div class="topbar-actions">
                <?php if ($user['role'] === 'customer'): ?>
                    <a class="icon-button header-shortcut<?= $page === 'cart' ? ' shortcut-active' : '' ?>" href="<?= e(url('cart')) ?>" aria-label="Cart, <?= $cartCount ?> items" title="Shopping cart"><?= ui_icon('cart') ?><?php if ($cartCount > 0): ?><span class="shortcut-count" aria-hidden="true"><?= $cartCount > 99 ? '99+' : $cartCount ?></span><?php endif; ?></a>
                <?php endif; ?>
                <a class="icon-button header-shortcut<?= $page === 'notifications' ? ' shortcut-active' : '' ?>" href="<?= e(url('notifications')) ?>" aria-label="Alerts, <?= $alertCount ?> unread" title="Alerts"><?= ui_icon('notifications') ?><?php if ($alertCount > 0): ?><span class="shortcut-count" aria-hidden="true"><?= $alertCount > 99 ? '99+' : $alertCount ?></span><?php endif; ?></a>
            <details class="profile-menu">
                <summary class="user-chip" aria-label="Account menu for <?= e($user['name']) ?>"><span class="user-avatar"><?= e(strtoupper(substr($user['name'], 0, 1))) ?></span><span class="user-info"><strong><?= e($user['name']) ?></strong><small><?= e($roleLabel) ?></small></span><?= ui_icon('chevron') ?></summary>
                <div class="profile-dropdown">
                    <a href="<?= e(url('profile')) ?>"><?= ui_icon('profile') ?> My Profile</a>
                    <form method="post" action="<?= e(url('dashboard')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button type="submit" class="signout"><?= ui_icon('logout') ?> Log out</button></form>
                </div>
            </details>
            </div>
        </header>
        <main class="page-wrap" id="main-content" tabindex="-1">
<?php else: ?>
    <main class="guest-main" id="main-content">
<?php endif; ?>
    <?php if ($flashMessage): ?>
        <div class="alert alert-<?= e($flashMessage['type']) ?>" role="status"><span><?= e($flashMessage['message']) ?></span><button type="button" class="alert-close" aria-label="Close">×</button></div>
    <?php endif; ?>
    <?php if ($user): ?>
        <div class="page-heading"><div><p class="eyebrow">EAC Bookstore <span aria-hidden="true">/</span> <?= e($roleLabel) ?></p><h1><?= e($pageTitle) ?></h1></div></div>
    <?php endif; ?>
