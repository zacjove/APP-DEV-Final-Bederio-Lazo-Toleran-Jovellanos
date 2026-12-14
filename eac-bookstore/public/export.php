<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
try {
    require_role(['admin']);
    $type = (string)($_GET['type'] ?? '');
    $filename = 'eac-' . $type . '-' . date('Ymd') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel compatibility.
    $safe = static function (mixed $value): string {
        $text = (string)($value ?? '');
        return preg_match('/^[=+\-@\t\r]/', $text) ? "'" . $text : $text;
    };
    if ($type === 'sales') {
        fputcsv($out, ['Reference', 'Customer', 'Order Type', 'Status', 'Total', 'Payment Method', 'Payment Status', 'Created At']);
        $rows = db()->query("SELECT o.reference_number, u.name AS customer_name, o.order_type, o.status, o.total, pm.method_name, p.status AS payment_status, o.created_at FROM orders o JOIN users u ON u.id = o.customer_id LEFT JOIN payments p ON p.order_id = o.id LEFT JOIN payment_methods pm ON pm.id = p.payment_method_id WHERE o.status = 'completed' ORDER BY o.created_at DESC")->fetchAll();
        foreach ($rows as $row) fputcsv($out, array_map($safe, array_values($row)));
    } elseif ($type === 'inventory') {
        fputcsv($out, ['Product', 'Variant', 'Quantity On Hand', 'Quantity Reserved', 'Available Stock', 'Reorder Level']);
        $rows = db()->query("SELECT COALESCE(p.name, vp.name) AS product_name, v.variant_name, i.quantity_on_hand, i.quantity_reserved, (i.quantity_on_hand - i.quantity_reserved) AS available_stock, i.reorder_level FROM inventory i LEFT JOIN products p ON p.id = i.product_id LEFT JOIN product_variants v ON v.id = i.variant_id LEFT JOIN products vp ON vp.id = v.product_id ORDER BY product_name, v.variant_name")->fetchAll();
        foreach ($rows as $row) fputcsv($out, array_map($safe, array_values($row)));
    } else {
        fclose($out);
        http_response_code(400);
        exit('Invalid export type.');
    }
    fclose($out);
    exit;
} catch (Throwable $e) {
    error_log('CSV export failed: ' . $e->getMessage());
    http_response_code(403);
    exit('You do not have permission to export this report.');
}
