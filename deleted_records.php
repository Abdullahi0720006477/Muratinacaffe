<?php
/**
 * Deleted Records — audit trail of deleted orders.
 *
 * Read-only review for managers/supervisors. Records here are written when an
 * order is deleted (see orders.php) and are intentionally kept even though the
 * original order no longer exists, so the deletion history is never lost.
 */
require_once __DIR__ . '/includes/auth.php';
require_permission('deleted_records');

$pdo = db();

$records = $pdo->query(
    "SELECT * FROM deleted_records WHERE record_type = 'order' ORDER BY deleted_at DESC LIMIT 500"
)->fetchAll();

$totalDeleted = $pdo->query("SELECT COUNT(*) FROM deleted_records WHERE record_type = 'order'")->fetchColumn();
$totalAmount  = $pdo->query("SELECT COALESCE(SUM(original_amount),0) FROM deleted_records WHERE record_type = 'order'")->fetchColumn();

$pageTitle = 'Deleted Records';
$activeNav = 'deleted_records';
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <h3 class="section-title mb-0">Deleted Records</h3>
    <div class="d-flex gap-2">
        <span class="badge-soft badge-low"><i class="fa-solid fa-trash me-1"></i><?= number_format($totalDeleted) ?> deleted</span>
        <span class="badge-soft badge-warn"><?= money($totalAmount) ?> total</span>
    </div>
</div>

<div class="card table-card"><div class="table-responsive">
<table class="table align-middle mb-0">
    <thead><tr>
        <th>Receipt</th><th>Table</th><th>Customer</th><th class="text-end">Amount</th>
        <th>Deleted By</th><th>Role</th><th>Reason</th><th>Ordered</th><th>Deleted</th><th>Items</th>
    </tr></thead>
    <tbody>
    <?php foreach ($records as $i => $r): ?>
        <tr>
            <td><strong><?= e($r['receipt_no'] ?: '—') ?></strong></td>
            <td><?= e($r['table_number'] ?: '—') ?></td>
            <td><?= e($r['customer_name'] ?: 'Walk-in') ?></td>
            <td class="text-end fw-bold"><?= money($r['original_amount']) ?></td>
            <td><?= e($r['deleted_by_name']) ?></td>
            <td><span class="badge-soft badge-warn"><?= e(ucfirst($r['user_role'])) ?></span></td>
            <td><small><?= e($r['reason'] ?: '—') ?></small></td>
            <td><small><?= $r['original_created_at'] ? e(date('d M Y H:i', strtotime($r['original_created_at']))) : '—' ?></small></td>
            <td><small><?= e(date('d M Y H:i', strtotime($r['deleted_at']))) ?></small></td>
            <td>
                <?php
                $items = json_decode($r['items_json'] ?? '', true);
                if (is_array($items) && $items):
                ?>
                    <button class="btn btn-sm btn-outline-secondary" type="button"
                            data-bs-toggle="collapse" data-bs-target="#items<?= $i ?>">
                        <?= count($items) ?> item(s)
                    </button>
                <?php else: ?>
                    <span class="text-muted">—</span>
                <?php endif; ?>
            </td>
        </tr>
        <?php if (is_array($items) && $items): ?>
        <tr class="collapse" id="items<?= $i ?>">
            <td colspan="10" class="bg-body-tertiary">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Product</th><th class="text-end">Qty</th><th class="text-end">Price</th><th class="text-end">Line Total</th></tr></thead>
                    <tbody>
                    <?php foreach ($items as $it): ?>
                        <tr>
                            <td><?= e($it['product_name'] ?? '—') ?></td>
                            <td class="text-end"><?= (int) ($it['qty'] ?? 0) ?></td>
                            <td class="text-end"><?= money($it['price'] ?? 0) ?></td>
                            <td class="text-end"><?= money($it['line_total'] ?? 0) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </td>
        </tr>
        <?php endif; ?>
    <?php endforeach; ?>
    <?php if (!$records): ?>
        <tr><td colspan="10" class="text-center text-muted py-4">No deleted orders on record.</td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
