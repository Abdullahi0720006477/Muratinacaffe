<?php
require_once __DIR__ . '/includes/auth.php';
require_permission('receipt');

$pdo = db();
$no  = trim($_GET['no'] ?? '');

$stmt = $pdo->prepare(
    'SELECT s.*, u.full_name cashier, u.role served_role, w.full_name waiter_name, c.name customer
     FROM sales s
     LEFT JOIN users u ON u.id = s.user_id
     LEFT JOIN users w ON w.id = s.waiter_id
     LEFT JOIN customers c ON c.id = s.customer_id
     WHERE s.receipt_no = ? LIMIT 1'
);
$stmt->execute([$no]);
$sale = $stmt->fetch();

if (!$sale) {
    http_response_code(404);
    die('Receipt not found.');
}

// Non-managers may only view receipts for sales they processed or were assigned to as waiter.
$isOwnerOrWaiter = (int) $sale['user_id'] === (int) current_user()['id'] || (!empty($sale['waiter_id']) && (int) $sale['waiter_id'] === (int) current_user()['id']);
if (user_role() !== 'manager' && !$isOwnerOrWaiter) {
    http_response_code(403);
    die('Access denied.');
}

$items = $pdo->prepare('SELECT * FROM sale_items WHERE sale_id = ?');
$items->execute([$sale['id']]);
$items = $items->fetchAll();

$remainingPoints = null;
if (!empty($sale['customer_id'])) {
    $remainingPoints = (int) $pdo->query('SELECT loyalty_points FROM customers WHERE id = ' . (int) $sale['customer_id'])->fetchColumn();
}

