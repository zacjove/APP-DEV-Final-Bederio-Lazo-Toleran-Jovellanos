<?php
$stmt = db()->prepare('SELECT o.*, p.status AS payment_status, p.reference_number AS payment_reference, pm.method_name, pk.pickup_code FROM orders o LEFT JOIN payments p ON p.order_id = o.id LEFT JOIN payment_methods pm ON pm.id = p.payment_method_id LEFT JOIN pickups pk ON pk.order_id = o.id WHERE o.customer_id = ? ORDER BY o.created_at DESC');
$stmt->execute([$user['id']]);
$orders = $stmt->fetchAll();
$methods = db()->query('SELECT id, method_name, method_code FROM payment_methods WHERE is_active = 1 ORDER BY id')->fetchAll();
?>
<?php if (!$orders): ?>
    <section class="panel empty-state"><h2>No orders yet</h2><p>Your reservations and purchase history will appear here.</p><a class="btn btn-primary" href="<?= e(url('catalog')) ?>">Browse Catalog</a></section>
<?php else: ?>
    <?php foreach ($orders as $order): ?>
        <section class="panel">
            <div class="split-heading"><div><strong class="code"><?= e($order['reference_number']) ?></strong><div class="muted small">Placed <?= e(date('M d, Y h:i A', strtotime($order['created_at']))) ?></div></div><span class="badge badge-<?= e(status_class($order['status'])) ?>"><?= e(status_label($order['status'])) ?></span></div>
            <div class="grid-3">
                <div><span class="muted small">Order Total</span><div class="price"><?= money($order['total']) ?></div></div>
                <div><span class="muted small">Payment</span><div><strong><?= e($order['method_name'] ?: 'Not recorded') ?></strong><br><span class="badge badge-<?= e(status_class($order['payment_status'] ?: 'pending')) ?>"><?= e(status_label($order['payment_status'] ?: 'pending')) ?></span></div></div>
                <div><span class="muted small">Pickup Code</span><div class="code"><?= e($order['pickup_code'] ?: 'Not available') ?></div></div>
            </div>
            <?php if ($order['pickup_deadline']): ?><p class="muted small">Pickup deadline: <strong><?= e(date('M d, Y h:i A', strtotime($order['pickup_deadline']))) ?></strong></p><?php endif; ?>
            <div class="btn-row">
                <a class="btn btn-secondary btn-small" href="<?= e(url('order_detail', ['id' => $order['id']])) ?>">View Details / Receipt</a>
                <?php if ($order['status'] === 'reserved' && $order['payment_status'] === 'pending'): ?>
                    <form method="post" action="<?= e(url('orders')) ?>" data-confirm="Cancel this unpaid reservation?">
                        <?= csrf_field() ?><input type="hidden" name="action" value="cancel_order"><input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>"><button class="btn btn-danger btn-small">Cancel Reservation</button>
                    </form>
                <?php endif; ?>
                <?php if (in_array($order['status'], ['paid', 'ready_for_pickup'], true) && $order['payment_status'] === 'confirmed'): ?>
                    <form method="post" action="<?= e(url('orders')) ?>" class="inline-form">
                        <?= csrf_field() ?><input type="hidden" name="action" value="create_refund"><input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>"><input type="text" name="reason" required maxlength="255" placeholder="Reason for refund" style="max-width:190px;padding:7px;border:1px solid #d0d8e2;border-radius:7px"><button class="btn btn-warning btn-small">Request Refund</button>
                    </form>
                <?php endif; ?>
            </div>
            <?php if ($order['status'] === 'reserved' && $order['payment_status'] === 'pending'): ?>
                <details style="margin-top:14px"><summary class="small"><strong>Submit / Update Payment Details</strong></summary>
                    <form method="post" action="<?= e(url('orders')) ?>" class="form-grid" style="margin-top:12px">
                        <?= csrf_field() ?><input type="hidden" name="action" value="submit_payment"><input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                        <div class="field"><label>Payment Method</label><select name="payment_method_id" required><?php foreach ($methods as $method): ?><option data-code="<?= e($method['method_code']) ?>" value="<?= (int)$method['id'] ?>"<?= selected($method['method_name'], $order['method_name']) ?>><?= e($method['method_name']) ?></option><?php endforeach; ?></select></div>
                        <div class="field"><label>Transaction Reference</label><input name="payment_reference" maxlength="120" value="<?= e($order['payment_reference']) ?>" placeholder="Required for online payment"></div>
                        <div><button class="btn btn-primary btn-small" type="submit">Submit Payment Details</button></div>
                    </form>
                </details>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
<?php endif; ?>
