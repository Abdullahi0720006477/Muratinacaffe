<?php
/**
 * Orders — completed POS sales (receipts).
 *
 * Managers/supervisors see every order; other permitted roles (cashier) see
 * only their own. Deleting an order is a separate, password-protected action
 * available only to users who hold the 'order_delete' permission. A successful
 * deletion is recorded in deleted_records BEFORE the sale row is removed, so the
 * audit trail always survives the order it describes.
 */
require_once __DIR__ . '/includes/auth.php';
require_permission('orders');

$pdo       = db();
$me        = current_user();
$canDelete = can('order_delete');

// Managers/supervisors review every order; anyone else is scoped to their own.
$seeAll     = can('order_delete') || user_role() === 'manager';
$ownFilter  = $seeAll ? '' : ' AND s.user_id = ' . (int) $me['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    if (($_POST['action'] ?? '') === 'delete_order') {
        // Backend permission gate — never rely on the button being hidden.
        if (!$canDelete) {
            http_response_code(403);
            flash('You do not have permission to delete orders.', 'error');
            redirect('orders.php');
        }

        $id       = (int) ($_POST['id'] ?? 0);
        $password = (string) ($_POST['password'] ?? '');
        $reason   = trim((string) ($_POST['reason'] ?? '')) ?: null;

        // Verify the password. The manager configures a dedicated "Order Deletion
        // Password" in Settings; when set, it is the only accepted password. If it
        // has not been configured yet, we fall back to the acting user's own
        // account password so the feature still works out of the box. Either way
        // the check is stored-hash + password_verify — never plain text.
        $deleteHash = settings()['order_delete_password_hash'] ?? null;
        if (!empty($deleteHash)) {
            $ok = $password !== '' && password_verify($password, $deleteHash);
        } else {
            $hash = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
            $hash->execute([(int) $me['id']]);
            $stored = $hash->fetchColumn();
            $ok = $stored && $password !== '' && password_verify($password, $stored);
        }

        if (!$ok) {
            audit('order_delete_denied', 'Wrong password for sale #' . $id);
            flash('Incorrect password. Order was not deleted.', 'error');
            redirect('orders.php');
        }

        // Load the order (real sales only, not account-payment entries).
        $q = $pdo->prepare(
            "SELECT s.*, c.name AS customer_name
             FROM sales s LEFT JOIN customers c ON c.id = s.customer_id
             WHERE s.id = ? AND s.entry_type = 'sale' LIMIT 1"
        );
        $q->execute([$id]);
        $sale = $q->fetch();

        if (!$sale) {
            flash('Order not found or already removed.', 'error');
            redirect('orders.php');
        }

        // Snapshot the line items so the audit record is self-contained.
        $itemsStmt = $pdo->prepare(
            'SELECT product_name, qty, price, line_total FROM sale_items WHERE sale_id = ?'
        );
        $itemsStmt->execute([$id]);
        $items = $itemsStmt->fetchAll();

        try {
            $pdo->beginTransaction();

            $pdo->prepare(
                "INSERT INTO deleted_records
                    (record_type, original_id, receipt_no, table_number, customer_name,
                     original_amount, items_json, deleted_by, deleted_by_name, user_role,
                     reason, original_created_at)
                 VALUES ('order', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([
                (int) $sale['id'],
                $sale['receipt_no'],
                $sale['table_name'],
                $sale['customer_name'],
                $sale['total'],
                json_encode($items, JSON_UNESCAPED_UNICODE),
                (int) $me['id'],
                $me['full_name'],
                user_role(),
                $reason,
                $sale['created_at'],
            ]);

            // sale_items are removed automatically via ON DELETE CASCADE.
            $pdo->prepare('DELETE FROM sales WHERE id = ?')->execute([$id]);

            $pdo->commit();
            audit('order_deleted', 'Sale ' . $sale['receipt_no'] . ' (' . money($sale['total']) . ')'
                . ($reason ? ' — ' . $reason : ''));
            flash('Order ' . $sale['receipt_no'] . ' deleted and recorded in Deleted Records.');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('Could not delete the order. Please try again.', 'error');
        }
        redirect('orders.php');
    }

    redirect('orders.php');
}

// ---- Listing ----
$search = trim($_GET['q'] ?? '');
$params = [];
$where  = "s.entry_type = 'sale'" . $ownFilter;
if ($search !== '') {
    $where .= ' AND (s.receipt_no LIKE ? OR c.name LIKE ? OR s.table_name LIKE ?)';
    $like   = '%' . $search . '%';
    $params = [$like, $like, $like];
}

$sql = "SELECT s.id, s.receipt_no, s.table_name, s.total, s.payment_method, s.created_at,
               c.name AS customer_name, u.full_name AS cashier
        FROM sales s
        LEFT JOIN customers c ON c.id = s.customer_id
        LEFT JOIN users u ON u.id = s.user_id
        WHERE $where
        ORDER BY s.id DESC
        LIMIT 300";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$pageTitle = 'Orders';
$activeNav = 'orders';
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <h3 class="section-title mb-0">Orders</h3>
    <form class="d-flex" method="get" role="search">
        <input type="search" name="q" class="form-control form-control-sm me-2" style="min-width:220px"
               placeholder="Receipt, customer or table…" value="<?= e($search) ?>">
        <button class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-magnifying-glass"></i></button>
    </form>
</div>

<div class="card table-card"><div class="table-responsive">
<table class="table align-middle mb-0">
    <thead><tr>
        <th>Receipt</th><th>Date / Time</th><th>Table</th><th>Customer</th><th>Cashier</th>
        <th>Method</th><th class="text-end">Total</th><?php if ($canDelete): ?><th></th><?php endif; ?>
    </tr></thead>
    <tbody>
    <?php foreach ($orders as $o): ?>
        <tr>
            <td><a href="<?= BASE_URL ?>/receipt.php?no=<?= e($o['receipt_no']) ?>"><?= e($o['receipt_no']) ?></a></td>
            <td><small><?= e(date('d M Y H:i', strtotime($o['created_at']))) ?></small></td>
            <td><?= e($o['table_name'] ?: '—') ?></td>
            <td><?= e($o['customer_name'] ?: 'Walk-in') ?></td>
            <td><?= e($o['cashier'] ?: '—') ?></td>
            <td><span class="badge-soft badge-warn"><?= e($o['payment_method']) ?></span></td>
            <td class="text-end fw-bold"><?= money($o['total']) ?></td>
            <?php if ($canDelete): ?>
            <td class="text-end">
                <button class="btn btn-sm btn-outline-danger"
                        onclick='askDelete(<?= (int) $o['id'] ?>, <?= json_encode($o['receipt_no']) ?>, <?= json_encode(money($o['total'])) ?>)'>
                    <i class="fa-solid fa-trash"></i>
                </button>
            </td>
            <?php endif; ?>
        </tr>
    <?php endforeach; ?>
    <?php if (!$orders): ?>
        <tr><td colspan="<?= $canDelete ? 8 : 7 ?>" class="text-center text-muted py-4">No orders found.</td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div></div>

<?php if ($canDelete): ?>
<!-- Password-protected delete modal -->
<div class="modal fade" id="delOrderModal" tabindex="-1"><div class="modal-dialog">
    <form class="modal-content" method="post" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete_order">
        <input type="hidden" name="id" id="delId">
        <div class="modal-header">
            <h5 class="modal-title text-danger"><i class="fa-solid fa-triangle-exclamation me-2"></i>Delete Order</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <p class="mb-1">Order: <strong id="delReceipt"></strong></p>
            <p class="mb-3">Amount: <strong id="delAmount"></strong></p>
            <label class="form-label">Reason <span class="text-muted">(optional)</span></label>
            <input type="text" name="reason" class="form-control mb-3" maxlength="255" placeholder="e.g. duplicate order, test sale">
            <label class="form-label">Order deletion password *</label>
            <input type="password" name="password" id="delPass" class="form-control" required autocomplete="off">
            <small class="text-muted">Enter the manager's order-deletion password. The order is only deleted if it is correct, and it will be saved in Deleted Records.</small>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button class="btn btn-danger"><i class="fa-solid fa-trash me-1"></i>Confirm Delete</button>
        </div>
    </form>
</div></div>

<script>
let delOrderModal = null;
function askDelete(id, receipt, amount) {
    if (!delOrderModal) delOrderModal = new bootstrap.Modal('#delOrderModal');
    document.getElementById('delId').value = id;
    document.getElementById('delReceipt').textContent = '#' + receipt;
    document.getElementById('delAmount').textContent = amount;
    const pass = document.getElementById('delPass');
    pass.value = '';
    delOrderModal.show();
    setTimeout(() => pass.focus(), 300);
}
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
