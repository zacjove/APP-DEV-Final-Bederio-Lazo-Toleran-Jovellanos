<?php if ($user['role'] === 'customer'): ?>
    <?php
    $activeStmt = db()->prepare("SELECT COUNT(*) FROM orders WHERE customer_id = ? AND status IN ('reserved','paid','ready_for_pickup')");
    $activeStmt->execute([$user['id']]);
    $activeOrders = (int)$activeStmt->fetchColumn();
    $historyStmt = db()->prepare('SELECT COUNT(*) FROM orders WHERE customer_id = ?');
    $historyStmt->execute([$user['id']]);
    $orderCount = (int)$historyStmt->fetchColumn();
    $noShowStmt = db()->prepare('SELECT no_show_count FROM users WHERE id = ?');
    $noShowStmt->execute([$user['id']]);
    $noShowCount = (int)$noShowStmt->fetchColumn();
    $unreadStmt = db()->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND status <> 'read'");
    $unreadStmt->execute([$user['id']]);
    $unread = (int)$unreadStmt->fetchColumn();
    $recentStmt = db()->prepare('SELECT id, reference_number, status, total, created_at FROM orders WHERE customer_id = ? ORDER BY created_at DESC LIMIT 5');
    $recentStmt->execute([$user['id']]);
    $recentOrders = $recentStmt->fetchAll();
    ?>
    <div class="stats-grid">
        <div class="stat-card"><span>Active Reservations</span><strong><?= $activeOrders ?></strong><small>Orders awaiting pickup or payment</small></div>
        <div class="stat-card"><span>Total Orders</span><strong><?= $orderCount ?></strong><small>Your order history</small></div>
        <div class="stat-card"><span>Unread Alerts</span><strong><?= $unread ?></strong><small>Order and stock updates</small></div>
        <div class="stat-card"><span>No-show Count</span><strong><?= $noShowCount ?></strong><small>Keep reservations within deadline</small></div>
    </div>
    <section class="panel">
        <div class="split-heading"><div><h2>Welcome, <?= e($user['name']) ?>!</h2><p class="muted small">Check stock before visiting the bookstore, then reserve available items online.</p></div><a class="btn btn-primary" href="<?= e(url('catalog')) ?>">Browse Catalog</a></div>
        <div class="grid-3">
            <a class="notice" href="<?= e(url('catalog')) ?>"><strong>01 · Browse products</strong><br>Search books, uniforms, and school supplies.</a>
            <a class="notice" href="<?= e(url('cart')) ?>"><strong>02 · Reserve items</strong><br>Review your cart and reserve available stock.</a>
            <a class="notice" href="<?= e(url('orders')) ?>"><strong>03 · Track your order</strong><br>View payment status, pickup deadline, and code.</a>
        </div>
    </section>
    <section class="panel">
        <div class="split-heading"><h2>Recent Orders</h2><a href="<?= e(url('orders')) ?>">View all</a></div>
        <?php if (!$recentOrders): ?><p class="muted">You have not placed an order yet.</p><?php else: ?>
            <div class="table-wrap"><table><thead><tr><th>Reference</th><th>Date</th><th>Total</th><th>Status</th><th></th></tr></thead><tbody>
            <?php foreach ($recentOrders as $order): ?><tr><td class="code"><?= e($order['reference_number']) ?></td><td><?= e(date('M d, Y h:i A', strtotime($order['created_at']))) ?></td><td><?= money($order['total']) ?></td><td><span class="badge badge-<?= e(status_class($order['status'])) ?>"><?= e(status_label($order['status'])) ?></span></td><td><a class="btn btn-small btn-secondary" href="<?= e(url('order_detail', ['id' => $order['id']])) ?>">Details</a></td></tr><?php endforeach; ?>
            </tbody></table></div>
        <?php endif; ?>
    </section>
