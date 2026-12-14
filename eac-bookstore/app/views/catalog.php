<?php
$search = trim((string)($_GET['q'] ?? ''));
$categoryId = get_int('category');
$minPrice = trim((string)($_GET['min_price'] ?? ''));
$maxPrice = trim((string)($_GET['max_price'] ?? ''));
$sizeFilter = trim((string)($_GET['size'] ?? ''));
$categories = db()->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
$sql = "SELECT p.*, c.name AS category_name,
    COALESCE((SELECT SUM(i.quantity_on_hand - i.quantity_reserved)
        FROM inventory i LEFT JOIN product_variants v ON v.id = i.variant_id
        WHERE i.product_id = p.id OR v.product_id = p.id), 0) AS available_stock
    FROM products p JOIN categories c ON c.id = p.category_id WHERE p.status = 'active'";
$params = [];
if ($search !== '') { $sql .= ' AND (p.name LIKE ? OR p.description LIKE ?)'; $params[] = '%' . $search . '%'; $params[] = '%' . $search . '%'; }
if ($categoryId > 0) { $sql .= ' AND p.category_id = ?'; $params[] = $categoryId; }
if ($minPrice !== '' && is_numeric($minPrice)) { $sql .= ' AND p.price >= ?'; $params[] = (float)$minPrice; }
if ($maxPrice !== '' && is_numeric($maxPrice)) { $sql .= ' AND p.price <= ?'; $params[] = (float)$maxPrice; }
if ($sizeFilter !== '') { $sql .= " AND EXISTS (SELECT 1 FROM product_variants vf WHERE vf.product_id = p.id AND vf.status = 'active' AND (vf.size LIKE ? OR vf.variant_name LIKE ?))"; $params[] = '%' . $sizeFilter . '%'; $params[] = '%' . $sizeFilter . '%'; }
$sql .= ' ORDER BY c.name, p.name';
$stmt = db()->prepare($sql); $stmt->execute($params); $products = $stmt->fetchAll();
$sections = [];
foreach ($products as $item) { $sections[(int)$item['category_id']][] = $item; }
?>
<section class="panel">
    <form method="get" class="toolbar" action="<?= e($_SERVER['SCRIPT_NAME'] ?? 'index.php') ?>">
        <input type="hidden" name="page" value="catalog">
        <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search books, uniforms, supplies...">
        <select name="category"><option value="0">All categories</option><?php foreach ($categories as $cat): ?><option value="<?= (int)$cat['id'] ?>"<?= selected($categoryId, $cat['id']) ?>><?= e($cat['name']) ?></option><?php endforeach; ?></select>
        <input type="number" name="min_price" min="0" step="0.01" value="<?= e($minPrice) ?>" placeholder="Min price">
        <input type="number" name="max_price" min="0" step="0.01" value="<?= e($maxPrice) ?>" placeholder="Max price">
        <input type="search" name="size" value="<?= e($sizeFilter) ?>" placeholder="Size / variant">
        <button class="btn btn-primary" type="submit">Search</button><a class="btn btn-secondary" href="<?= e(url('catalog')) ?>">Clear</a>
    </form>
    <p class="muted small">Available stock is calculated as quantity on hand minus quantity reserved.</p>
</section>
<?php if (!$products): ?>
    <section class="panel empty-state"><h2>No products found</h2><p>Try another keyword or category.</p></section>
<?php else: ?>
    <nav class="category-jumps" aria-label="Jump to product category">
        <?php foreach ($sections as $categoryKey => $items): ?><a href="#category-<?= $categoryKey ?>"><?= ui_icon(product_icon_name('', $items[0]['category_name'])) ?><?= e($items[0]['category_name']) ?> <span><?= count($items) ?></span></a><?php endforeach; ?>
    </nav>
    <?php foreach ($sections as $categoryKey => $items): ?>
    <section class="catalog-section" id="category-<?= $categoryKey ?>" aria-labelledby="category-title-<?= $categoryKey ?>">
        <div class="category-heading"><div><?= ui_icon(product_icon_name('', $items[0]['category_name'])) ?><h2 id="category-title-<?= $categoryKey ?>"><?= e($items[0]['category_name']) ?></h2></div><span class="muted small"><?= count($items) ?> <?= count($items) === 1 ? 'product' : 'products' ?></span></div>
        <div class="product-grid">
        <?php foreach ($items as $product): ?>
            <?php $variants = get_product_variants((int)$product['id']); $stockInfo = product_stock((int)$product['id']); $available = $stockInfo['available']; $stockStatus = $available <= 0 ? 'Out of Stock' : ($available <= $stockInfo['reorder_level'] ? 'Low Stock' : 'In Stock'); ?>
            <article class="product-card">
                <div class="product-meta"><span class="product-icon"><?= ui_icon(product_icon_name($product['name'], $product['category_name'])) ?></span><span class="badge badge-<?= $available <= 0 ? 'danger' : ($available <= $stockInfo['reorder_level'] ? 'warning' : 'success') ?>"><?= e($stockStatus) ?></span></div>
                <div><span class="eyebrow"><?= e($product['category_name']) ?></span><h3><?= e($product['name']) ?></h3></div>
                <p><?= e($product['description'] ?: 'No additional description available.') ?></p>
                <div class="product-meta"><strong class="price"><?= money($product['price']) ?></strong><span class="muted small"><?= $available ?> available</span></div>
                <?php if ($user['role'] === 'customer' && $available > 0): ?>
                    <form method="post" action="<?= e(url('catalog')) ?>">
                        <?= csrf_field() ?><input type="hidden" name="action" value="add_to_cart"><input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
                        <?php if ($variants): ?>
                            <div class="field"><label>Size / Variant</label><select name="variant_id" required><option value="">Select variant</option><?php foreach ($variants as $variant): ?><option value="<?= (int)$variant['id'] ?>"<?= (int)$variant['available_stock'] <= 0 ? ' disabled' : '' ?>><?= e($variant['variant_name']) ?> — <?= (int)$variant['available_stock'] ?> available</option><?php endforeach; ?></select></div>
                        <?php endif; ?>
                        <div class="field"><label>Quantity</label><input type="number" name="quantity" value="1" min="1" max="99" required></div>
                        <button class="btn btn-primary" type="submit" style="width:100%">Add to Cart</button>
                    </form>
                <?php elseif ($user['role'] === 'customer'): ?>
                    <form method="post" action="<?= e(url('catalog')) ?>">
                        <?= csrf_field() ?><input type="hidden" name="action" value="create_notify_request"><input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
                        <?php if ($variants): ?><div class="field"><label>Variant (optional)</label><select name="variant_id"><option value="">Any available size</option><?php foreach ($variants as $variant): ?><option value="<?= (int)$variant['id'] ?>"><?= e($variant['variant_name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
                        <div class="field"><label>Request</label><select name="request_type"><option value="notify_me">Notify me when available</option><option value="pre_order">Pre-order request</option></select></div>
                        <button class="btn btn-secondary" type="submit" style="width:100%">Request Availability</button>
                    </form>
                <?php else: ?>
                    <a class="btn btn-secondary" href="<?= e(url('inventory')) ?>">View Inventory</a>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
        </div>
    </section>
    <?php endforeach; ?>
<?php endif; ?>