$set = settings();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Receipt <?= e($sale['receipt_no']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <style>body{background:#ece8e1;padding:1rem}</style>
</head>
<body>
<div class="text-center mb-3 d-print-none">
    <button class="btn btn-brand" onclick="window.print()"><i class="fa-solid fa-print"></i> Print</button>
    <a class="btn btn-outline-secondary" href="<?= BASE_URL ?>/api/receipt_pdf.php?no=<?= e($sale['receipt_no']) ?>" target="_blank"><i class="fa-solid fa-file-pdf"></i> PDF / Download</a>
    <a class="btn btn-success" target="_blank"
       href="https://wa.me/?text=<?= urlencode(($set['company_name'] ?? 'Muratina Café') . " receipt " . $sale['receipt_no'] . " — Total: " . money($sale['total'])) ?>">
        <i class="fa-brands fa-whatsapp"></i> WhatsApp
    </a>
    <a class="btn btn-outline-secondary" href="<?= BASE_URL ?>/pos.php"><i class="fa-solid fa-arrow-left"></i> Back to POS</a>
</div>

<?php $rName = $set['receipt_name'] ?: ($set['company_name'] ?? 'Muratina Café'); ?>
<div class="receipt" id="receipt" style="width:<?= ($set['receipt_width'] ?? '80') === '58' ? '230' : '300' ?>px">
    <?php if (($set['receipt_show_logo'] ?? 1)): ?>
        <div class="login-logo" style="margin:0 auto .5rem;width:54px;height:54px;font-size:1.4rem"><i class="fa-solid fa-mug-hot"></i></div>
        <h3><?= e($rName) ?></h3>
    <?php endif; ?>
    <?php if (($set['receipt_show_phone'] ?? 1)): ?>
        <div class="r-center"><?= e($set['address'] ?? '') ?></div>
        <div class="r-center"><?= e($set['phone'] ?? '') ?></div>
        <div class="r-center"><?= e($set['email'] ?? '') ?></div>
    <?php endif; ?>
    <?php if (($set['receipt_show_kra'] ?? 1) && !empty($set['kra_pin'])): ?><div class="r-center">PIN: <?= e($set['kra_pin']) ?></div><?php endif; ?>
    <?php if (!empty($set['receipt_header_note'])): ?><div class="r-center"><?= e($set['receipt_header_note']) ?></div><?php endif; ?>
    <div class="r-line"></div>

    <table>
        <tr><td>Receipt #</td><td style="text-align:right"><?= e($sale['receipt_no']) ?></td></tr>
        <tr><td>Date</td><td style="text-align:right"><?= e(date('d M Y H:i', strtotime($sale['created_at']))) ?></td></tr>
        <?php if (($set['receipt_show_table'] ?? 1) && !empty($sale['table_name'])): ?>
            <tr><td>Table</td><td style="text-align:right"><strong><?= e($sale['table_name']) ?></strong></td></tr>
        <?php endif; ?>
        <?php if (($set['receipt_show_served'] ?? 1)): ?>
            <?php if (!empty($sale['waiter_name'])): ?>
                <tr><td>Served by</td><td style="text-align:right"><?= e($sale['waiter_name']) ?> (Waiter)</td></tr>
                <tr><td>Cashier</td><td style="text-align:right"><?= e($sale['cashier'] ?? '—') ?></td></tr>
            <?php else: ?>
                <tr><td>Served by</td><td style="text-align:right"><?= e($sale['cashier'] ?? '—') ?><?= $sale['served_role'] ? ' (' . e(ucfirst($sale['served_role'])) . ')' : '' ?></td></tr>
            <?php endif; ?>
        <?php endif; ?>
        <?php if (($set['receipt_show_customer'] ?? 1)): ?>
            <tr><td>Customer</td><td style="text-align:right"><?= e($sale['customer'] ?? 'Walk-in') ?></td></tr>
        <?php endif; ?>
    </table>
    <div class="r-line"></div>

    <table>
        <thead><tr><td><b>Item</b></td><td style="text-align:center"><b>Qty</b></td><td style="text-align:right"><b>Total</b></td></tr></thead>
        <tbody>
        <?php foreach ($items as $it): ?>
            <tr>
                <td><?= e($it['product_name']) ?><br><small><?= money($it['price']) ?></small></td>
                <td style="text-align:center"><?= (int) $it['qty'] ?></td>
                <td style="text-align:right"><?= money($it['line_total']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <div class="r-line"></div>

    <table>
        <tr><td>Subtotal</td><td style="text-align:right"><?= money($sale['subtotal']) ?></td></tr>
        <?php 
        $pointsRedeemed = (int) ($sale['points_redeemed'] ?? 0);
        $manualDiscount = (float) $sale['discount'] - $pointsRedeemed;
        ?>
        <?php if ($manualDiscount > 0): ?>
            <tr><td>Discount</td><td style="text-align:right">- <?= money($manualDiscount) ?></td></tr>
        <?php endif; ?>
        <?php if ($pointsRedeemed > 0): ?>
            <tr><td>Points Redeemed</td><td style="text-align:right">- <?= money($pointsRedeemed) ?> (<?= $pointsRedeemed ?> pts)</td></tr>
        <?php endif; ?>
        <?php if (($set['receipt_show_tax'] ?? 1) && (float) $sale['tax'] > 0): ?>
            <tr><td>VAT incl. (<?= e($set['tax_rate'] ?? 16) ?>%)</td><td style="text-align:right"><?= money($sale['tax']) ?></td></tr>
        <?php endif; ?>
        <?php if (($sale['service_charge'] ?? 0) > 0): ?>
            <tr><td>Service Charge</td><td style="text-align:right"><?= money($sale['service_charge']) ?></td></tr>
        <?php endif; ?>
        <tr style="font-size:1.1em;font-weight:bold"><td>TOTAL</td><td style="text-align:right"><?= money($sale['total']) ?></td></tr>
        <?php if (($set['receipt_show_payment_method'] ?? 1)): ?>
        <tr><td>Payment</td><td style="text-align:right"><?= e($sale['payment_method']) ?></td></tr>
        <?php endif; ?>
    </table>
    <div class="r-line"></div>
    <?php if (!empty($set['mpesa_paybill'])): ?>
        <div class="r-center">PAY VIA M-PESA</div>
        <div class="r-center">Paybill / Till</div>
        <div class="r-center" style="font-weight:bold;font-size:<?= (int) ($set['mpesa_number_size'] ?? 22) ?>px"><?= e($set['mpesa_paybill']) ?></div>
        <?php if (!empty($set['mpesa_account'])): ?><div class="r-center">Acc: <?= e($set['mpesa_account']) ?></div><?php endif; ?>
        <div class="r-line"></div>
    <?php endif; ?>
    <div class="r-center"><?= e($set['receipt_footer'] ?? 'Thank you!') ?></div>
    <?php if ($remainingPoints !== null): ?>
        <div class="r-center" style="font-size:0.85em;margin-top:.25rem">Loyalty Balance: <?= $remainingPoints ?> pts</div>
    <?php endif; ?>
    <div class="r-center" style="margin-top:.5rem">★ ★ ★</div>
</div>
</body>
</html>
