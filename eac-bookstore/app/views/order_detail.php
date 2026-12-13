<?php
$orderId = get_int('id');
$order = $orderId > 0 ? get_order_for_user($orderId, $user) : null;
if (!$order): ?>
    <section class="panel empty-state"><h2>Order not found</h2><p>The order may not exist or you may not have permission to view it.</p><a class="btn btn-secondary" href="<?= e(url($user['role'] === 'customer' ? 'orders' : 'orders_admin')) ?>">Back to Orders</a></section>
<?php else: $items = get_order_items($orderId); ?>
    <section class="panel">
        <div class="split-heading"><div><span class="eyebrow">Digital Order Receipt</span><h2 class="code" style="font-size:18px"><?= e($order['reference_number']) ?></h2></div><span class="badge badge-<?= e(status_class($order['status'])) ?>"><?= e(status_label($order['status'])) ?></span></div>
        <div class="grid-2">
            <dl class="detail-list"><dt>Customer</dt><dd><?= e($order['customer_name']) ?></dd><dt>Email</dt><dd><?= e($order['customer_email']) ?></dd><dt>Order Date</dt><dd><?= e(date('M d, Y h:i A', strtotime($order['created_at']))) ?></dd><dt>Order Type</dt><dd><?= e(status_label($order['order_type'])) ?></dd></dl>
            <dl class="detail-list"><dt>Payment Method</dt><dd><?= e($order['method_name'] ?: 'Not recorded') ?></dd><dt>Payment Status</dt><dd><?= e(status_label($order['payment_status'] ?: 'pending')) ?></dd><dt>Pickup Deadline</dt><dd><?= e($order['pickup_deadline'] ? date('M d, Y h:i A', strtotime($order['pickup_deadline'])) : '—') ?></dd><dt>Pickup Code</dt><dd class="code"><?= e($order['pickup_code'] ?: '—') ?></dd></dl>
        </div>
    </section>
    <section class="panel"><h2>Items</h2><div class="table-wrap"><table><thead><tr><th>Product</th><th>Quantity</th><th>Unit Price</th><th>Line Total</th></tr></thead><tbody><?php foreach ($items as $item): ?><tr><td><?= e($item['product_name']) ?><?= $item['variant_label'] ? '<br><span class="muted small">'.e($item['variant_label']).'</span>' : '' ?></td><td><?= (int)$item['quantity'] ?></td><td><?= money($item['unit_price']) ?></td><td><?= money($item['line_total']) ?></td></tr><?php endforeach; ?></tbody><tfoot><tr><th colspan="3" style="text-align:right">Total</th><th><?= money($order['total']) ?></th></tr></tfoot></table></div></section>
    <?php if ($order['released_at']): ?><section class="panel"><h2>Pickup Confirmation</h2><p>Released by <strong><?= e($order['released_by_name'] ?: 'Staff') ?></strong> on <?= e(date('M d, Y h:i A', strtotime($order['released_at']))) ?>.</p></section><?php endif; ?>
    <div class="btn-row"><a class="btn btn-secondary" href="<?= e(url($user['role'] === 'customer' ? 'orders' : 'orders_admin')) ?>">Back to Orders</a><button class="btn btn-primary" type="button" onclick="window.print()">Print Receipt</button></div>
<?php endif; ?>
