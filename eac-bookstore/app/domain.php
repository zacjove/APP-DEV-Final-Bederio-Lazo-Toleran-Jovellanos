<?php
declare(strict_types=1);

/** Release only the reserved quantity. Used when a reservation is cancelled or expires. */
function release_order_reservations(int $orderId, string $movementType, ?int $actorId): void
{
    $stmt = db()->prepare('SELECT product_id, variant_id, quantity FROM order_items WHERE order_id = ?');
    $stmt->execute([$orderId]);
    foreach ($stmt->fetchAll() as $item) {
        $productId = (int)$item['product_id'];
        $variantId = $item['variant_id'] !== null ? (int)$item['variant_id'] : null;
        $quantity = (int)$item['quantity'];
        $inventory = inventory_row($productId, $variantId, true);
        if (!$inventory || (int)$inventory['quantity_reserved'] < $quantity) {
            throw new RuntimeException('Inventory reservation data is inconsistent. Ask an administrator to review this order.');
        }
        $update = db()->prepare('UPDATE inventory SET quantity_reserved = quantity_reserved - ? WHERE id = ?');
        $update->execute([$quantity, $inventory['id']]);
        $movement = db()->prepare('INSERT INTO stock_movements (product_id, variant_id, movement_type, quantity, reference_type, reference_id, notes, performed_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $movement->execute([$productId, $variantId, $movementType, $quantity, 'order', $orderId, 'Reserved stock released', $actorId]);
    }
}

/** Finalize a pickup: reserved stock becomes sold stock and on-hand stock decreases. */
function complete_order_inventory(int $orderId, int $staffId): void
{
    $stmt = db()->prepare('SELECT product_id, variant_id, quantity FROM order_items WHERE order_id = ?');
    $stmt->execute([$orderId]);
    foreach ($stmt->fetchAll() as $item) {
        $productId = (int)$item['product_id'];
        $variantId = $item['variant_id'] !== null ? (int)$item['variant_id'] : null;
        $quantity = (int)$item['quantity'];
        $inventory = inventory_row($productId, $variantId, true);
        if (!$inventory || (int)$inventory['quantity_reserved'] < $quantity || (int)$inventory['quantity_on_hand'] < $quantity) {
            throw new RuntimeException('There is not enough reserved stock to complete this pickup.');
        }
        $update = db()->prepare('UPDATE inventory SET quantity_on_hand = quantity_on_hand - ?, quantity_reserved = quantity_reserved - ? WHERE id = ?');
        $update->execute([$quantity, $quantity, $inventory['id']]);
        $movement = db()->prepare('INSERT INTO stock_movements (product_id, variant_id, movement_type, quantity, reference_type, reference_id, notes, performed_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $movement->execute([$productId, $variantId, 'sold', $quantity, 'order', $orderId, 'Order released to customer', $staffId]);
    }
}

/**
 * Expire overdue reservations that are still unpaid. The operation is transactional
 * and safe to run repeatedly from web requests or the scheduled CLI script.
 */
function expire_reservations(): int
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT o.id, o.customer_id, o.reference_number
        FROM orders o
        JOIN payments p ON p.order_id = o.id
        WHERE o.status = 'reserved' AND p.status = 'pending'
          AND o.pickup_deadline IS NOT NULL AND o.pickup_deadline < NOW()");
    $stmt->execute();
    $expired = 0;
    foreach ($stmt->fetchAll() as $candidate) {
        try {
            $pdo->beginTransaction();
            $lock = $pdo->prepare("SELECT o.id, o.customer_id, o.status, p.status AS payment_status
                FROM orders o JOIN payments p ON p.order_id = o.id
                WHERE o.id = ? FOR UPDATE");
            $lock->execute([(int)$candidate['id']]);
            $order = $lock->fetch();
            if (!$order || $order['status'] !== 'reserved' || $order['payment_status'] !== 'pending') {
                $pdo->rollBack();
                continue;
            }
            release_order_reservations((int)$candidate['id'], 'expired', null);
            $pdo->prepare("UPDATE orders SET status = 'expired' WHERE id = ?")->execute([(int)$candidate['id']]);
            $pdo->prepare('UPDATE users SET no_show_count = no_show_count + 1 WHERE id = ?')->execute([(int)$candidate['customer_id']]);
            $pdo->prepare('INSERT INTO audit_logs (user_id, action, entity, entity_id, details) VALUES (NULL, ?, ?, ?, ?)')
                ->execute(['reservation_expired', 'order', (int)$candidate['id'], 'Expired unpaid reservation ' . $candidate['reference_number']]);
            notify_user((int)$candidate['customer_id'], 'Reservation expired', 'Your reservation ' . $candidate['reference_number'] . ' expired. The reserved stock is available again.');
            $pdo->commit();
            $expired++;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Could not expire order ' . $candidate['id'] . ': ' . $e->getMessage());
        }
    }
    return $expired;
}


/** Add one in-app reminder for each unpaid reservation approaching its deadline. */
function notify_expiring_reservations(): int
{
    $stmt = db()->query("SELECT o.id, o.customer_id, o.reference_number, o.pickup_deadline
        FROM orders o JOIN payments p ON p.order_id = o.id
        WHERE o.status = 'reserved' AND p.status = 'pending'
          AND o.pickup_deadline > NOW() AND o.pickup_deadline <= DATE_ADD(NOW(), INTERVAL 2 HOUR)");
    $count = 0;
    foreach ($stmt->fetchAll() as $order) {
        $check = db()->prepare("SELECT id FROM notifications WHERE user_id = ? AND title = 'Reservation expiring soon' AND message LIKE ? LIMIT 1");
        $check->execute([(int)$order['customer_id'], '%' . $order['reference_number'] . '%']);
        if (!$check->fetchColumn()) {
            notify_user((int)$order['customer_id'], 'Reservation expiring soon', 'Your reservation ' . $order['reference_number'] . ' expires at ' . $order['pickup_deadline'] . '. Please complete payment or contact the bookstore.');
            $count++;
        }
    }
    return $count;
}

function get_order_for_user(int $orderId, array $user): ?array
{
    $sql = 'SELECT o.*, u.name AS customer_name, u.email AS customer_email,
        p.status AS payment_status, p.reference_number AS payment_reference,
        pm.method_name, pk.pickup_code, pk.pickup_deadline AS pickup_record_deadline,
        pk.released_at, staff.name AS released_by_name
        FROM orders o
        JOIN users u ON u.id = o.customer_id
        LEFT JOIN payments p ON p.order_id = o.id
        LEFT JOIN payment_methods pm ON pm.id = p.payment_method_id
        LEFT JOIN pickups pk ON pk.order_id = o.id
        LEFT JOIN users staff ON staff.id = pk.released_by
        WHERE o.id = ?';
    $params = [$orderId];
    if (($user['role'] ?? '') === 'customer') {
        $sql .= ' AND o.customer_id = ?';
        $params[] = (int)$user['id'];
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_order_items(int $orderId): array
{
    $stmt = db()->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id');
    $stmt->execute([$orderId]);
    return $stmt->fetchAll();
}

function get_active_products(): array
{
    $stmt = db()->query("SELECT p.*, c.name AS category_name,
        COALESCE((SELECT SUM(i.quantity_on_hand - i.quantity_reserved)
            FROM inventory i LEFT JOIN product_variants v ON v.id = i.variant_id
            WHERE i.product_id = p.id OR v.product_id = p.id), 0) AS available_stock
        FROM products p JOIN categories c ON c.id = p.category_id
        WHERE p.status = 'active' ORDER BY p.name");
    return $stmt->fetchAll();
}

function get_product_variants(int $productId): array
{
    $stmt = db()->prepare("SELECT v.id, v.variant_name, v.size, v.color,
        COALESCE(i.quantity_on_hand - i.quantity_reserved, 0) AS available_stock
        FROM product_variants v LEFT JOIN inventory i ON i.variant_id = v.id
        WHERE v.product_id = ? AND v.status = 'active' ORDER BY CASE UPPER(TRIM(COALESCE(NULLIF(v.size, ''), v.variant_name)))
            WHEN 'XXXL' THEN 1 WHEN '3XL' THEN 1 WHEN 'XXL' THEN 2 WHEN '2XL' THEN 2
            WHEN 'XL' THEN 3 WHEN 'EXTRA LARGE' THEN 3 WHEN 'EXTRA-LARGE' THEN 3
            WHEN 'L' THEN 4 WHEN 'LARGE' THEN 4 WHEN 'M' THEN 5 WHEN 'MEDIUM' THEN 5
            WHEN 'S' THEN 6 WHEN 'SMALL' THEN 6 WHEN 'XS' THEN 7 WHEN 'EXTRA SMALL' THEN 7 ELSE 8 END,
            v.size, v.color, v.variant_name");
    $stmt->execute([$productId]);
    return $stmt->fetchAll();
}

function cart_contents(int $userId): array
{
    $cartId = get_or_create_cart($userId);
    $stmt = db()->prepare("SELECT ci.id AS cart_item_id, ci.product_id, ci.variant_id, ci.quantity,
        p.name, p.description, p.price, v.variant_name,
        COALESCE(i.quantity_on_hand - i.quantity_reserved, 0) AS available_stock
        FROM cart_items ci JOIN products p ON p.id = ci.product_id
        LEFT JOIN product_variants v ON v.id = ci.variant_id
        LEFT JOIN inventory i ON ((ci.variant_id IS NOT NULL AND i.variant_id = ci.variant_id)
            OR (ci.variant_id IS NULL AND i.product_id = ci.product_id AND i.variant_id IS NULL))
        WHERE ci.cart_id = ? ORDER BY ci.id DESC");
    $stmt->execute([$cartId]);
    return ['cart_id' => $cartId, 'items' => $stmt->fetchAll()];
}
