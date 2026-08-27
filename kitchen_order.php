<?php
/**
 * Kitchen Order Ticket (KOT) — Print Order page for Kitchen / Cook staff.
 */
require_once __DIR__ . '/includes/auth.php';
require_permission('pos');

$tableId = (int) ($_GET['table_id'] ?? 0);

if (!$tableId) {
    http_response_code(400);
    die('Table ID is required.');
}

$pdo = db();

// Fetch active table order
$stmt = $pdo->prepare('
    SELECT o.*, t.table_number, w.full_name AS waiter_name
    FROM table_orders o
    JOIN restaurant_tables t ON t.id = o.table_id
    LEFT JOIN users w ON w.id = o.waiter_id
    WHERE o.table_id = ? LIMIT 1
');
$stmt->execute([$tableId]);
$order = $stmt->fetch();

if (!$order) {
    // If no order in table_orders, fetch table name
    $tStmt = $pdo->prepare('SELECT table_number FROM restaurant_tables WHERE id = ?');
    $tStmt->execute([$tableId]);
    $tName = $tStmt->fetchColumn() ?: "Table #$tableId";
    http_response_code(404);
    die("No active kitchen order found for $tName.");
}

$itemStmt = $pdo->prepare('
    SELECT oi.*, p.name AS product_name
    FROM table_order_items oi
    JOIN products p ON p.id = oi.product_id
    WHERE oi.order_id = ?
');
$itemStmt->execute([$order['id']]);
$items = $itemStmt->fetchAll();

$set = settings();
$rName = $set['company_name'] ?? 'Muratina Café';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Kitchen Order — <?= e($order['table_number']) ?></title>
    <style>
        @page { size: 80mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body {
            font-family: 'Courier New', 'Consolas', monospace;
            font-size: 14px;
            font-weight: 700;
            width: 80mm;
            margin: 0 auto;
            padding: 4mm;
            color: #000;
            line-height: 1.4;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .kot-header {
            border-bottom: 2px dashed #000;
            padding-bottom: 6px;
            margin-bottom: 8px;
            text-align: center;
        }
        .table-banner {
            font-size: 22px;
            font-weight: 900;
            border: 2px solid #000;
            padding: 4px;
            margin: 6px 0;
            text-align: center;
            text-transform: uppercase;
        }
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 13px; }
        .meta-table td { padding: 2px 0; }
        .line { border-top: 2px dashed #000; margin: 6px 0; }
        .items-table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        .items-table th, .items-table td { padding: 5px 0; text-align: left; vertical-align: top; }
        .items-table .qty { font-size: 18px; font-weight: 900; width: 35px; text-align: center; }
        .items-table .item-name { font-size: 16px; font-weight: 800; }
        .note-box {
            border: 1px solid #000;
            padding: 4px 6px;
            margin-top: 8px;
            font-size: 12px;
        }
        .btn-print {
            background: #b5651d;
            color: #fff;
            border: none;
            padding: 8px 16px;
            font-size: 14px;
            border-radius: 4px;
            cursor: pointer;
            margin-bottom: 12px;
        }
        @media print {
            .no-print { display: none !important; }
        }
    </style>
</head>
<body onload="window.print()">

<div class="text-center no-print" style="margin-bottom: 15px;">
    <button class="btn-print" onclick="window.print()">🖨️ Print Kitchen Ticket</button>
</div>

<div class="kot-header">
    <div style="font-size:16px; font-weight:900;">*** KITCHEN ORDER TICKET ***</div>
    <small><?= e($rName) ?></small>
</div>

<div class="table-banner">
    🪑 <?= e($order['table_number']) ?>
</div>

<table class="meta-table">
    <tr><td>Date:</td><td class="text-right"><?= date('d M Y H:i', strtotime($order['created_at'])) ?></td></tr>
    <tr><td>Waiter:</td><td class="text-right"><?= e($order['waiter_name'] ?? 'Staff') ?></td></tr>
</table>

<div class="line"></div>

<table class="items-table">
    <thead>
        <tr style="border-bottom: 1px solid #000;">
            <th class="qty">QTY</th>
            <th class="item-name">ITEM DESCRIPTION</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($items as $it): ?>
            <tr>
                <td class="qty">[ <?= (int) $it['qty'] ?> ]</td>
                <td class="item-name"><?= e($it['product_name']) ?>
                    <?php if (!empty($it['note'])): ?>
                        <br><span style="font-weight:700;font-size:13px;text-transform:uppercase">↳ <?= e($it['note']) ?></span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<div class="line"></div>

<?php if (!empty($order['note'])): ?>
    <div class="note-box">
        <strong>SPECIAL INSTRUCTIONS:</strong><br>
        <?= e($order['note']) ?>
    </div>
<?php endif; ?>

<div class="text-center" style="margin-top: 15px; font-size: 12px;">
    --- END OF KITCHEN ORDER ---
</div>

</body>
</html>
