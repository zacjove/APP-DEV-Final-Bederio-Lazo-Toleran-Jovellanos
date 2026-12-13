<?php
$sql = "SELECT i.id, COALESCE(p.id, vp.id) AS product_id, COALESCE(p.name, vp.name) AS product_name,
    i.variant_id, v.variant_name, i.quantity_on_hand, i.quantity_reserved,
    (i.quantity_on_hand - i.quantity_reserved) AS available_stock, i.reorder_level
    FROM inventory i LEFT JOIN products p ON p.id = i.product_id
    LEFT JOIN product_variants v ON v.id = i.variant_id LEFT JOIN products vp ON vp.id = v.product_id
    ORDER BY product_name, v.variant_name";
$rows = db()->query($sql)->fetchAll();
?>
<section class="panel">
    <div class="split-heading"><div><h2>Current Inventory</h2><p class="muted small">Available stock = quantity on hand − quantity reserved.</p></div><a class="btn btn-primary" href="<?= e(url('restocks')) ?>">Record Restock</a></div>
    <div class="table-wrap"><table><thead><tr><th>Item</th><th>On Hand</th><th>Reserved</th><th>Available</th><th>Reorder Level</th><th>Stock Status</th><th>Adjust Stock / Reorder</th></tr></thead><tbody>
    <?php foreach ($rows as $row): $low = (int)$row['available_stock'] <= (int)$row['reorder_level']; ?>
        <tr><td><strong><?= e($row['product_name']) ?></strong><?php if ($row['variant_name']): ?><br><span class="muted small"><?= e($row['variant_name']) ?></span><?php endif; ?></td><td><?= (int)$row['quantity_on_hand'] ?></td><td><?= (int)$row['quantity_reserved'] ?></td><td><strong><?= (int)$row['available_stock'] ?></strong></td><td><?= (int)$row['reorder_level'] ?></td><td><span class="badge badge-<?= $low ? 'warning' : 'success' ?>"><?= $low ? 'Low Stock' : 'In Stock' ?></span></td>
        <td><form method="post" action="<?= e(url('inventory')) ?>" class="inline-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="adjust_stock"><input type="hidden" name="product_id" value="<?= (int)$row['product_id'] ?>"><input type="hidden" name="variant_id" value="<?= (int)$row['variant_id'] ?>"><input aria-label="New on-hand quantity" type="number" name="new_quantity" min="<?= (int)$row['quantity_reserved'] ?>" value="<?= (int)$row['quantity_on_hand'] ?>" style="width:68px;padding:6px;border:1px solid #d0d8e2;border-radius:7px" required><input aria-label="Reorder level" type="number" name="reorder_level" min="0" value="<?= (int)$row['reorder_level'] ?>" style="width:58px;padding:6px;border:1px solid #d0d8e2;border-radius:7px" required><button class="btn btn-small btn-secondary">Save</button></form></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="muted">No inventory records found.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>

<?php
$movements = db()->query("SELECT sm.*, COALESCE(p.name, vp.name) AS product_name, v.variant_name, u.name AS staff_name FROM stock_movements sm LEFT JOIN products p ON p.id = sm.product_id LEFT JOIN product_variants v ON v.id = sm.variant_id LEFT JOIN products vp ON vp.id = v.product_id LEFT JOIN users u ON u.id = sm.performed_by ORDER BY sm.created_at DESC LIMIT 60")->fetchAll();
?>
<section class="panel"><h2>Recent Stock Movements</h2><div class="table-wrap"><table><thead><tr><th>Date</th><th>Item</th><th>Movement</th><th>Quantity</th><th>Reference</th><th>Performed By</th></tr></thead><tbody><?php foreach ($movements as $m): ?><tr><td><?= e(date('M d, Y h:i A', strtotime($m['created_at']))) ?></td><td><?= e($m['product_name'] ?: 'Deleted product') ?> <?= $m['variant_name'] ? '<span class="muted small">('.e($m['variant_name']).')</span>' : '' ?></td><td><?= e(status_label($m['movement_type'])) ?></td><td><?= (int)$m['quantity'] ?></td><td><?= e(($m['reference_type'] ?: '—') . ($m['reference_id'] ? ' #' . $m['reference_id'] : '')) ?></td><td><?= e($m['staff_name'] ?: 'System') ?></td></tr><?php endforeach; ?><?php if (!$movements): ?><tr><td colspan="6" class="muted">No stock movements recorded.</td></tr><?php endif; ?></tbody></table></div></section>
