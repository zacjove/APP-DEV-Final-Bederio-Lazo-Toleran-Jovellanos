<?php
$products = db()->query("SELECT id, name, price FROM products WHERE status = 'active' ORDER BY name")->fetchAll();
$variants = db()->query("SELECT v.id, v.product_id, v.variant_name, p.name AS product_name FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.status = 'active' ORDER BY p.name, v.variant_name")->fetchAll();
$methods = db()->query('SELECT id, method_name FROM payment_methods WHERE is_active = 1 ORDER BY id')->fetchAll();
$recent = db()->query("SELECT o.id, o.reference_number, o.total, o.created_at, p.name AS product_name, oi.quantity, pm.method_name FROM orders o JOIN order_items oi ON oi.order_id = o.id JOIN products p ON p.id = oi.product_id LEFT JOIN payments pay ON pay.order_id = o.id LEFT JOIN payment_methods pm ON pm.id = pay.payment_method_id WHERE o.order_type = 'walk-in' ORDER BY o.created_at DESC LIMIT 20")->fetchAll();
?>
<div class="grid-2">
    <section class="panel"><h2>Record Walk-in Sale</h2><p class="muted small">Use this module for purchases made directly at the bookstore counter.</p>
        <form method="post" action="<?= e(url('walkin')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="walk_in_sale">
            <div class="field"><label>Product</label><select name="product_id" required><option value="">Select product</option><?php foreach ($products as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?> — <?= money($p['price']) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label>Variant / Size <span class="muted">(if applicable)</span></label><select name="variant_id"><option value="">Base product</option><?php foreach ($variants as $v): ?><option data-product-id="<?= (int)$v['product_id'] ?>" value="<?= (int)$v['id'] ?>"><?= e($v['product_name'] . ' — ' . $v['variant_name']) ?></option><?php endforeach; ?></select></div>
            <div class="form-grid"><div class="field"><label>Quantity</label><input type="number" name="quantity" min="1" value="1" required></div><div class="field"><label>Payment Method</label><select name="payment_method_id" required><?php foreach ($methods as $m): ?><option value="<?= (int)$m['id'] ?>"><?= e($m['method_name']) ?></option><?php endforeach; ?></select></div></div>
            <button class="btn btn-primary">Record Sale</button>
        </form>
    </section>
    <section class="panel"><h2>Important</h2><div class="notice">Walk-in sales are recorded as completed transactions. The system checks available stock, deducts sold quantities immediately, creates a payment record, and logs the inventory movement.</div><p class="muted small" style="margin-top:14px">For products with sizes or variants, select the matching variant. A walk-in sale cannot use stock already reserved for an online order.</p></section>
</div>
<section class="panel"><h2>Recent Walk-in Sales</h2><div class="table-wrap"><table><thead><tr><th>Reference</th><th>Date</th><th>Product</th><th>Quantity</th><th>Payment Method</th><th>Total</th></tr></thead><tbody><?php foreach ($recent as $r): ?><tr><td class="code"><?= e($r['reference_number']) ?></td><td><?= e(date('M d, Y h:i A', strtotime($r['created_at']))) ?></td><td><?= e($r['product_name']) ?></td><td><?= (int)$r['quantity'] ?></td><td><?= e($r['method_name']) ?></td><td><?= money($r['total']) ?></td></tr><?php endforeach; ?><?php if (!$recent): ?><tr><td colspan="6" class="muted">No walk-in sales recorded.</td></tr><?php endif; ?></tbody></table></div></section>
