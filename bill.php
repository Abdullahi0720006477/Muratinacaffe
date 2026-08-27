<?php
/**
 * Customer Bill / Pre-payment Invoice — Print Bill page.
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
    SELECT o.*, t.table_number, w.full_name AS waiter_name, c.name AS customer_name
    FROM table_orders o
    JOIN restaurant_tables t ON t.id = o.table_id
    LEFT JOIN users w ON w.id = o.waiter_id
    LEFT JOIN customers c ON c.id = o.customer_id
    WHERE o.table_id = ? LIMIT 1
');
$stmt->execute([$tableId]);
$order = $stmt->fetch();

if (!$order) {
    $tStmt = $pdo->prepare('SELECT table_number FROM restaurant_tables WHERE id = ?');
    $tStmt->execute([$tableId]);
    $tName = $tStmt->fetchColumn() ?: "Table #$tableId";
    http_response_code(404);
    die("No active order found for $tName to print bill.");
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
$subtotal = 0;
foreach ($items as $it) {
    $subtotal += (float)$it['price'] * (int)$it['qty'];
}

$discount = (float) ($order['discount'] ?? 0);
$taxable  = max(0, $subtotal - $discount);
$taxRate  = (float) ($set['tax_rate'] ?? 0);
$svcRate  = (float) ($set['service_charge'] ?? 0);
// VAT is included in the price — shown for records, not added on top.
$tax      = $taxRate > 0 ? round($taxable - $taxable / (1 + $taxRate / 100), 2) : 0;
$service  = round($taxable * ($svcRate / 100), 2);
$total    = round($taxable + $service, 2);

$rName = $set['receipt_name'] ?: ($set['company_name'] ?? 'Muratina Café');
$width = ($set['receipt_width'] ?? '80') === '58' ? '58' : '80';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Bill — <?= e($order['table_number']) ?></title>
    <style>
        @page { size: <?= $width ?>mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body {
            font-family: 'Courier New', 'Consolas', monospace;
            font-size: <?= $width === '58' ? '12' : '13' ?>px;
            font-weight: 700;
            width: <?= $width ?>mm;
            margin: 0 auto;
            padding: 4mm;
            color: #000;
            line-height: 1.4;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .bill-header { text-align: center; margin-bottom: 6px; }
        .bill-header h3 { margin: 2px 0; font-size: 18px; font-weight: 900; }
        .table-banner {
            font-size: 18px;
            font-weight: 900;
            border: 2px dashed #000;
            padding: 4px;
            margin: 6px 0;
            text-align: center;
        }
        .line { border-top: 2px dashed #000; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 2px 0; font-weight: 700; vertical-align: top; }
        .r { text-align: right; }
        .tot-row { font-weight: 900; font-size: 1.2em; }
        .tot-row td { border-top: 2px solid #000; border-bottom: 2px solid #000; padding: 4px 0; }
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
    <button class="btn-print" onclick="window.print()">🖨️ Print Customer Bill</button>
</div>

<div class="bill-header">
    <h3><?= e($rName) ?></h3>
    <div><?= e($set['address'] ?? '') ?></div>
    <div>Phone: <?= e($set['phone'] ?? '') ?></div>
    <div style="margin-top: 4px; font-weight: 900;">*** PRE-PAYMENT BILL ***</div>
</div>

<div class="table-banner">
    🪑 <?= e($order['table_number']) ?>
</div>

<table>
    <tr><td>Date</td><td class="r"><?= date('d M Y H:i', strtotime($order['created_at'])) ?></td></tr>
    <tr><td>Served by</td><td class="r"><?= e($order['waiter_name'] ?? 'Staff') ?></td></tr>
    <tr><td>Customer</td><td class="r"><?= e($order['customer_name'] ?? 'Walk-in') ?></td></tr>
</table>

<div class="line"></div>

<table>
    <thead>
        <tr style="border-bottom:1px solid #000;">
            <td><b>Item</b></td>
            <td class="text-center"><b>Qty</b></td>
            <td class="r"><b>Total</b></td>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($items as $it): ?>
            <tr>
                <td><?= e($it['product_name']) ?><br><small><?= money($it['price']) ?></small></td>
                <td class="text-center"><?= (int)$it['qty'] ?></td>
                <td class="r"><?= money((float)$it['price'] * (int)$it['qty']) ?></td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<div class="line"></div>

<table>
    <tr><td>Subtotal</td><td class="r"><?= money($subtotal) ?></td></tr>
    <?php if ($discount > 0): ?>
        <tr><td>Discount</td><td class="r">- <?= money($discount) ?></td></tr>
    <?php endif; ?>
    <?php if ($tax > 0): ?>
        <tr><td>VAT incl. (<?= $taxRate ?>%)</td><td class="r"><?= money($tax) ?></td></tr>
    <?php endif; ?>
    <?php if ($service > 0): ?>
        <tr><td>Service (<?= $svcRate ?>%)</td><td class="r"><?= money($service) ?></td></tr>
    <?php endif; ?>
    <tr class="tot-row">
        <td>TOTAL DUE</td>
        <td class="r"><?= money($total) ?></td>
    </tr>
</table>

<div class="line"></div>

<?php if (!empty($set['mpesa_paybill'])): ?>
<div class="text-center" style="font-weight:900;">PAY VIA M-PESA</div>
<table>
    <tr><td>Paybill / Till</td><td class="r"><strong><?= e($set['mpesa_paybill']) ?></strong></td></tr>
    <?php if (!empty($set['mpesa_account'])): ?><tr><td>Account</td><td class="r"><?= e($set['mpesa_account']) ?></td></tr><?php endif; ?>
    <tr><td>Amount</td><td class="r"><strong><?= money($total) ?></strong></td></tr>
</table>
<div class="line"></div>
<?php endif; ?>

<div class="text-center" style="margin-top: 10px; font-size: 11px;">
    *** PLEASE PRESENT THIS BILL TO THE CASHIER ***<br>
    Thank you for dining with us!
</div>

</body>
</html>
