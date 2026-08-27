<?php
require_once __DIR__ . '/includes/auth.php';
require_permission('inventory');

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $pid  = (int) $_POST['product_id'];
    $qty  = (int) $_POST['qty'];
    $type = $_POST['type'] === 'out' ? 'out' : 'in';
    $reason = trim($_POST['reason'] ?? '');

    if ($pid && $qty > 0) {
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT stock_qty FROM products WHERE id = ? AND is_active = 1 FOR UPDATE');
            $lock->execute([$pid]);
            $currentStock = $lock->fetchColumn();
            if ($currentStock === false) {
                throw new RuntimeException('Product not found.');
            }
            if ($type === 'out' && $qty > (int) $currentStock) {
                throw new RuntimeException('Cannot remove more stock than is available.');
            }
            if ($type === 'in') {
                $pdo->prepare('UPDATE products SET stock_qty = stock_qty + ? WHERE id = ?')->execute([$qty, $pid]);
            } else {
                $pdo->prepare('UPDATE products SET stock_qty = stock_qty - ? WHERE id = ?')->execute([$qty, $pid]);
            }
            $pdo->prepare('INSERT INTO stock_movements (product_id, type, qty, reason, user_id) VALUES (?,?,?,?,?)')
                ->execute([$pid, $type, $qty, $reason ?: ($type === 'in' ? 'Stock In' : 'Stock Out'), current_user()['id']]);
            $pdo->commit();
            audit('stock_' . $type, "Product #$pid qty $qty");
            flash('Stock ' . ($type === 'in' ? 'added' : 'removed') . ' successfully.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash($e instanceof RuntimeException ? $e->getMessage() : 'Failed to update stock.', 'error');
        }
    }
    redirect('inventory.php');
}

$products = $pdo->query('SELECT id, name, stock_qty, low_stock FROM products WHERE is_active=1 ORDER BY name')->fetchAll();
$lowStock = $pdo->query('SELECT p.id, p.name, p.stock_qty, p.low_stock, s.name sname, s.email semail FROM products p LEFT JOIN suppliers s ON s.id = p.supplier_id WHERE p.stock_qty <= p.low_stock AND p.is_active=1 ORDER BY p.stock_qty')->fetchAll();
$movements = $pdo->query(
    'SELECT m.*, p.name pname, u.full_name uname FROM stock_movements m
     LEFT JOIN products p ON p.id = m.product_id
     LEFT JOIN users u ON u.id = m.user_id
     ORDER BY m.id DESC LIMIT 40'
)->fetchAll();

$pageTitle = 'Inventory';
$activeNav = 'inventory';
require __DIR__ . '/includes/header.php';
?>
<div class="row g-3">
    <div class="col-lg-4">
        <div class="card mb-3"><div class="card-body">
            <h3 class="section-title"><i class="fa-solid fa-arrows-rotate"></i> Stock Adjustment</h3>
            <form method="post"><?= csrf_field() ?>
                <label class="form-label">Product</label>
                <select name="product_id" class="form-select mb-2" required>
                    <option value="">Select product…</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= $p['id'] ?>"><?= e($p['name']) ?> (<?= (int) $p['stock_qty'] ?>)</option>
                    <?php endforeach; ?>
                </select>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label">Type</label>
                        <select name="type" class="form-select"><option value="in">Stock In</option><option value="out">Stock Out</option></select></div>
                    <div class="col-6"><label class="form-label">Quantity</label><input type="number" name="qty" min="1" class="form-control" required></div>
                </div>
                <label class="form-label">Reason / Reference</label>
                <input name="reason" class="form-control mb-3" placeholder="e.g. Purchase order, wastage…">
                <button class="btn btn-brand w-100"><i class="fa-solid fa-check"></i> Record Movement</button>
            </form>
        </div></div>

        <div class="card"><div class="card-body">
            <h3 class="section-title text-danger"><i class="fa-solid fa-triangle-exclamation"></i> Low Stock Alerts</h3>
            <?php if (!$lowStock): ?><p class="text-muted">All items are well stocked. 🎉</p><?php endif; ?>
            <?php foreach ($lowStock as $l): ?>
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                    <div>
                        <div style="font-weight:600"><?= e($l['name']) ?></div>
                        <small class="text-muted"><?= e($l['sname'] ?? 'No supplier') ?></small>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge-soft badge-low"><?= (int) $l['stock_qty'] ?> / <?= (int) $l['low_stock'] ?></span>
                        <?php if (!empty($l['semail'])): ?>
                            <button class="btn btn-sm btn-brand py-0 px-2" onclick="openRestock(<?= json_encode($l) ?>)" style="font-size:0.75rem;"><i class="fa-solid fa-paper-plane"></i> Restock</button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div></div>
    </div>

    <div class="col-lg-8">
        <div class="card table-card"><div class="card-body pb-0"><h3 class="section-title">Recent Stock Movements</h3></div>
        <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Date</th><th>Product</th><th>Type</th><th>Qty</th><th>Reason</th><th>By</th></tr></thead>
            <tbody>
            <?php foreach ($movements as $m): ?>
                <tr>
                    <td><small><?= e(date('d M H:i', strtotime($m['created_at']))) ?></small></td>
                    <td><?= e($m['pname'] ?? '—') ?></td>
                    <td><span class="badge-soft <?= $m['type'] === 'in' ? 'badge-ok' : 'badge-low' ?>">
                        <i class="fa-solid fa-arrow-<?= $m['type'] === 'in' ? 'down' : 'up' ?>"></i> <?= e(ucfirst($m['type'])) ?></span></td>
                    <td><?= (int) $m['qty'] ?></td>
                    <td><small><?= e($m['reason']) ?></small></td>
                    <td><small><?= e($m['uname'] ?? '—') ?></small></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$movements): ?><tr><td colspan="6" class="text-center text-muted py-4">No movements recorded.</td></tr><?php endif; ?>
            </tbody>
        </table>
        </div></div>
    </div>
