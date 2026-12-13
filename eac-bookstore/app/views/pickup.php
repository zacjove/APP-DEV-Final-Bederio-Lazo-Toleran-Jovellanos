<?php
$lookup = trim((string)($_GET['q'] ?? ''));
$order = null;
if ($lookup !== '') {
    $stmt = db()->prepare("SELECT o.*, u.name AS customer_name, p.status AS payment_status, pm.method_name, pk.pickup_code, pk.pickup_deadline
        FROM orders o JOIN users u ON u.id = o.customer_id LEFT JOIN payments p ON p.order_id = o.id
        LEFT JOIN payment_methods pm ON pm.id = p.payment_method_id LEFT JOIN pickups pk ON pk.order_id = o.id
        WHERE o.reference_number = ? OR pk.pickup_code = ? LIMIT 1");
    $stmt->execute([$lookup, strtoupper($lookup)]); $order = $stmt->fetch();
}
?>
<section class="panel"><h2>Verify Order for Pickup</h2><p class="muted small">Enter the customer's order reference number or pickup code.</p><form method="get" action="<?= e($_SERVER['SCRIPT_NAME'] ?? 'index.php') ?>" class="toolbar"><input type="hidden" name="page" value="pickup"><input name="q" value="<?= e($lookup) ?>" placeholder="EAC-... or pickup code" required><button class="btn btn-primary">Find Order</button></form></section>
<?php if ($lookup !== ''): ?>
    <?php if (!$order): ?><section class="panel"><p class="muted">No order matched that reference number or pickup code.</p></section>
    <?php else: ?><section class="panel"><div class="split-heading"><div><h2><?= e($order['reference_number']) ?></h2><p class="muted small">Customer: <?= e($order['customer_name']) ?></p></div><span class="badge badge-<?= e(status_class($order['status'])) ?>"><?= e(status_label($order['status'])) ?></span></div>
        <div class="grid-3"><div><span class="muted small">Total</span><div class="price"><?= money($order['total']) ?></div></div><div><span class="muted small">Payment</span><strong><?= e($order['method_name'] ?: '—') ?></strong><br><span class="badge badge-<?= e(status_class($order['payment_status'] ?: 'pending')) ?>"><?= e(status_label($order['payment_status'] ?: 'pending')) ?></span></div><div><span class="muted small">Pickup Code</span><div class="code"><?= e($order['pickup_code'] ?: '—') ?></div></div></div>
        <?php if ($order['status'] === 'ready_for_pickup'): ?><div class="notice" style="margin:15px 0">Payment is confirmed and this order is ready to be released.</div><form method="post" action="<?= e(url('pickup')) ?>" data-confirm="Confirm that the items have been handed to the customer?"><?= csrf_field() ?><input type="hidden" name="action" value="release_order"><input type="hidden" name="lookup" value="<?= e($order['reference_number']) ?>"><button class="btn btn-success">Verify & Release Order</button></form>
        <?php elseif ($order['status'] === 'paid'): ?><p class="notice">Payment has been confirmed. Mark the order as ready from Order Management before releasing it.</p>
        <?php elseif ($order['status'] === 'completed'): ?><p class="notice">This order has already been released on <?= e($order['released_at'] ? date('M d, Y h:i A', strtotime($order['released_at'])) : 'an earlier date') ?>.</p>
        <?php else: ?><p class="notice">This order cannot be released yet. Current status: <?= e(status_label($order['status'])) ?>.</p><?php endif; ?>
    </section><?php endif; ?>
<?php endif; ?>
<section class="panel"><h2>Pickup Process</h2><ol class="muted"><li>Search the order using its reference number or pickup code.</li><li>Check the payment status and order status.</li><li>Only release orders marked <strong>Ready for Pickup</strong>.</li><li>Confirm the handover. The system will deduct the sold quantity from on-hand and reserved inventory.</li></ol></section>
