<?php
$statusFilter = trim((string)($_GET['status'] ?? ''));
$search = trim((string)($_GET['q'] ?? ''));
$sql = "SELECT o.*, u.name AS customer_name, u.student_id, p.status AS payment_status, p.reference_number AS payment_reference, pm.method_name, pm.method_code, pk.pickup_code
    FROM orders o JOIN users u ON u.id = o.customer_id LEFT JOIN payments p ON p.order_id = o.id
    LEFT JOIN payment_methods pm ON pm.id = p.payment_method_id LEFT JOIN pickups pk ON pk.order_id = o.id WHERE 1=1";
$params = [];
if ($statusFilter !== '' && in_array($statusFilter, ['reserved','paid','ready_for_pickup','completed','cancelled','expired'], true)) { $sql .= ' AND o.status = ?'; $params[] = $statusFilter; }
if ($search !== '') { $sql .= ' AND (o.reference_number LIKE ? OR u.name LIKE ? OR u.student_id LIKE ?)'; $like = '%' . $search . '%'; array_push($params, $like, $like, $like); }
$sql .= ' ORDER BY o.created_at DESC LIMIT 150';
$stmt = db()->prepare($sql); $stmt->execute($params); $orders = $stmt->fetchAll();
?>
<section class="panel">
    <form method="get" action="<?= e($_SERVER['SCRIPT_NAME'] ?? 'index.php') ?>" class="toolbar"><input type="hidden" name="page" value="orders_admin"><input type="search" name="q" value="<?= e($search) ?>" placeholder="Search reference, student, name"><select name="status"><option value="">All statuses</option><?php foreach (['reserved','paid','ready_for_pickup','completed','cancelled','expired'] as $s): ?><option value="<?= e($s) ?>"<?= selected($statusFilter, $s) ?>><?= e(status_label($s)) ?></option><?php endforeach; ?></select><button class="btn btn-primary">Filter</button><a class="btn btn-secondary" href="<?= e(url('orders_admin')) ?>">Clear</a></form>
    <div class="table-wrap"><table><thead><tr><th>Reference</th><th>Customer</th><th>Date</th><th>Total</th><th>Payment</th><th>Order Status</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($orders as $order): ?><tr>
        <td><a class="code" href="<?= e(url('order_detail', ['id' => $order['id']])) ?>"><?= e($order['reference_number']) ?></a><br><span class="muted small">Pickup: <?= e($order['pickup_code'] ?: '—') ?></span></td>
        <td><?= e($order['customer_name']) ?><br><span class="muted small"><?= e($order['student_id'] ?: 'Walk-in') ?></span></td><td><?= e(date('M d, Y', strtotime($order['created_at']))) ?></td><td><?= money($order['total']) ?></td>
        <td><span class="badge badge-<?= e(status_class($order['payment_status'] ?: 'pending')) ?>"><?= e(status_label($order['payment_status'] ?: 'pending')) ?></span><br><span class="muted small"><?= e($order['method_name'] ?: '—') ?></span></td>
        <td><span class="badge badge-<?= e(status_class($order['status'])) ?>"><?= e(status_label($order['status'])) ?></span></td>
        <td class="action-cell"><div class="btn-row">
            <?php if ($order['status'] === 'reserved' && $order['payment_status'] === 'pending' && ($order['method_code'] === 'cash' || !empty($order['payment_reference']))): ?><form method="post" action="<?= e(url('orders_admin')) ?>" data-confirm="Confirm that payment has been received and verified?"><?= csrf_field() ?><input type="hidden" name="action" value="confirm_payment"><input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>"><button class="btn btn-small btn-success">Confirm Payment</button></form><?php endif; ?>
            <?php if ($order['status'] === 'reserved' && $order['payment_status'] === 'pending' && $order['method_code'] !== 'cash' && empty($order['payment_reference'])): ?><span class="muted small">Awaiting payment reference</span><?php endif; ?>
            <?php if ($order['status'] === 'paid'): ?><form method="post" action="<?= e(url('orders_admin')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="mark_ready"><input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>"><button class="btn btn-small btn-primary">Mark Ready</button></form><?php endif; ?>
            <?php if ($order['status'] === 'reserved' && $order['payment_status'] === 'pending'): ?><form method="post" action="<?= e(url('orders_admin')) ?>" data-confirm="Cancel this unpaid reservation?"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_order"><input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>"><button class="btn btn-small btn-danger">Cancel</button></form><?php endif; ?>
        </div></td>
    </tr><?php endforeach; ?>
    <?php if (!$orders): ?><tr><td colspan="7" class="muted">No orders match your search.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
