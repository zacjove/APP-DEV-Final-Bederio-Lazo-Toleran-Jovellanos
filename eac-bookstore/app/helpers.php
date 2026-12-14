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

/** Local, decorative line icons. No CDN or icon package is needed. */
function ui_icon(string $name): string
{
    $paths = [
        'pen'=>'<path d="m14 5 5 5M4 20l5-1L21 7a2 2 0 0 0-4-4L5 15l-1 5Z"/>',
        'book'=>'<path d="M12 5C9 3 5 3 3 4v15c3-1 6-1 9 1 3-2 6-2 9-1V4c-2-1-6-1-9 1Zm0 0v15"/>',
        'shirt'=>'<path d="m8 3-5 3-1 5 5 2V21h10v-8l5-2-1-5-5-3a4 4 0 0 1-8 0Z"/>',
        'notebook'=>'<rect x="6" y="3" width="14" height="18" rx="2"/><path d="M3 7h5M3 12h5M3 17h5M11 8h5M11 12h5"/>',
        'lanyard'=>'<path d="M8 3 5 6l7 9 7-9-3-3-4 7-4-7Zm4 12v3"/><rect x="9" y="18" width="6" height="4" rx="1"/>',
        'supplies'=>'<rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 8h8M8 12h5M8 16h8"/>',
        'menu'=>'<path d="M4 6h16M4 12h16M4 18h16"/>',
        'dashboard'=>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'catalog'=>'<path d="M4 19V5a2 2 0 0 1 2-2h14v16H6a2 2 0 0 0 0 4h14M8 7h8M8 11h6"/>',
        'products'=>'<path d="m12 3 9 5-9 5-9-5 9-5ZM3 8v9l9 5 9-5V8M12 13v9"/>',
        'inventory'=>'<path d="M3 8h18v13H3zM2 3h20v5H2zM9 12h6"/>',
        'restocks'=>'<path d="M3 5h12v13H3zM15 9h4l3 4v5h-7M7 21a2 2 0 1 0 0-4 2 2 0 0 0 0 4Zm12 0a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z"/>',
        'orders'=>'<path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3ZM9 7h6M9 11h6M9 15h4"/>',
        'pickup'=>'<path d="M5 7h14l2 14H3L5 7Zm4 0V5a3 3 0 0 1 6 0v2m-6 7 2 2 4-4"/>',
        'walkin'=>'<rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 10h18M7 15h3M14 15h3"/>',
        'users'=>'<circle cx="9" cy="7" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2M16 4a3 3 0 0 1 0 6m3 10v-2a6 6 0 0 0-3-5"/>',
        'bundles'=>'<path d="M3 4h5v16H3zM8 4h5v16H8zM14 5l5-1 3 15-5 1z"/>',
        'requests'=>'<path d="M4 4h16v13H9l-5 4V4Zm4 5h8m-8 4h5"/>',
        'refunds'=>'<path d="M9 14 4 9l5-5M4 9h10a6 6 0 0 1 0 12h-3"/>',
        'reports'=>'<path d="M3 3v18h18M7 17v-5m5 5V7m5 10V4"/>',
        'settings'=>'<circle cx="12" cy="12" r="3"/><path d="M10 3h4l1 3 3 1 3 2-1 3 1 3-3 2-3 1-1 3h-4l-1-3-3-1-3-2 1-3-1-3 3-2 3-1 1-3Z"/>',
        'audit'=>'<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2h6v2M9 9h6m-6 4h6m-6 4h4"/>',
        'notifications'=>'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 8-3 8h18s-3-1-3-8m-8 12h4"/>',
        'cart'=>'<path d="M2 3h3l3 12h11l3-9H6m4 15h.01M18 21h.01"/>',
        'profile'=>'<circle cx="12" cy="7" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
        'logout'=>'<path d="M10 17l5-5-5-5m5 5H3M14 3h6v18h-6"/>',
        'chevron'=>'<path d="m6 9 6 6 6-6"/>',
        'eye'=>'<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off'=>'<path d="M3 3l18 18M10 5a11 11 0 0 1 2 0c6.5 0 10 7 10 7a16 16 0 0 1-3 4M6 6a16 16 0 0 0-4 6s3.5 7 10 7a10 10 0 0 0 5-1"/>',
    ];
    $name = $name === 'orders_admin' ? 'orders' : $name;
    return '<svg class="ui-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ($paths[$name] ?? $paths['dashboard']) . '</svg>';
}

/** Creation-only password policy. Existing password hashes and login are unchanged.
 * UTF-8 byte limit avoids bcrypt truncation. Score is an indicator, not a guarantee.
 */
function password_strength(string $password): string
{
    $length = preg_match_all('/./us', $password);
    if ($length === false || $length < 7 || strlen($password) > 72 || trim($password) !== $password) return 'weak';
    if (preg_match('/^(.)\1+$/us', $password) || preg_match('/^(password|qwerty|letmein|admin|welcome|student|1234567890)[0-9!@#$%^&*._-]*$/i', $password)) return 'weak';
    $groups = (int)(bool)preg_match('/[a-z]/', $password) + (int)(bool)preg_match('/[A-Z]/', $password) + (int)(bool)preg_match('/[0-9]/', $password) + (int)(bool)preg_match('/[^a-zA-Z0-9]/', $password);
    if (($length >= 14 && $groups >= 3) || ($length >= 18 && $groups >= 2)) return 'strong';
    if (($length >= 7 && $groups >= 4) || ($length >= 10 && $groups >= 3) || ($length >= 14 && $groups >= 2)) return 'moderate';
    return 'weak';
}

function validate_new_password(string $password): void
{
    if (password_strength($password) === 'weak') {
        throw new RuntimeException('Choose a stronger password: use at least 7 characters with uppercase, lowercase, numbers and symbols, or a longer password with fewer character types. Avoid common passwords.');
    }
}

/** Map names/categories to local, decorative catalog icons. */
function product_icon_name(string $name, string $category): string
{
    $name = strtolower($name); $category = strtolower($category);
    if (preg_match('/ballpen|\bpen\b|pencil|marker/', $name)) return 'pen';
    if (preg_match('/notebook|notepad|journal/', $name)) return 'notebook';
    if (preg_match('/lanyard|id lace|id holder/', $name)) return 'lanyard';
    if (preg_match('/uniform|shirt|apparel|clothing/', $name . ' ' . $category)) return 'shirt';
    if (preg_match('/book|textbook/', $category . ' ' . $name)) return 'book';
    if (preg_match('/suppl|stationer/', $category)) return 'supplies';
    return 'products';
}