</div>

<!-- Restock Email Composer Modal -->
<div class="modal fade" id="restockModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="restockForm">
      <?= csrf_field() ?>
      <input type="hidden" name="product_id" id="restockPid">
      <div class="modal-header">
        <h5 class="modal-title"><i class="fa-solid fa-paper-plane text-brand"></i> Email Purchase Order</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-12">
          <label class="form-label">Supplier Email</label>
          <input type="email" name="email" id="restockEmail" class="form-control" required readonly>
        </div>
        <div class="col-12">
          <label class="form-label">Subject</label>
          <input name="subject" id="restockSubject" class="form-control" required>
        </div>
        <div class="col-12">
          <label class="form-label">Message Body</label>
          <textarea name="message" id="restockMessage" class="form-control" rows="8" required></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-brand" id="sendPOBtn">Send Order</button>
      </div>
    </form>
  </div>
</div>

<script>
let restockModal = null;
function openRestock(item) {
    if (!restockModal) restockModal = new bootstrap.Modal('#restockModal');
    document.getElementById('restockPid').value = item.id;
    document.getElementById('restockEmail').value = item.semail;
    document.getElementById('restockSubject').value = `Purchase Order - ${item.name}`;
    
    const companyName = "<?= e(settings()['company_name'] ?? 'Muratina Café') ?>";
    const standardRestock = 50; 
    const msg = `Dear ${item.sname || 'Supplier'},\n\nWe would like to place an order for ${item.name}.\nOur current stock is at ${item.stock_qty} units, which is below our low stock alert of ${item.low_stock} units.\n\nPlease supply a standard restock order of ${standardRestock} units to our store.\n\nBest regards,\n${companyName} Management`;
    
    document.getElementById('restockMessage').value = msg;
    restockModal.show();
}

document.getElementById('restockForm').addEventListener('submit', e => {
    e.preventDefault();
    const btn = document.getElementById('sendPOBtn');
    const originalText = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Sending...';

    const formData = new FormData(e.target);
    fetch("<?= BASE_URL ?>/api/send_restock.php", {
        method: 'POST',
        headers: { 'X-CSRF-Token': "<?= csrf_token() ?>" },
        body: formData
    })
    .then(r => r.json())
    .then(res => {
        btn.disabled = false;
        btn.textContent = originalText;
        if (res.ok) {
            alert(res.message);
            restockModal.hide();
        } else {
            alert(res.error || 'Failed to send restock email.');
        }
    })
    .catch(err => {
        btn.disabled = false;
        btn.textContent = originalText;
        alert('Network error occurred.');
    });
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
