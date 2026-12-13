<?php
$cart = cart_contents((int)$user['id']);
$items = $cart['items'];
$total = 0.0;
foreach ($items as $item) $total += (float)$item['price'] * (int)$item['quantity'];
$methods = db()->query('SELECT id, method_code, method_name FROM payment_methods WHERE is_active = 1 ORDER BY id')->fetchAll();
?>
<?php if (!$items): ?>
    <section class="panel empty-state"><div class="product-icon" style="margin:0 auto 12px">C</div><h2>Your cart is empty</h2><p>Browse the catalog and add items before placing a reservation.</p><a class="btn btn-primary" href="<?= e(url('catalog')) ?>">Browse Catalog</a></section>
<?php else: ?>
    <section class="panel">
        <h2>Cart Items</h2>
        <div class="table-wrap"><table><thead><tr><th>Product</th><th>Unit Price</th><th>Available</th><th>Quantity</th><th>Subtotal</th><th></th></tr></thead><tbody>
        <?php foreach ($items as $item): ?><tr>
            <td><strong><?= e($item['name']) ?></strong><?php if ($item['variant_name']): ?><br><span class="muted small"><?= e($item['variant_name']) ?></span><?php endif; ?></td>
            <td><?= money($item['price']) ?></td><td><?= (int)$item['available_stock'] ?></td>
            <td><form method="post" class="inline-form" action="<?= e(url('cart')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="update_cart"><input type="hidden" name="cart_item_id" value="<?= (int)$item['cart_item_id'] ?>"><input style="width:70px;padding:6px;border:1px solid #d0d8e2;border-radius:7px" type="number" min="0" max="99" name="quantity" value="<?= (int)$item['quantity'] ?>"><button class="btn btn-small btn-secondary">Update</button></form></td>
            <td><strong><?= money((float)$item['price'] * (int)$item['quantity']) ?></strong></td>
            <td><form method="post" action="<?= e(url('cart')) ?>" data-confirm="Remove this item from your cart?"><?= csrf_field() ?><input type="hidden" name="action" value="remove_cart_item"><input type="hidden" name="cart_item_id" value="<?= (int)$item['cart_item_id'] ?>"><button class="btn btn-small btn-danger">Remove</button></form></td>
        </tr><?php endforeach; ?>
        </tbody></table></div>
    </section>
    <div class="grid-2">
        <section class="panel"><h2>Reservation Details</h2>
            <div class="notice">Your items are not reserved until you confirm checkout. After checkout, available stock is reduced immediately and an expiration deadline is assigned.</div>
            <p class="muted small">Unpaid reservations expire automatically after <?= (int)setting('reservation_hours', '24') ?> hours. The stock will then return to available inventory.</p>
            <a href="<?= e(url('catalog')) ?>">Continue shopping</a>
        </section>
        <section class="panel"><h2>Order Summary</h2>
            <div class="product-meta"><span class="muted">Items subtotal</span><strong><?= money($total) ?></strong></div>
            <div class="product-meta" style="margin:12px 0 18px"><strong>Total</strong><strong class="price"><?= money($total) ?></strong></div>
            <form method="post" action="<?= e(url('cart')) ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="checkout">
                <div class="field"><label for="payment_method_id">Payment Method</label><select id="payment_method_id" name="payment_method_id" required><?php foreach ($methods as $method): ?><option data-code="<?= e($method['method_code']) ?>" value="<?= (int)$method['id'] ?>"<?= $method['method_code'] === 'cash' ? ' selected' : '' ?>><?= e($method['method_name']) ?></option><?php endforeach; ?></select></div>
                <div class="field"><label for="payment_reference">Payment Reference <span class="muted">(if already paid online)</span></label><input id="payment_reference" name="payment_reference" maxlength="120" placeholder="Optional transaction reference"><span class="help-text">For GCash, Maya, bank transfer, or card, staff must verify the transaction. This student project does not connect to a live payment gateway.</span></div>
                <button class="btn btn-primary" type="submit" style="width:100%">Confirm Reservation</button>
            </form>
        </section>
    </div>
<?php endif; ?>
