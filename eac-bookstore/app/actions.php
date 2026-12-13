<?php
declare(strict_types=1);

/** Central POST action handler. All writes pass through CSRF validation and role checks. */
function handle_action(): void
{
    $action = (string)($_POST['action'] ?? '');
    if ($action === '') {
        throw new RuntimeException('No action was specified.');
    }
    require_post();

    if ($action === 'login') {
        $identifier = trim((string)($_POST['identifier'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $stmt = db()->prepare('SELECT u.*, r.role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = ? OR u.student_id = ? LIMIT 1');
        $stmt->execute([$identifier, $identifier]);
        $user = $stmt->fetch();
        if (!$user || $user['status'] !== 'active' || !password_verify($password, $user['password_hash'])) {
            throw new RuntimeException('Invalid login details or inactive account.');
        }
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => (int)$user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'student_id' => $user['student_id'],
            'role' => $user['role_name'],
        ];
        get_or_create_cart((int)$user['id']);
        audit('login', 'user', (int)$user['id'], 'User logged in');
        flash('success', 'Welcome back, ' . $user['name'] . '!');
        redirect('dashboard');
    }

    if ($action === 'register') {
        $studentId = trim((string)($_POST['student_id'] ?? ''));
        $name = trim((string)($_POST['name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        if ($studentId === '' || $name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Please provide your student ID, full name, and a valid email address.');
        }
        if (strlen($password) < 8) {
            throw new RuntimeException('Your password must contain at least 8 characters.');
        }
        if ($password !== $confirm) {
            throw new RuntimeException('The password confirmation does not match.');
        }
        $roleId = (int)db()->query("SELECT id FROM roles WHERE role_name = 'customer'")->fetchColumn();
        $stmt = db()->prepare('INSERT INTO users (student_id, name, email, phone, password_hash, role_id) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$studentId, $name, $email, $phone ?: null, password_hash($password, PASSWORD_DEFAULT), $roleId]);
        $userId = (int)db()->lastInsertId();
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => $userId, 'name' => $name, 'email' => $email, 'student_id' => $studentId, 'role' => 'customer'];
        get_or_create_cart($userId);
        audit('register', 'user', $userId, 'New customer account registered');
        flash('success', 'Your account has been created. You can now browse the bookstore.');
        redirect('dashboard');
    }

    if ($action === 'logout') {
        if (is_logged_in()) {
            audit('logout', 'user', (int)current_user()['id'], 'User logged out');
        }
        $_SESSION = [];
        session_regenerate_id(true);
        flash('success', 'You have been logged out.');
        redirect('login');
    }

    $user = require_login();
    $userId = (int)$user['id'];
    $role = (string)$user['role'];

    switch ($action) {
        case 'add_to_cart': {
            require_role(['customer']);
            $productId = post_int('product_id');
            $variantId = post_int('variant_id') ?: null;
            $quantity = max(1, min(99, post_int('quantity', 1)));
            $stmt = db()->prepare("SELECT id, name, status FROM products WHERE id = ? AND status = 'active'");
            $stmt->execute([$productId]);
            $product = $stmt->fetch();
            if (!$product) throw new RuntimeException('This product is unavailable.');
            $variants = get_product_variants($productId);
            if ($variants && $variantId === null) throw new RuntimeException('Please select a product size or variant.');
            if ($variantId !== null) {
                $v = db()->prepare("SELECT id FROM product_variants WHERE id = ? AND product_id = ? AND status = 'active'");
                $v->execute([$variantId, $productId]);
                if (!$v->fetchColumn()) throw new RuntimeException('The selected product variant is invalid.');
            }
            $stock = inventory_row($productId, $variantId);
            $available = $stock ? (int)$stock['quantity_on_hand'] - (int)$stock['quantity_reserved'] : 0;
            if ($quantity > $available) throw new RuntimeException('The requested quantity is greater than the available stock.');
            $cartId = get_or_create_cart($userId);
            if ($variantId === null) {
                $find = db()->prepare('SELECT id, quantity FROM cart_items WHERE cart_id = ? AND product_id = ? AND variant_id IS NULL LIMIT 1');
                $find->execute([$cartId, $productId]);
            } else {
                $find = db()->prepare('SELECT id, quantity FROM cart_items WHERE cart_id = ? AND variant_id = ? LIMIT 1');
                $find->execute([$cartId, $variantId]);
            }
            $existing = $find->fetch();
            $newQuantity = $quantity + (int)($existing['quantity'] ?? 0);
            if ($newQuantity > $available) throw new RuntimeException('Your cart quantity exceeds the available stock.');
            if ($existing) {
                db()->prepare('UPDATE cart_items SET quantity = ? WHERE id = ?')->execute([$newQuantity, $existing['id']]);
            } else {
                db()->prepare('INSERT INTO cart_items (cart_id, product_id, variant_id, quantity) VALUES (?, ?, ?, ?)')->execute([$cartId, $productId, $variantId, $quantity]);
            }
            flash('success', 'Item added to your cart. Stock will be reserved after checkout.');
            redirect('catalog');
        }

        case 'update_cart': {
            require_role(['customer']);
            $itemId = post_int('cart_item_id');
            $quantity = post_int('quantity');
            $cartId = get_or_create_cart($userId);
            $stmt = db()->prepare('SELECT * FROM cart_items WHERE id = ? AND cart_id = ?');
            $stmt->execute([$itemId, $cartId]);
            $item = $stmt->fetch();
            if (!$item) throw new RuntimeException('Cart item not found.');
            if ($quantity <= 0) {
                db()->prepare('DELETE FROM cart_items WHERE id = ?')->execute([$itemId]);
            } else {
                $stock = inventory_row((int)$item['product_id'], $item['variant_id'] !== null ? (int)$item['variant_id'] : null);
                $available = $stock ? (int)$stock['quantity_on_hand'] - (int)$stock['quantity_reserved'] : 0;
                if ($quantity > $available) throw new RuntimeException('The requested quantity is greater than the available stock.');
                db()->prepare('UPDATE cart_items SET quantity = ? WHERE id = ?')->execute([min(99, $quantity), $itemId]);
            }
            flash('success', 'Cart updated.');
            redirect('cart');
        }

        case 'remove_cart_item': {
            require_role(['customer']);
            $cartId = get_or_create_cart($userId);
            db()->prepare('DELETE FROM cart_items WHERE id = ? AND cart_id = ?')->execute([post_int('cart_item_id'), $cartId]);
            flash('success', 'Item removed from your cart.');
            redirect('cart');
        }

        case 'checkout': {
            require_role(['customer']);
            $noShowLimit = max(1, (int)setting('no_show_limit', '3'));
            $userStmt = db()->prepare('SELECT no_show_count FROM users WHERE id = ?');
            $userStmt->execute([$userId]);
            if ((int)$userStmt->fetchColumn() >= $noShowLimit) {
                throw new RuntimeException('Your account has reached the reservation no-show limit. Please contact the bookstore staff.');
            }
            $cart = cart_contents($userId);
            if (!$cart['items']) throw new RuntimeException('Your cart is empty.');
            $methodId = post_int('payment_method_id');
            $methodStmt = db()->prepare('SELECT * FROM payment_methods WHERE id = ? AND is_active = 1');
            $methodStmt->execute([$methodId]);
            $method = $methodStmt->fetch();
            if (!$method) throw new RuntimeException('Please select a valid payment method.');
            $paymentReference = trim((string)($_POST['payment_reference'] ?? ''));
            if ($method['method_code'] !== 'cash' && $paymentReference === '') throw new RuntimeException('Enter the transaction/reference number for your online payment, or choose Cash at Bookstore.');
            $hours = max(1, min(168, (int)setting('reservation_hours', '24')));
            $deadline = date('Y-m-d H:i:s', time() + ($hours * 3600));
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $lockedCart = $pdo->prepare("SELECT ci.*, p.name, p.price, p.status AS product_status,
                    v.variant_name, v.status AS variant_status
                    FROM cart_items ci JOIN products p ON p.id = ci.product_id
                    LEFT JOIN product_variants v ON v.id = ci.variant_id
                    WHERE ci.cart_id = ? FOR UPDATE");
                $lockedCart->execute([$cart['cart_id']]);
                $items = $lockedCart->fetchAll();
                if (!$items) throw new RuntimeException('Your cart is empty.');
                $total = 0.0;
                foreach ($items as $item) {
                    if ($item['product_status'] !== 'active' || ($item['variant_id'] !== null && $item['variant_status'] !== 'active')) {
                        throw new RuntimeException('A product in your cart is no longer available.');
                    }
                    $inv = inventory_row((int)$item['product_id'], $item['variant_id'] !== null ? (int)$item['variant_id'] : null, true);
                    $available = $inv ? (int)$inv['quantity_on_hand'] - (int)$inv['quantity_reserved'] : 0;
                    if (!$inv || (int)$item['quantity'] > $available) {
                        throw new RuntimeException('Stock changed while you were checking out. Please review your cart.');
                    }
                    $total += (float)$item['price'] * (int)$item['quantity'];
                }
                $reference = generate_order_reference();
                $pickupCode = generate_pickup_code();
                $insertOrder = $pdo->prepare("INSERT INTO orders (reference_number, customer_id, status, total, order_type, pickup_deadline) VALUES (?, ?, 'reserved', ?, 'online', ?)");
                $insertOrder->execute([$reference, $userId, $total, $deadline]);
                $orderId = (int)$pdo->lastInsertId();
                foreach ($items as $item) {
                    $productId = (int)$item['product_id'];
                    $variantId = $item['variant_id'] !== null ? (int)$item['variant_id'] : null;
                    $quantity = (int)$item['quantity'];
                    $lineTotal = (float)$item['price'] * $quantity;
                    $variantLabel = $item['variant_name'] ?: null;
                    $pdo->prepare('INSERT INTO order_items (order_id, product_id, variant_id, product_name, variant_label, quantity, unit_price, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$orderId, $productId, $variantId, $item['name'], $variantLabel, $quantity, $item['price'], $lineTotal]);
                    $inv = inventory_row($productId, $variantId, true);
                    $pdo->prepare('UPDATE inventory SET quantity_reserved = quantity_reserved + ? WHERE id = ?')->execute([$quantity, $inv['id']]);
                    $pdo->prepare('INSERT INTO stock_movements (product_id, variant_id, movement_type, quantity, reference_type, reference_id, notes, performed_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$productId, $variantId, 'reserved', $quantity, 'order', $orderId, 'Stock reserved during online checkout', $userId]);
                }
                $pdo->prepare('INSERT INTO payments (order_id, payment_method_id, amount, status, reference_number) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$orderId, $methodId, $total, 'pending', $paymentReference ?: null]);
                $pdo->prepare('INSERT INTO pickups (order_id, pickup_deadline, pickup_code) VALUES (?, ?, ?)')->execute([$orderId, $deadline, $pickupCode]);
                $pdo->prepare("UPDATE carts SET status = 'converted' WHERE id = ?")->execute([$cart['cart_id']]);
                get_or_create_cart($userId);
                audit('order_reserved', 'order', $orderId, 'Reservation ' . $reference . ' created; payment method: ' . $method['method_name']);
                notify_user($userId, 'Reservation confirmed', 'Your order ' . $reference . ' is reserved. Pickup deadline: ' . $deadline . '.');
                $pdo->commit();
                flash('success', 'Reservation successful! Your reference number is ' . $reference . '.');
                redirect('orders');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        }

        case 'cancel_order': {
            $orderId = post_int('order_id');
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare('SELECT o.*, p.status AS payment_status FROM orders o LEFT JOIN payments p ON p.order_id = o.id WHERE o.id = ? FOR UPDATE');
                $stmt->execute([$orderId]);
                $order = $stmt->fetch();
                if (!$order) throw new RuntimeException('Order not found.');
                if ($role === 'customer' && (int)$order['customer_id'] !== $userId) throw new RuntimeException('You cannot cancel another customer\'s order.');
                if (!in_array($role, ['customer', 'staff', 'admin'], true)) throw new RuntimeException('Not authorized.');
                if ($order['status'] !== 'reserved' || $order['payment_status'] !== 'pending') {
                    throw new RuntimeException('Only unpaid reservations can be cancelled here. Contact staff to request a refund for a paid order.');
                }
                release_order_reservations($orderId, 'cancelled', $userId);
                $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ?")->execute([$orderId]);
                audit('order_cancelled', 'order', $orderId, 'Unpaid reservation cancelled');
                notify_user((int)$order['customer_id'], 'Reservation cancelled', 'Your reservation ' . $order['reference_number'] . ' was cancelled. Stock is available again.');
                $pdo->commit();
                flash('success', 'Reservation cancelled and stock returned to available inventory.');
                redirect($role === 'customer' ? 'orders' : 'orders_admin');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        }

        case 'submit_payment': {
            require_role(['customer']);
            $orderId = post_int('order_id');
            $methodId = post_int('payment_method_id');
            $reference = trim((string)($_POST['payment_reference'] ?? ''));
            $stmt = db()->prepare("SELECT o.id, o.customer_id, o.status, p.id AS payment_id, p.status AS payment_status
                FROM orders o JOIN payments p ON p.order_id = o.id WHERE o.id = ? AND o.customer_id = ?");
            $stmt->execute([$orderId, $userId]);
            $order = $stmt->fetch();
            if (!$order || $order['status'] !== 'reserved' || $order['payment_status'] !== 'pending') throw new RuntimeException('This order is not awaiting payment.');
            $methodStmt = db()->prepare('SELECT method_code FROM payment_methods WHERE id = ? AND is_active = 1');
            $methodStmt->execute([$methodId]);
            $methodCode = $methodStmt->fetchColumn();
            if (!$methodCode) throw new RuntimeException('Please choose an active payment method.');
            if ($methodCode !== 'cash' && $reference === '') throw new RuntimeException('Enter the transaction/reference number for your online payment.');
            db()->prepare('UPDATE payments SET payment_method_id = ?, reference_number = ? WHERE id = ?')->execute([$methodId, $reference ?: null, $order['payment_id']]);
            audit('payment_submitted', 'order', $orderId, 'Payment method/reference submitted for verification');
            flash('success', 'Payment details submitted. Bookstore staff will verify the payment.');
            redirect('orders');
        }

        case 'confirm_payment': {
            require_role(['staff', 'admin']);
            $orderId = post_int('order_id');
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("SELECT o.*, p.id AS payment_id, p.status AS payment_status, p.reference_number AS payment_reference, pm.method_code FROM orders o JOIN payments p ON p.order_id = o.id JOIN payment_methods pm ON pm.id = p.payment_method_id WHERE o.id = ? FOR UPDATE");
                $stmt->execute([$orderId]);
                $order = $stmt->fetch();
                if (!$order || $order['status'] !== 'reserved' || $order['payment_status'] !== 'pending') throw new RuntimeException('This order is not awaiting payment verification.');
                if ($order['method_code'] !== 'cash' && trim((string)$order['payment_reference']) === '') throw new RuntimeException('This online payment has no transaction reference. Ask the customer to submit payment details first.');
                $pdo->prepare("UPDATE payments SET status = 'confirmed', date_paid = NOW() WHERE id = ?")->execute([$order['payment_id']]);
                $pdo->prepare("UPDATE orders SET status = 'paid' WHERE id = ?")->execute([$orderId]);
                audit('payment_confirmed', 'order', $orderId, 'Payment verified by staff');
                notify_user((int)$order['customer_id'], 'Payment confirmed', 'Payment for order ' . $order['reference_number'] . ' has been confirmed.');
                $pdo->commit();
                flash('success', 'Payment confirmed. The order can now be marked ready for pickup.');
                redirect('orders_admin');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        }

        case 'mark_ready': {
            require_role(['staff', 'admin']);
            $orderId = post_int('order_id');
            $stmt = db()->prepare("SELECT o.*, p.status AS payment_status, pk.pickup_code FROM orders o JOIN payments p ON p.order_id = o.id LEFT JOIN pickups pk ON pk.order_id = o.id WHERE o.id = ?");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();
            if (!$order || $order['status'] !== 'paid' || $order['payment_status'] !== 'confirmed') throw new RuntimeException('Only paid orders can be marked ready for pickup.');
            db()->prepare("UPDATE orders SET status = 'ready_for_pickup' WHERE id = ?")->execute([$orderId]);
            audit('order_ready', 'order', $orderId, 'Order marked ready for pickup');
            notify_user((int)$order['customer_id'], 'Order ready for pickup', 'Your order ' . $order['reference_number'] . ' is ready. Pickup code: ' . $order['pickup_code']);
            flash('success', 'Order marked ready for pickup.');
            redirect('orders_admin');
        }

        case 'release_order': {
            require_role(['staff', 'admin']);
            $lookup = trim((string)($_POST['lookup'] ?? ''));
            if ($lookup === '') throw new RuntimeException('Enter the order reference number or pickup code.');
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("SELECT o.*, pk.id AS pickup_id, pk.pickup_code FROM orders o JOIN pickups pk ON pk.order_id = o.id WHERE o.reference_number = ? OR pk.pickup_code = ? LIMIT 1 FOR UPDATE");
                $stmt->execute([$lookup, strtoupper($lookup)]);
                $order = $stmt->fetch();
                if (!$order) throw new RuntimeException('No order matched that reference number or pickup code.');
                if ($order['status'] !== 'ready_for_pickup') throw new RuntimeException('This order is not ready for pickup. Confirm payment and mark it ready first.');
                complete_order_inventory((int)$order['id'], $userId);
                $pdo->prepare("UPDATE orders SET status = 'completed' WHERE id = ?")->execute([$order['id']]);
                $pdo->prepare('UPDATE pickups SET released_by = ?, released_at = NOW() WHERE id = ?')->execute([$userId, $order['pickup_id']]);
                audit('order_released', 'order', (int)$order['id'], 'Order released to customer');
                notify_user((int)$order['customer_id'], 'Order completed', 'Your order ' . $order['reference_number'] . ' has been released. Thank you!');
                $pdo->commit();
                flash('success', 'Pickup verified. Order ' . $order['reference_number'] . ' is now completed.');
                redirect('pickup');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        }

        case 'adjust_stock': {
            require_role(['staff', 'admin']);
            $productId = post_int('product_id');
            $variantId = post_int('variant_id') ?: null;
            $newOnHand = post_int('new_quantity', -1);
            $newReorderLevel = max(0, post_int('reorder_level', 5));
            $note = trim((string)($_POST['notes'] ?? 'Manual stock count adjustment'));
            if ($newOnHand < 0) throw new RuntimeException('Stock quantity cannot be negative.');
            $pdo = db();
            $pdo->beginTransaction();
            try {
                if ($variantId !== null) {
                    $checkVariant = db()->prepare('SELECT id FROM product_variants WHERE id = ? AND product_id = ?');
                    $checkVariant->execute([$variantId, $productId]);
                    if (!$checkVariant->fetchColumn()) throw new RuntimeException('The selected variant does not belong to this product.');
                }
                $variantCount = db()->prepare("SELECT COUNT(*) FROM product_variants WHERE product_id = ? AND status = 'active'");
                $variantCount->execute([$productId]);
                if ((int)$variantCount->fetchColumn() > 0 && $variantId === null) throw new RuntimeException('Select a size or variant for this product.');
                $inv = inventory_row($productId, $variantId, true);
                if (!$inv) throw new RuntimeException('Inventory record not found.');
                if ($newOnHand < (int)$inv['quantity_reserved']) throw new RuntimeException('New stock cannot be lower than the quantity already reserved.');
                $difference = abs($newOnHand - (int)$inv['quantity_on_hand']);
                $pdo->prepare('UPDATE inventory SET quantity_on_hand = ?, reorder_level = ? WHERE id = ?')->execute([$newOnHand, $newReorderLevel, $inv['id']]);
                if ($difference > 0) {
                    $pdo->prepare('INSERT INTO stock_movements (product_id, variant_id, movement_type, quantity, reference_type, notes, performed_by) VALUES (?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$productId, $variantId, 'adjusted', $difference, 'manual', $note ?: 'Manual stock count adjustment', $userId]);
                }
                audit('stock_adjusted', 'product', $productId, 'Stock set to ' . $newOnHand . '. ' . $note);
                $pdo->commit();
                flash('success', 'Inventory quantity updated.');
                redirect('inventory');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        }

        case 'create_product': {
            require_role(['admin']);
            $categoryId = post_int('category_id');
            $name = trim((string)($_POST['name'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
            $initialStock = post_int('initial_stock');
            $reorder = max(0, post_int('reorder_level', 5));
            $variantText = trim((string)($_POST['variant_sizes'] ?? ''));
            if ($categoryId <= 0 || $name === '' || $price === false || $price < 0 || $initialStock < 0) throw new RuntimeException('Complete the product details with valid price and stock values.');
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $pdo->prepare("INSERT INTO products (category_id, name, description, price, status) VALUES (?, ?, ?, ?, 'active')")
                    ->execute([$categoryId, $name, $description ?: null, $price]);
                $productId = (int)$pdo->lastInsertId();
                $variants = array_values(array_unique(array_filter(array_map('trim', explode(',', $variantText)))));
                if ($variants) {
                    foreach ($variants as $variantName) {
                        $size = $variantName;
                        $pdo->prepare('INSERT INTO product_variants (product_id, variant_name, size) VALUES (?, ?, ?)')->execute([$productId, $variantName, $size]);
                        $variantId = (int)$pdo->lastInsertId();
                        $pdo->prepare('INSERT INTO inventory (variant_id, quantity_on_hand, quantity_reserved, reorder_level) VALUES (?, ?, 0, ?)')->execute([$variantId, $initialStock, $reorder]);
                        if ($initialStock > 0) {
                            $pdo->prepare("INSERT INTO stock_movements (product_id, variant_id, movement_type, quantity, reference_type, notes, performed_by) VALUES (?, ?, 'adjusted', ?, 'opening_balance', 'Initial stock', ?)")
                                ->execute([$productId, $variantId, $initialStock, $userId]);
                        }
                    }
                } else {
                    $pdo->prepare('INSERT INTO inventory (product_id, quantity_on_hand, quantity_reserved, reorder_level) VALUES (?, ?, 0, ?)')->execute([$productId, $initialStock, $reorder]);
                    if ($initialStock > 0) {
                        $pdo->prepare("INSERT INTO stock_movements (product_id, movement_type, quantity, reference_type, notes, performed_by) VALUES (?, 'adjusted', ?, 'opening_balance', 'Initial stock', ?)")
                            ->execute([$productId, $initialStock, $userId]);
                    }
                }
                audit('product_created', 'product', $productId, 'Created product: ' . $name);
                $pdo->commit();
                flash('success', 'Product created successfully.');
                redirect('products');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        }

        case 'update_product': {
            require_role(['admin']);
            $productId = post_int('product_id');
            $categoryId = post_int('category_id');
            $name = trim((string)($_POST['name'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
            $status = (string)($_POST['status'] ?? 'active');
            if ($name === '' || $categoryId <= 0 || $price === false || $price < 0 || !in_array($status, ['active', 'archived'], true)) throw new RuntimeException('Invalid product details.');
            db()->prepare('UPDATE products SET category_id = ?, name = ?, description = ?, price = ?, status = ? WHERE id = ?')->execute([$categoryId, $name, $description ?: null, $price, $status, $productId]);
            audit('product_updated', 'product', $productId, 'Product details updated');
            flash('success', 'Product details updated.');
            redirect('products');
        }

        case 'create_category': {
            require_role(['admin']);
            $name = trim((string)($_POST['name'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            if ($name === '') throw new RuntimeException('Category name is required.');
            db()->prepare('INSERT INTO categories (name, description) VALUES (?, ?)')->execute([$name, $description ?: null]);
            $id = (int)db()->lastInsertId();
            audit('category_created', 'category', $id, 'Created category ' . $name);
            flash('success', 'Category added.');
            redirect('products');
        }

        case 'create_supplier': {
            require_role(['staff', 'admin']);
            $name = trim((string)($_POST['name'] ?? ''));
            $contact = trim((string)($_POST['contact_person'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $phone = trim((string)($_POST['phone'] ?? ''));
            if ($name === '') throw new RuntimeException('Supplier name is required.');
            db()->prepare('INSERT INTO suppliers (name, contact_person, email, phone) VALUES (?, ?, ?, ?)')->execute([$name, $contact ?: null, $email ?: null, $phone ?: null]);
            $id = (int)db()->lastInsertId();
            audit('supplier_created', 'supplier', $id, 'Supplier ' . $name . ' created');
            flash('success', 'Supplier added.');
            redirect('restocks');
        }

        case 'create_restock': {
            require_role(['staff', 'admin']);
            $supplierId = post_int('supplier_id');
            $productId = post_int('product_id');
            $variantId = post_int('variant_id') ?: null;
            $quantity = post_int('quantity');
            $unitCost = filter_var($_POST['unit_cost'] ?? '', FILTER_VALIDATE_FLOAT);
            $notes = trim((string)($_POST['notes'] ?? ''));
            if ($supplierId <= 0 || $productId <= 0 || $quantity <= 0 || ($unitCost !== false && $unitCost < 0)) throw new RuntimeException('Enter a supplier, product, and positive quantity.');
            if ($variantId !== null) {
                $v = db()->prepare('SELECT id FROM product_variants WHERE id = ? AND product_id = ?');
                $v->execute([$variantId, $productId]);
                if (!$v->fetchColumn()) throw new RuntimeException('The selected variant does not belong to this product.');
            }
            $variantCountStmt = db()->prepare("SELECT COUNT(*) FROM product_variants WHERE product_id = ? AND status = 'active'");
            $variantCountStmt->execute([$productId]);
            if ((int)$variantCountStmt->fetchColumn() > 0 && $variantId === null) throw new RuntimeException('Select a size or variant for this product.');
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $pdo->prepare('INSERT INTO restocks (supplier_id, received_by, notes) VALUES (?, ?, ?)')->execute([$supplierId, $userId, $notes ?: null]);
                $restockId = (int)$pdo->lastInsertId();
                $pdo->prepare('INSERT INTO restock_items (restock_id, product_id, variant_id, quantity, unit_cost) VALUES (?, ?, ?, ?, ?)')->execute([$restockId, $productId, $variantId, $quantity, $unitCost === false ? null : $unitCost]);
                $inv = inventory_row($productId, $variantId, true);
                if ($inv) {
                    $pdo->prepare('UPDATE inventory SET quantity_on_hand = quantity_on_hand + ? WHERE id = ?')->execute([$quantity, $inv['id']]);
                } elseif ($variantId !== null) {
                    $pdo->prepare('INSERT INTO inventory (variant_id, quantity_on_hand, quantity_reserved, reorder_level) VALUES (?, ?, 0, ?)')->execute([$variantId, $quantity, (int)setting('low_stock_default', '5')]);
                } else {
                    $pdo->prepare('INSERT INTO inventory (product_id, quantity_on_hand, quantity_reserved, reorder_level) VALUES (?, ?, 0, ?)')->execute([$productId, $quantity, (int)setting('low_stock_default', '5')]);
                }
                $pdo->prepare("INSERT INTO stock_movements (product_id, variant_id, movement_type, quantity, reference_type, reference_id, notes, performed_by) VALUES (?, ?, 'restocked', ?, 'restock', ?, ?, ?)")
                    ->execute([$productId, $variantId, $quantity, $restockId, $notes ?: 'Stock received from supplier', $userId]);
                audit('stock_restocked', 'restock', $restockId, 'Received ' . $quantity . ' units for product #' . $productId);
                $pdo->commit();
                flash('success', 'Restock recorded and inventory updated.');
                redirect('restocks');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        }

        case 'create_user': {
            require_role(['admin']);
            $name = trim((string)($_POST['name'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $phone = trim((string)($_POST['phone'] ?? ''));
            $password = (string)($_POST['password'] ?? '');
            $roleName = (string)($_POST['role'] ?? 'staff');
            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || !in_array($roleName, ['staff', 'admin'], true)) {
                throw new RuntimeException('Enter a name, valid email, password of at least 8 characters, and valid staff/admin role.');
            }
            $roleStmt = db()->prepare('SELECT id FROM roles WHERE role_name = ?');
            $roleStmt->execute([$roleName]);
            $roleId = (int)$roleStmt->fetchColumn();
            db()->prepare('INSERT INTO users (name, email, phone, password_hash, role_id) VALUES (?, ?, ?, ?, ?)')
                ->execute([$name, $email, $phone ?: null, password_hash($password, PASSWORD_DEFAULT), $roleId]);
            $newId = (int)db()->lastInsertId();
            audit('user_created', 'user', $newId, 'Created ' . $roleName . ' account for ' . $email);
            flash('success', ucfirst($roleName) . ' account created.');
            redirect('users');
        }

        case 'toggle_user': {
            require_role(['admin']);
            $targetId = post_int('user_id');
            if ($targetId === $userId) throw new RuntimeException('You cannot deactivate your own account.');
            $stmt = db()->prepare("UPDATE users SET status = IF(status = 'active', 'inactive', 'active') WHERE id = ?");
            $stmt->execute([$targetId]);
            if ($stmt->rowCount() < 1) throw new RuntimeException('User account not found.');
            audit('user_status_changed', 'user', $targetId, 'User active status toggled');
            flash('success', 'User account status updated.');
            redirect('users');
        }

        case 'update_settings': {
            require_role(['admin']);
            $hours = post_int('reservation_hours');
            $limit = post_int('no_show_limit');
            $lowStock = post_int('low_stock_default');
            if ($hours < 1 || $hours > 168 || $limit < 1 || $limit > 20 || $lowStock < 0) throw new RuntimeException('Use valid settings: reservation 1–168 hours, no-show limit 1–20, and non-negative low-stock level.');
            $settings = ['reservation_hours' => (string)$hours, 'no_show_limit' => (string)$limit, 'low_stock_default' => (string)$lowStock];
            foreach ($settings as $key => $value) {
                db()->prepare('INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)')->execute([$key, $value]);
            }
            audit('settings_updated', 'system_settings', null, 'Reservation, no-show, and low-stock settings updated');
            flash('success', 'System settings saved.');
            redirect('settings');
        }

        case 'mark_notification_read': {
            db()->prepare("UPDATE notifications SET status = 'read', read_at = NOW() WHERE id = ? AND user_id = ?")->execute([post_int('notification_id'), $userId]);
            flash('success', 'Notification marked as read.');
            redirect('notifications');
        }

        case 'create_notify_request': {
            require_role(['customer']);
            $productId = post_int('product_id');
            $variantId = post_int('variant_id') ?: null;
            $type = (string)($_POST['request_type'] ?? 'notify_me');
            if (!in_array($type, ['notify_me', 'pre_order'], true)) throw new RuntimeException('Invalid request type.');
            if ($variantId !== null) {
                $variantCheck = db()->prepare('SELECT id FROM product_variants WHERE id = ? AND product_id = ?');
                $variantCheck->execute([$variantId, $productId]);
                if (!$variantCheck->fetchColumn()) throw new RuntimeException('The selected variant does not belong to this product.');
            }
            $exists = db()->prepare("SELECT id FROM notify_requests WHERE user_id = ? AND product_id = ? AND ((variant_id IS NULL AND ? IS NULL) OR variant_id = ?) AND status = 'pending' LIMIT 1");
            $exists->execute([$userId, $productId, $variantId, $variantId]);
            if (!$exists->fetchColumn()) {
                db()->prepare('INSERT INTO notify_requests (user_id, product_id, variant_id, request_type) VALUES (?, ?, ?, ?)')->execute([$userId, $productId, $variantId, $type]);
            }
            flash('success', 'Your out-of-stock request has been recorded.');
            redirect('catalog');
        }

        case 'update_notify_request': {
            require_role(['staff', 'admin']);
            $requestId = post_int('request_id');
            $status = (string)($_POST['status'] ?? 'pending');
            if (!in_array($status, ['pending', 'notified', 'fulfilled', 'cancelled'], true)) throw new RuntimeException('Invalid request status.');
            $stmt = db()->prepare('SELECT user_id FROM notify_requests WHERE id = ?');
            $stmt->execute([$requestId]);
            $targetUser = (int)$stmt->fetchColumn();
            if (!$targetUser) throw new RuntimeException('Notification request not found.');
            db()->prepare('UPDATE notify_requests SET status = ? WHERE id = ?')->execute([$status, $requestId]);
            if ($status === 'notified' || $status === 'fulfilled') notify_user($targetUser, 'Product availability update', 'There is an update to your out-of-stock product request. Please check the catalog.');
            audit('notify_request_updated', 'notify_request', $requestId, 'Request status changed to ' . $status);
            flash('success', 'Availability request updated.');
            redirect('requests');
        }

        case 'create_refund': {
            require_role(['customer']);
            $orderId = post_int('order_id');
            $reason = trim((string)($_POST['reason'] ?? ''));
            $stmt = db()->prepare("SELECT o.id, o.total, o.status, p.status AS payment_status FROM orders o JOIN payments p ON p.order_id = o.id WHERE o.id = ? AND o.customer_id = ?");
            $stmt->execute([$orderId, $userId]);
            $order = $stmt->fetch();
            if (!$order || !in_array($order['status'], ['paid', 'ready_for_pickup'], true) || $order['payment_status'] !== 'confirmed') throw new RuntimeException('Refund requests are only available for paid orders that have not been picked up.');
            if ($reason === '') throw new RuntimeException('Please provide a reason for the refund request.');
            $exists = db()->prepare("SELECT id FROM refunds WHERE order_id = ? AND status IN ('pending','approved') LIMIT 1");
            $exists->execute([$orderId]);
            if ($exists->fetchColumn()) throw new RuntimeException('A refund request already exists for this order.');
            db()->prepare("INSERT INTO refunds (order_id, user_id, amount, reason, status) VALUES (?, ?, ?, ?, 'pending')")->execute([$orderId, $userId, $order['total'], $reason]);
            $refundId = (int)db()->lastInsertId();
            audit('refund_requested', 'refund', $refundId, 'Customer requested a refund for order #' . $orderId);
            flash('success', 'Refund request submitted for staff review.');
            redirect('orders');
        }

        case 'process_refund': {
            require_role(['staff', 'admin']);
            $refundId = post_int('refund_id');
            $decision = (string)($_POST['decision'] ?? 'rejected');
            if (!in_array($decision, ['approved', 'rejected', 'processed'], true)) throw new RuntimeException('Invalid refund action.');
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare('SELECT r.*, o.status AS order_status, o.reference_number, p.id AS payment_id FROM refunds r JOIN orders o ON o.id = r.order_id LEFT JOIN payments p ON p.order_id = o.id WHERE r.id = ? FOR UPDATE');
                $stmt->execute([$refundId]);
                $refund = $stmt->fetch();
                if (!$refund) throw new RuntimeException('Refund request not found.');
                if ($decision === 'processed') {
                    if ($refund['status'] !== 'approved') throw new RuntimeException('Approve the refund request before processing it.');
                    if ($refund['order_status'] === 'completed') throw new RuntimeException('This order has already been picked up. Handle any refund outside the reservation workflow.');
                    if (in_array($refund['order_status'], ['paid', 'ready_for_pickup'], true)) {
                        release_order_reservations((int)$refund['order_id'], 'cancelled', $userId);
                        $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ?")->execute([$refund['order_id']]);
                    }
                    if ($refund['payment_id']) $pdo->prepare("UPDATE payments SET status = 'refunded' WHERE id = ?")->execute([$refund['payment_id']]);
                    $pdo->prepare("UPDATE refunds SET status = 'processed' WHERE id = ?")->execute([$refundId]);
                } else {
                    $pdo->prepare('UPDATE refunds SET status = ? WHERE id = ?')->execute([$decision, $refundId]);
                }
                audit('refund_' . $decision, 'refund', $refundId, 'Refund ' . $decision . ' for order ' . $refund['reference_number']);
                notify_user((int)$refund['user_id'], 'Refund request update', 'Your refund request for order ' . $refund['reference_number'] . ' is now ' . $decision . '.');
                $pdo->commit();
                flash('success', 'Refund status updated.');
                redirect('refunds');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        }

        case 'add_bundle_item': {
            require_role(['admin']);
            $bundleId = post_int('bundle_id');
            $productId = post_int('product_id');
            $variantId = post_int('variant_id') ?: null;
            $quantity = max(1, post_int('quantity', 1));
            if ($bundleId <= 0 || $productId <= 0) throw new RuntimeException('Choose a booklist and product.');
            if ($variantId !== null) {
                $variantCheck = db()->prepare('SELECT id FROM product_variants WHERE id = ? AND product_id = ?');
                $variantCheck->execute([$variantId, $productId]);
                if (!$variantCheck->fetchColumn()) throw new RuntimeException('The selected variant does not belong to this product.');
            }
            db()->prepare('INSERT INTO bundle_items (bundle_id, product_id, variant_id, quantity) VALUES (?, ?, ?, ?)')->execute([$bundleId, $productId, $variantId, $quantity]);
            audit('bundle_item_added', 'bundle', $bundleId, 'Added product #' . $productId . ' to bundle');
            flash('success', 'Product added to the selected booklist.');
            redirect('bundles');
        }

        case 'toggle_payment_method': {
            require_role(['admin']);
            $methodId = post_int('payment_method_id');
            $stmt = db()->prepare('UPDATE payment_methods SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?');
            $stmt->execute([$methodId]);
            if ($stmt->rowCount() < 1) throw new RuntimeException('Payment method not found.');
            audit('payment_method_toggled', 'payment_method', $methodId, 'Payment method active status changed');
            flash('success', 'Payment method status updated.');
            redirect('settings');
        }

        case 'create_bundle': {
            require_role(['admin']);
            $name = trim((string)($_POST['name'] ?? ''));
            $program = trim((string)($_POST['program'] ?? ''));
            $year = trim((string)($_POST['year_level'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            $productId = post_int('product_id');
            $quantity = max(1, post_int('quantity', 1));
            if ($name === '' || $productId <= 0) throw new RuntimeException('Bundle name and at least one product are required.');
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $pdo->prepare("INSERT INTO bundles (name, program, year_level, description, status) VALUES (?, ?, ?, ?, 'active')")->execute([$name, $program ?: null, $year ?: null, $description ?: null]);
                $bundleId = (int)$pdo->lastInsertId();
                $pdo->prepare('INSERT INTO bundle_items (bundle_id, product_id, quantity) VALUES (?, ?, ?)')->execute([$bundleId, $productId, $quantity]);
                audit('bundle_created', 'bundle', $bundleId, 'Created booklist bundle ' . $name);
                $pdo->commit();
                flash('success', 'Booklist bundle created.');
                redirect('bundles');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        }

        case 'walk_in_sale': {
            require_role(['staff', 'admin']);
            $productId = post_int('product_id');
            $variantId = post_int('variant_id') ?: null;
            $quantity = post_int('quantity');
            $methodId = post_int('payment_method_id');
            if ($productId <= 0 || $quantity <= 0 || $methodId <= 0) throw new RuntimeException('Choose a product, quantity, and payment method.');
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $productStmt = $pdo->prepare("SELECT * FROM products WHERE id = ? AND status = 'active'");
                $productStmt->execute([$productId]);
                $product = $productStmt->fetch();
                $methodStmt = $pdo->prepare('SELECT * FROM payment_methods WHERE id = ? AND is_active = 1');
                $methodStmt->execute([$methodId]);
                $method = $methodStmt->fetch();
                if (!$product || !$method) throw new RuntimeException('Product or payment method is unavailable.');
                $variantCountStmt = $pdo->prepare("SELECT COUNT(*) FROM product_variants WHERE product_id = ? AND status = 'active'");
                $variantCountStmt->execute([$productId]);
                if ((int)$variantCountStmt->fetchColumn() > 0 && $variantId === null) throw new RuntimeException('Select a size or variant for this product.');
                $inv = inventory_row($productId, $variantId, true);
                $available = $inv ? (int)$inv['quantity_on_hand'] - (int)$inv['quantity_reserved'] : 0;
                if (!$inv || $quantity > $available) throw new RuntimeException('Not enough available stock for this walk-in sale.');
                $variantLabel = null;
                if ($variantId !== null) {
                    $v = $pdo->prepare('SELECT variant_name FROM product_variants WHERE id = ? AND product_id = ?');
                    $v->execute([$variantId, $productId]);
                    $variantLabel = $v->fetchColumn();
                    if (!$variantLabel) throw new RuntimeException('Invalid product variant.');
                }
                $total = (float)$product['price'] * $quantity;
                $reference = generate_order_reference();
                $pdo->prepare("INSERT INTO orders (reference_number, customer_id, status, total, order_type) VALUES (?, ?, 'completed', ?, 'walk-in')")
                    ->execute([$reference, $userId, $total]);
                $orderId = (int)$pdo->lastInsertId();
                $pdo->prepare('INSERT INTO order_items (order_id, product_id, variant_id, product_name, variant_label, quantity, unit_price, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$orderId, $productId, $variantId, $product['name'], $variantLabel, $quantity, $product['price'], $total]);
                $pdo->prepare('UPDATE inventory SET quantity_on_hand = quantity_on_hand - ? WHERE id = ?')->execute([$quantity, $inv['id']]);
                $pdo->prepare("INSERT INTO stock_movements (product_id, variant_id, movement_type, quantity, reference_type, reference_id, notes, performed_by) VALUES (?, ?, 'walk_in_sale', ?, 'order', ?, 'Walk-in sale', ?)")
                    ->execute([$productId, $variantId, $quantity, $orderId, $userId]);
                $pdo->prepare("INSERT INTO payments (order_id, payment_method_id, amount, status, date_paid) VALUES (?, ?, ?, 'confirmed', NOW())")
                    ->execute([$orderId, $methodId, $total]);
                audit('walk_in_sale', 'order', $orderId, 'Walk-in sale ' . $reference);
                $pdo->commit();
                flash('success', 'Walk-in sale recorded. Reference: ' . $reference);
                redirect('walkin');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        }

        default:
            throw new RuntimeException('Unknown action.');
    }
}
