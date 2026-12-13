<?php
$suppliers = db()->query("SELECT id, name FROM suppliers WHERE status = 'active' ORDER BY name")->fetchAll();
$products = db()->query("SELECT id, name FROM products WHERE status = 'active' ORDER BY name")->fetchAll();
$variants = db()->query("SELECT v.id, v.product_id, v.variant_name, p.name AS product_name FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.status = 'active' ORDER BY p.name, v.variant_name")->fetchAll();
$history = db()->query('SELECT r.id, r.restock_date, r.notes, s.name AS supplier_name, u.name AS received_by, SUM(ri.quantity) AS total_quantity FROM restocks r JOIN suppliers s ON s.id = r.supplier_id LEFT JOIN users u ON u.id = r.received_by JOIN restock_items ri ON ri.restock_id = r.id GROUP BY r.id ORDER BY r.restock_date DESC LIMIT 50')->fetchAll();
?>
<div class="grid-2">
    <section class="panel"><h2>Record Incoming Stock</h2>
        <?php if (!$suppliers): ?><p class="notice">Add a supplier first before recording a restock.</p><?php endif; ?>
        <form method="post" action="<?= e(url('restocks')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="create_restock">
            <div class="field"><label>Supplier</label><select name="supplier_id" required><option value="">Select supplier</option><?php foreach ($suppliers as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label>Product</label><select name="product_id" required><option value="">Select product</option><?php foreach ($products as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label>Variant / Size <span class="muted">(choose for products with variants)</span></label><select name="variant_id"><option value="">Base product (no variant)</option><?php foreach ($variants as $v): ?><option data-product-id="<?= (int)$v['product_id'] ?>" value="<?= (int)$v['id'] ?>"><?= e($v['product_name'] . ' — ' . $v['variant_name']) ?></option><?php endforeach; ?></select></div>
            <div class="form-grid"><div class="field"><label>Quantity Received</label><input type="number" name="quantity" min="1" required></div><div class="field"><label>Unit Cost (₱) <span class="muted">(optional)</span></label><input type="number" name="unit_cost" min="0" step="0.01"></div></div>
            <div class="field"><label>Notes</label><input name="notes" maxlength="255" placeholder="Delivery reference or remarks"></div><button class="btn btn-primary" type="submit"<?= !$suppliers ? ' disabled' : '' ?>>Save Restock</button>
        </form>
    </section>
    <section class="panel"><h2>Add Supplier</h2><form method="post" action="<?= e(url('restocks')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="create_supplier"><div class="field"><label>Supplier Name</label><input name="name" required maxlength="150"></div><div class="field"><label>Contact Person</label><input name="contact_person" maxlength="120"></div><div class="form-grid"><div class="field"><label>Email</label><input type="email" name="email"></div><div class="field"><label>Phone</label><input name="phone" maxlength="40"></div></div><button class="btn btn-secondary">Add Supplier</button></form>
        <h3 style="margin-top:20px">Suppliers</h3><?php if (!$suppliers): ?><p class="muted small">No suppliers registered.</p><?php else: ?><ul><?php foreach ($suppliers as $s): ?><li><?= e($s['name']) ?></li><?php endforeach; ?></ul><?php endif; ?>
    </section>
</div>
<section class="panel"><h2>Restocking History</h2><div class="table-wrap"><table><thead><tr><th>Restock #</th><th>Date Received</th><th>Supplier</th><th>Total Units</th><th>Received By</th><th>Notes</th></tr></thead><tbody><?php foreach ($history as $r): ?><tr><td>#<?= (int)$r['id'] ?></td><td><?= e(date('M d, Y h:i A', strtotime($r['restock_date']))) ?></td><td><?= e($r['supplier_name']) ?></td><td><?= (int)$r['total_quantity'] ?></td><td><?= e($r['received_by'] ?: '—') ?></td><td><?= e($r['notes'] ?: '—') ?></td></tr><?php endforeach; ?><?php if (!$history): ?><tr><td colspan="6" class="muted">No restocks recorded.</td></tr><?php endif; ?></tbody></table></div></section>
