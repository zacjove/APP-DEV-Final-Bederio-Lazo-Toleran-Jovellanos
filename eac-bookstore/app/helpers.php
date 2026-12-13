<?php
declare(strict_types=1);

function app_config(): array
{
    global $config;
    return $config;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $cfg = app_config()['db'];
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $cfg['host'], $cfg['port'], $cfg['name'], $cfg['charset']);
    $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // Keep MySQL NOW()/TIMESTAMP values aligned with the configured PHP timezone.
    $pdo->exec("SET time_zone = '" . date('P') . "'");
    return $pdo;
}

function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money(mixed $amount): string
{
    return '₱' . number_format((float)$amount, 2);
}

function app_name(): string
{
    return (string)(app_config()['app_name'] ?? 'EAC Bookstore');
}

function url(string $page = 'dashboard', array $params = []): string
{
    $script = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
    return $script . '?' . http_build_query(array_merge(['page' => $page], $params));
}

function redirect(string $page = 'dashboard', array $params = []): never
{
    header('Location: ' . url($page, $params));
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function pull_flash(): ?array
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($message) ? $message : null;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = (string)($_POST['csrf_token'] ?? '');
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        throw new RuntimeException('Your session token expired. Please refresh the page and try again.');
    }
}

function current_user(): ?array
{
    return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        flash('warning', 'Please log in to continue.');
        redirect('login');
    }
    // Recheck account status so an administrator's deactivation takes effect.
    $stmt = db()->prepare('SELECT u.status, r.role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?');
    $stmt->execute([(int)$user['id']]);
    $fresh = $stmt->fetch();
    if (!$fresh || $fresh['status'] !== 'active') {
        $_SESSION = [];
        session_regenerate_id(true);
        flash('warning', 'Your account is inactive. Please contact the bookstore administrator.');
        redirect('login');
    }
    $_SESSION['user']['role'] = $fresh['role_name'];
    return $_SESSION['user'];
}

function require_role(array $roles): array
{
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        exit('403 - You do not have permission to access this page.');
    }
    return $user;
}

function is_staff(): bool
{
    return is_logged_in() && in_array(current_user()['role'] ?? '', ['staff', 'admin'], true);
}

function is_admin(): bool
{
    return is_logged_in() && (current_user()['role'] ?? '') === 'admin';
}

function setting(string $key, string $default = ''): string
{
    static $cache = [];
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    $stmt = db()->prepare('SELECT setting_value FROM system_settings WHERE setting_key = ?');
    $stmt->execute([$key]);
    $value = $stmt->fetchColumn();
    $cache[$key] = $value === false ? $default : (string)$value;
    return $cache[$key];
}

function audit(string $action, string $entity, ?int $entityId = null, string $details = ''): void
{
    $user = current_user();
    $stmt = db()->prepare('INSERT INTO audit_logs (user_id, action, entity, entity_id, details) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$user['id'] ?? null, $action, $entity, $entityId, $details]);
}

function notify_user(int $userId, string $title, string $message, string $channel = 'in_app'): void
{
    $stmt = db()->prepare('INSERT INTO notifications (user_id, channel, title, message, status) VALUES (?, ?, ?, ?, ?)');
    // Email/SMS are logged as queued records until credentials for a real provider are configured.
    $status = $channel === 'in_app' ? 'sent' : 'queued';
    $stmt->execute([$userId, $channel, $title, $message, $status]);
}

function status_label(string $status): string
{
    return ucwords(str_replace(['_', '-'], ' ', $status));
}

function status_class(string $status): string
{
    return match ($status) {
        'completed', 'confirmed', 'active', 'ready_for_pickup', 'processed', 'approved' => 'success',
        'reserved', 'pending', 'paid', 'queued' => 'warning',
        'cancelled', 'expired', 'failed', 'inactive', 'rejected', 'archived' => 'danger',
        default => 'neutral',
    };
}

function post_int(string $key, int $default = 0): int
{
    $value = filter_var($_POST[$key] ?? $default, FILTER_VALIDATE_INT);
    return $value === false ? $default : (int)$value;
}

function get_int(string $key, int $default = 0): int
{
    $value = filter_var($_GET[$key] ?? $default, FILTER_VALIDATE_INT);
    return $value === false ? $default : (int)$value;
}

function require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        exit('Method Not Allowed');
    }
    verify_csrf();
}

function selected(mixed $a, mixed $b): string
{
    return (string)$a === (string)$b ? ' selected' : '';
}

function checked(mixed $value): string
{
    return $value ? ' checked' : '';
}

function product_stock(int $productId): array
{
    $stmt = db()->prepare("SELECT COALESCE(SUM(i.quantity_on_hand),0) AS on_hand,
        COALESCE(SUM(i.quantity_reserved),0) AS reserved,
        COALESCE(SUM(i.quantity_on_hand - i.quantity_reserved),0) AS available,
        COALESCE(SUM(i.reorder_level), 5) AS reorder_level
        FROM inventory i
        LEFT JOIN product_variants v ON v.id = i.variant_id
        WHERE i.product_id = ? OR v.product_id = ?");
    $stmt->execute([$productId, $productId]);
    $row = $stmt->fetch() ?: [];
    return [
        'on_hand' => (int)($row['on_hand'] ?? 0),
        'reserved' => (int)($row['reserved'] ?? 0),
        'available' => (int)($row['available'] ?? 0),
        'reorder_level' => (int)($row['reorder_level'] ?? 5),
    ];
}

function get_or_create_cart(int $userId): int
{
    $stmt = db()->prepare("SELECT id FROM carts WHERE user_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1");
    $stmt->execute([$userId]);
    $id = $stmt->fetchColumn();
    if ($id) {
        return (int)$id;
    }
    $stmt = db()->prepare("INSERT INTO carts (user_id, status) VALUES (?, 'active')");
    $stmt->execute([$userId]);
    return (int)db()->lastInsertId();
}

function inventory_row(int $productId, ?int $variantId, bool $forUpdate = false): ?array
{
    if ($variantId !== null) {
        $sql = 'SELECT * FROM inventory WHERE variant_id = ?' . ($forUpdate ? ' FOR UPDATE' : '');
        $stmt = db()->prepare($sql);
        $stmt->execute([$variantId]);
    } else {
        $sql = 'SELECT * FROM inventory WHERE product_id = ? AND variant_id IS NULL' . ($forUpdate ? ' FOR UPDATE' : '');
        $stmt = db()->prepare($sql);
        $stmt->execute([$productId]);
    }
    $row = $stmt->fetch();
    return $row ?: null;
}

function inventory_item_label(int $productId, ?int $variantId): string
{
    $stmt = db()->prepare('SELECT p.name, v.variant_name FROM products p LEFT JOIN product_variants v ON v.product_id = p.id AND v.id = ? WHERE p.id = ?');
    $stmt->execute([$variantId, $productId]);
    $row = $stmt->fetch();
    if (!$row) return 'Unknown item';
    return $row['name'] . (!empty($row['variant_name']) ? ' — ' . $row['variant_name'] : '');
}

function generate_order_reference(): string
{
    return 'EAC-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

function generate_pickup_code(): string
{
    return strtoupper(bin2hex(random_bytes(3)));
}
