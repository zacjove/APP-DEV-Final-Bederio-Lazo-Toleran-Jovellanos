<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this seed script from the command line only.\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = db();

$roleIds = [];
foreach ($pdo->query('SELECT id, role_name FROM roles')->fetchAll() as $role) $roleIds[$role['role_name']] = (int)$role['id'];

$demoUsers = [
    ['student_id' => '2026-00001', 'name' => 'Demo Student', 'email' => 'student@eac-demo.edu.ph', 'password' => 'Student123!', 'role' => 'customer'],
    ['student_id' => null, 'name' => 'Demo Staff', 'email' => 'staff@eac-demo.edu.ph', 'password' => 'Staff123!', 'role' => 'staff'],
    ['student_id' => null, 'name' => 'Demo Administrator', 'email' => 'admin@eac-demo.edu.ph', 'password' => 'Admin123!', 'role' => 'admin'],
];
foreach ($demoUsers as $demo) {
    $check = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $check->execute([$demo['email']]);
    if (!$check->fetchColumn()) {
        $insert = $pdo->prepare('INSERT INTO users (student_id, name, email, password_hash, role_id) VALUES (?, ?, ?, ?, ?)');
        $insert->execute([$demo['student_id'], $demo['name'], $demo['email'], password_hash($demo['password'], PASSWORD_DEFAULT), $roleIds[$demo['role']]]);
    }
}

$categoryMap = [];
$categoryData = [
    ['Books', 'Textbooks, workbooks, and required reading materials.'],
    ['Uniforms', 'School uniforms, PE uniforms, and apparel.'],
    ['School Supplies', 'Notebooks, stationery, and other school essentials.'],
];
foreach ($categoryData as [$name, $description]) {
    $stmt = $pdo->prepare('SELECT id FROM categories WHERE name = ?');
    $stmt->execute([$name]);
    $id = $stmt->fetchColumn();
    if (!$id) {
        $pdo->prepare('INSERT INTO categories (name, description) VALUES (?, ?)')->execute([$name, $description]);
        $id = $pdo->lastInsertId();
    }
    $categoryMap[$name] = (int)$id;
}

function seed_product(PDO $pdo, int $categoryId, string $name, string $description, float $price, int $stock, bool $variants = false): int
{
    $stmt = $pdo->prepare('SELECT id FROM products WHERE name = ?');
    $stmt->execute([$name]);
    $productId = $stmt->fetchColumn();
    if ($productId) return (int)$productId;
    $pdo->prepare("INSERT INTO products (category_id, name, description, price, status) VALUES (?, ?, ?, ?, 'active')")
        ->execute([$categoryId, $name, $description, $price]);
    $productId = (int)$pdo->lastInsertId();
    if ($variants) {
        foreach (['Small', 'Medium', 'Large', 'XL'] as $size) {
            $pdo->prepare('INSERT INTO product_variants (product_id, variant_name, size) VALUES (?, ?, ?)')->execute([$productId, $size, $size]);
            $variantId = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO inventory (variant_id, quantity_on_hand, quantity_reserved, reorder_level) VALUES (?, ?, 0, 3)')->execute([$variantId, $stock]);
            $pdo->prepare("INSERT INTO stock_movements (product_id, variant_id, movement_type, quantity, reference_type, notes) VALUES (?, ?, 'adjusted', ?, 'opening_balance', 'Demo opening stock')")
                ->execute([$productId, $variantId, $stock]);
        }
    } else {
        $pdo->prepare('INSERT INTO inventory (product_id, quantity_on_hand, quantity_reserved, reorder_level) VALUES (?, ?, 0, 5)')->execute([$productId, $stock]);
        $pdo->prepare("INSERT INTO stock_movements (product_id, movement_type, quantity, reference_type, notes) VALUES (?, 'adjusted', ?, 'opening_balance', 'Demo opening stock')")
            ->execute([$productId, $stock]);
    }
    return $productId;
}

$book1 = seed_product($pdo, $categoryMap['Books'], 'Introduction to Computing', 'Sample introductory computing textbook.', 650.00, 18);
$book2 = seed_product($pdo, $categoryMap['Books'], 'College Algebra', 'Sample mathematics textbook for first-year students.', 550.00, 12);
$uniform = seed_product($pdo, $categoryMap['Uniforms'], 'EAC PE Uniform', 'PE uniform available in multiple sizes.', 850.00, 5, true);
$shirt = seed_product($pdo, $categoryMap['Uniforms'], 'EAC Department Shirt', 'Department shirt in multiple sizes.', 450.00, 4, true);
seed_product($pdo, $categoryMap['School Supplies'], 'School ID Lace', 'Official school ID lace.', 80.00, 30);
seed_product($pdo, $categoryMap['School Supplies'], 'Laboratory Notebook', 'Notebook for laboratory activities.', 120.00, 20);
seed_product($pdo, $categoryMap['School Supplies'], 'Blue Ballpen', 'Blue-ink ballpen for everyday school use.', 15.00, 50);

$supplierCheck = $pdo->prepare('SELECT id FROM suppliers WHERE name = ?');
$supplierCheck->execute(['EAC Sample Supplier']);
if (!$supplierCheck->fetchColumn()) {
    $pdo->prepare('INSERT INTO suppliers (name, contact_person, email, phone) VALUES (?, ?, ?, ?)')
        ->execute(['EAC Sample Supplier', 'Bookstore Purchasing', 'supplier@example.com', '09170000000']);
}

$bundleCheck = $pdo->prepare('SELECT id FROM bundles WHERE name = ?');
$bundleCheck->execute(['BSN 1st Year Sample Booklist']);
if (!$bundleCheck->fetchColumn()) {
    $pdo->prepare("INSERT INTO bundles (name, program, year_level, description, status) VALUES (?, ?, ?, ?, 'active')")
        ->execute(['BSN 1st Year Sample Booklist', 'BSN', '1st Year', 'Sample booklist bundle for demonstration.']);
    $bundleId = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO bundle_items (bundle_id, product_id, quantity) VALUES (?, ?, ?)')->execute([$bundleId, $book1, 1]);
    $pdo->prepare('INSERT INTO bundle_items (bundle_id, product_id, quantity) VALUES (?, ?, ?)')->execute([$bundleId, $book2, 1]);
}

echo "Seed completed. Demo accounts (change passwords before real use):\n";
echo "Admin:   admin@eac-demo.edu.ph / Admin123!\n";
echo "Staff:   staff@eac-demo.edu.ph / Staff123!\n";
echo "Student: student@eac-demo.edu.ph / Student123! (Student ID: 2026-00001)\n";
