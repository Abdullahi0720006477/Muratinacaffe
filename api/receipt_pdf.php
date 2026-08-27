<?php
/**
 * Printable receipt — opens a clean print dialog the browser saves as PDF.
 * (Avoids heavy PDF libraries so it runs on a stock Laragon install.)
 */
require_once __DIR__ . '/../includes/auth.php';
require_permission('receipt');

$pdo = db();
$no  = trim($_GET['no'] ?? '');

$stmt = $pdo->prepare(
    'SELECT s.*, u.full_name cashier, u.role served_role, w.full_name waiter_name, c.name customer FROM sales s
     LEFT JOIN users u ON u.id = s.user_id
     LEFT JOIN users w ON w.id = s.waiter_id
     LEFT JOIN customers c ON c.id = s.customer_id WHERE s.receipt_no = ? LIMIT 1'
);
$stmt->execute([$no]);
$sale = $stmt->fetch();
if (!$sale) { http_response_code(404); die('Receipt not found.'); }

$isOwnerOrWaiter = (int) $sale['user_id'] === (int) current_user()['id'] || (!empty($sale['waiter_id']) && (int) $sale['waiter_id'] === (int) current_user()['id']);
if (user_role() !== 'manager' && !$isOwnerOrWaiter) {
    http_response_code(403); die('Access denied.');
}

$items = $pdo->prepare('SELECT * FROM sale_items WHERE sale_id = ?');
$items->execute([$sale['id']]);
$items = $items->fetchAll();

$remainingPoints = null;
if (!empty($sale['customer_id'])) {
    $remainingPoints = (int) $pdo->query('SELECT loyalty_points FROM customers WHERE id = ' . (int) $sale['customer_id'])->fetchColumn();
}