<?php else: ?>
    <?php
    $productCount = (int)db()->query("SELECT COUNT(*) FROM products WHERE status = 'active'")->fetchColumn();
    $pendingOrders = (int)db()->query("SELECT COUNT(*) FROM orders WHERE status IN ('reserved','paid')")->fetchColumn();
    $lowStock = (int)db()->query("SELECT COUNT(*) FROM inventory WHERE (quantity_on_hand - quantity_reserved) <= reorder_level")->fetchColumn();
    $todaySales = (float)db()->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE status IN ('completed','ready_for_pickup') AND DATE(created_at) = CURDATE()")->fetchColumn();
    $recentOrders = db()->query("SELECT o.id, o.reference_number, o.status, o.total, o.created_at, u.name AS customer_name FROM orders o JOIN users u ON u.id = o.customer_id ORDER BY o.created_at DESC LIMIT 7")->fetchAll();
    $lowRows = db()->query("SELECT p.id, p.name, COALESCE(v.variant_name, '') AS variant_name, i.quantity_on_hand, i.quantity_reserved, i.reorder_level FROM inventory i LEFT JOIN products p ON p.id = i.product_id LEFT JOIN product_variants v ON v.id = i.variant_id LEFT JOIN products pv_product ON pv_product.id = v.product_id WHERE (i.quantity_on_hand - i.quantity_reserved) <= i.reorder_level ORDER BY (i.quantity_on_hand - i.quantity_reserved) ASC LIMIT 6")->fetchAll();
    ?>
    <div class="stats-grid">
        <div class="stat-card"><span>Active Products</span><strong><?= $productCount ?></strong><small>Catalog items</small></div>
        <div class="stat-card"><span>Orders to Process</span><strong><?= $pendingOrders ?></strong><small>Reserved or paid orders</small></div>
        <div class="stat-card"><span>Low-stock Items</span><strong><?= $lowStock ?></strong><small>At or below reorder level</small></div>
        <div class="stat-card"><span>Today's Sales</span><strong><?= money($todaySales) ?></strong><small>Completed and ready orders</small></div>
    </div>
    <section class="panel">
        <div class="split-heading"><div><h2><?= $user['role'] === 'admin' ? 'Administrator Overview' : 'Staff Operations' ?></h2><p class="muted small">Use the modules below to process orders and keep inventory accurate.</p></div></div>
        <div class="grid-3">
            <a class="notice" href="<?= e(url('orders_admin')) ?>"><strong>Order Management</strong><br>Verify payments and prepare reservations.</a>
            <a class="notice" href="<?= e(url('inventory')) ?>"><strong>Inventory</strong><br>Review available quantities and adjust stock.</a>
            <a class="notice" href="<?= e(url('restocks')) ?>"><strong>Restocking</strong><br>Record incoming stock and suppliers.</a>
        </div>
    </section>
    <div class="grid-2">
        <section class="panel"><h2>Recent Orders</h2>
            <?php if (!$recentOrders): ?><p class="muted">No orders recorded yet.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Reference</th><th>Customer</th><th>Status</th><th>Total</th></tr></thead><tbody><?php foreach ($recentOrders as $o): ?><tr><td><a class="code" href="<?= e(url('order_detail', ['id' => $o['id']])) ?>"><?= e($o['reference_number']) ?></a></td><td><?= e($o['customer_name']) ?></td><td><span class="badge badge-<?= e(status_class($o['status'])) ?>"><?= e(status_label($o['status'])) ?></span></td><td><?= money($o['total']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
        </section>
        <section class="panel"><h2>Low-stock Alerts</h2>
            <?php if (!$lowRows): ?><p class="muted">No low-stock items. Inventory is above reorder levels.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Item</th><th>Available</th><th>Reorder</th></tr></thead><tbody><?php foreach ($lowRows as $r): ?><tr><td><?= e($r['name'] ?: $r['variant_name']) ?> <?= $r['variant_name'] ? '<span class="muted">('.e($r['variant_name']).')</span>' : '' ?></td><td><span class="badge badge-warning"><?= (int)$r['quantity_on_hand'] - (int)$r['quantity_reserved'] ?></span></td><td><?= (int)$r['reorder_level'] ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
        </section>
    </div>
<?php endif; ?>