$set = settings();
$width = ($set['receipt_width'] ?? '80') === '58' ? '58' : '80';
$rName = $set['receipt_name'] ?: ($set['company_name'] ?? 'Muratina Café');
?>
<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Receipt <?= e($sale['receipt_no']) ?></title>
<style>
/* Thermal-printer layout — bold and high-contrast, width from settings */
@page { size: <?= $width ?>mm auto; margin: 0; }
* { box-sizing: border-box; }
body { font-family: 'Courier New', 'Consolas', monospace; font-size: <?= $width === '58' ? '12' : '13' ?>px; font-weight: 700;
       width: <?= $width ?>mm; margin: 0 auto; padding: 4mm; color: #000; line-height: 1.5; }
h2 { text-align: center; margin: .2rem 0; font-size: 19px; font-weight: 800; letter-spacing: .5px; }
.c { text-align: center; }
.line { border-top: 2px dashed #000; margin: .45rem 0; }
table { width: 100%; border-collapse: collapse; }
td { padding: 2px 0; font-weight: 700; vertical-align: top; }
.r { text-align: right; }
.tot { font-weight: 800; font-size: 1.25em; }
.tot td { border-top: 2px solid #000; border-bottom: 2px solid #000; padding: 4px 0; }
.big { font-size: <?= $width === '58' ? '13' : '15' ?>px; }
</style></head><body onload="window.print()">
<?php if (($set['receipt_show_logo'] ?? 1)): ?><h2><?= e($rName) ?></h2><?php endif; ?>
<?php if (($set['receipt_show_phone'] ?? 1)): ?>
<div class="c"><?= e($set['address'] ?? '') ?></div>
<div class="c"><?= e($set['phone'] ?? '') ?></div>
<?php if (!empty($set['email'])): ?><div class="c"><?= e($set['email']) ?></div><?php endif; ?>
<?php endif; ?>
<?php if (($set['receipt_show_kra'] ?? 1) && !empty($set['kra_pin'])): ?><div class="c">PIN: <?= e($set['kra_pin']) ?></div><?php endif; ?>
<?php if (!empty($set['receipt_header_note'])): ?><div class="c"><?= e($set['receipt_header_note']) ?></div><?php endif; ?>
<div class="line"></div>
<table>
<tr><td>Receipt</td><td class="r"><?= e($sale['receipt_no']) ?></td></tr>
<tr><td>Date</td><td class="r"><?= e(date('d M Y H:i', strtotime($sale['created_at']))) ?></td></tr>
<?php if (($set['receipt_show_table'] ?? 1) && !empty($sale['table_name'])): ?><tr><td>Table</td><td class="r"><?= e($sale['table_name']) ?></td></tr><?php endif; ?>
<?php if (($set['receipt_show_served'] ?? 1)): ?>
<?php if (!empty($sale['waiter_name'])): ?>
<tr><td>Served by</td><td class="r"><?= e($sale['waiter_name']) ?> (Waiter)</td></tr>
<tr><td>Cashier</td><td class="r"><?= e($sale['cashier'] ?? '—') ?></td></tr>
<?php else: ?>
<tr><td>Served by</td><td class="r"><?= e($sale['cashier'] ?? '—') ?><?= $sale['served_role'] ? ' (' . e(ucfirst($sale['served_role'])) . ')' : '' ?></td></tr>
<?php endif; ?>
<?php endif; ?>
<?php if (($set['receipt_show_customer'] ?? 1)): ?><tr><td>Customer</td><td class="r"><?= e($sale['customer'] ?? 'Walk-in') ?></td></tr><?php endif; ?>
</table><div class="line"></div>
<table class="big">
<?php foreach ($items as $it): ?>
<tr><td><?= e($it['product_name']) ?> x<?= (int) $it['qty'] ?></td><td class="r"><?= money($it['line_total']) ?></td></tr>
<?php endforeach; ?>
</table><div class="line"></div>
<table>
<tr><td>Subtotal</td><td class="r"><?= money($sale['subtotal']) ?></td></tr>
<?php 
$pointsRedeemed = (int) ($sale['points_redeemed'] ?? 0);
$manualDiscount = (float) $sale['discount'] - $pointsRedeemed;
?>
<?php if ($manualDiscount > 0): ?><tr><td>Discount</td><td class="r">-<?= money($manualDiscount) ?></td></tr><?php endif; ?>
<?php if ($pointsRedeemed > 0): ?><tr><td>Points Redeemed</td><td class="r">-<?= money($pointsRedeemed) ?> (<?= $pointsRedeemed ?> pts)</td></tr><?php endif; ?>
<?php if (($set['receipt_show_tax'] ?? 1) && (float) $sale['tax'] > 0): ?><tr><td>VAT incl. (<?= e($set['tax_rate'] ?? 16) ?>%)</td><td class="r"><?= money($sale['tax']) ?></td></tr><?php endif; ?>
<?php if (($sale['service_charge'] ?? 0) > 0): ?><tr><td>Service</td><td class="r"><?= money($sale['service_charge']) ?></td></tr><?php endif; ?>
<tr class="tot"><td>TOTAL</td><td class="r"><?= money($sale['total']) ?></td></tr>
<?php if (($set['receipt_show_payment_method'] ?? 1)): ?><tr><td>Paid via</td><td class="r"><?= e($sale['payment_method']) ?></td></tr><?php endif; ?>
</table><div class="line"></div>
<?php if (!empty($set['mpesa_paybill'])): ?>
<div class="c">PAY VIA M-PESA</div>
<div class="c">Paybill / Till</div>
<div class="c" style="font-weight:800;font-size:<?= (int) ($set['mpesa_number_size'] ?? 22) ?>px"><?= e($set['mpesa_paybill']) ?></div>
<?php if (!empty($set['mpesa_account'])): ?><div class="c">Acc: <?= e($set['mpesa_account']) ?></div><?php endif; ?>
<div class="line"></div>
<?php endif; ?>
<div class="c"><?= e($set['receipt_footer'] ?? 'Thank you!') ?></div>
<?php if ($remainingPoints !== null): ?>
<div class="c" style="font-size:0.85em;margin-top:.25rem">Loyalty Balance: <?= $remainingPoints ?> pts</div>
<?php endif; ?>
<div class="c">&nbsp;</div>
<div class="c">* * *</div>
</body></html>
