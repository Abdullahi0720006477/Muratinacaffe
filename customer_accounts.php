<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/accounts.php';
require_permission('customer_accounts');

$pdo = db();
$canPay = can('account_payment');

$search = trim($_GET['q'] ?? '');

// ---- List of account (weekly/monthly) customers with rolled-up figures ----
$sql = "
    SELECT c.id, c.name, c.phone, c.account_type,
           COALESCE(co.credit_total, 0)  AS credit_total,
           COALESCE(co.orders_count, 0)  AS orders_count,
           COALESCE(co.outstanding, 0)   AS outstanding,
           COALESCE(ap.paid_total, 0)    AS paid_total,
           ap.last_payment
    FROM customers c
    LEFT JOIN (
        SELECT customer_id,
               SUM(total)               AS credit_total,
               COUNT(*)                 AS orders_count,
               SUM(total - amount_paid) AS outstanding_all,
               SUM(CASE WHEN status <> 'paid' THEN total - amount_paid ELSE 0 END) AS outstanding
        FROM credit_orders GROUP BY customer_id
    ) co ON co.customer_id = c.id
    LEFT JOIN (
        SELECT customer_id, SUM(amount) AS paid_total, MAX(created_at) AS last_payment
        FROM account_payments GROUP BY customer_id
    ) ap ON ap.customer_id = c.id
    WHERE c.account_type IN ('weekly','monthly')";
$params = [];
if ($search !== '') {
    $sql .= ' AND (c.name LIKE ? OR c.phone LIKE ?)';
    $params = ["%$search%", "%$search%"];
}
$sql .= ' ORDER BY outstanding DESC, c.name';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$accounts = $stmt->fetchAll();

// Totals for the summary cards (all account customers, ignoring search filter).
$grand = $pdo->query("
    SELECT
      COALESCE(SUM(CASE WHEN c.account_type='weekly'  THEN x.outstanding ELSE 0 END),0) AS weekly_out,
      COALESCE(SUM(CASE WHEN c.account_type='monthly' THEN x.outstanding ELSE 0 END),0) AS monthly_out,
      COALESCE(SUM(x.outstanding),0) AS total_out
    FROM customers c
    JOIN (
      SELECT customer_id, SUM(CASE WHEN status <> 'paid' THEN total - amount_paid ELSE 0 END) AS outstanding
      FROM credit_orders GROUP BY customer_id
    ) x ON x.customer_id = c.id
    WHERE c.account_type IN ('weekly','monthly')
")->fetch();

// ---- Selected customer detail ----
$selId = (int) ($_GET['id'] ?? 0);
$selCustomer = null;
$orders = [];
$payments = [];
$summary = null;
if ($selId) {
    $cs = $pdo->prepare('SELECT * FROM customers WHERE id = ?');
    $cs->execute([$selId]);
    $selCustomer = $cs->fetch();

    if ($selCustomer) {
        $summary = account_summary($pdo, $selId, $selCustomer['account_type']);

        $os = $pdo->prepare('SELECT * FROM credit_orders WHERE customer_id = ? ORDER BY created_at DESC, id DESC');
        $os->execute([$selId]);
        $orders = $os->fetchAll();

        // Attach items to each order.
        $itemStmt = $pdo->prepare('SELECT product_name, qty, price, line_total FROM credit_order_items WHERE credit_order_id = ?');
        foreach ($orders as &$o) {
            $itemStmt->execute([$o['id']]);
            $o['items'] = $itemStmt->fetchAll();
        }
        unset($o);

        $ps = $pdo->prepare(
            'SELECT ap.*, u.full_name AS staff FROM account_payments ap
             LEFT JOIN users u ON u.id = ap.user_id
             WHERE ap.customer_id = ? ORDER BY ap.created_at DESC, ap.id DESC'
        );
        $ps->execute([$selId]);
        $payments = $ps->fetchAll();
    }
}

$statusBadge = function (string $s): string {
    return match ($s) {
        'paid'    => '<span class="badge bg-success">Paid</span>',
        'partial' => '<span class="badge bg-warning text-dark">Partial</span>',
        default   => '<span class="badge bg-danger">Unpaid</span>',
    };
};

$pageTitle = 'Customer Accounts';
$activeNav = 'customer_accounts';
require __DIR__ . '/includes/header.php';
?>
<script>window.CSRF = "<?= csrf_token() ?>";</script>

<!-- Outstanding credit summary (kept separate from Today's Sales) -->
<div class="kpi-grid mb-3">
    <div class="kpi"><div class="kpi-icon bg-c5"><i class="fa-solid fa-hand-holding-dollar"></i></div>
        <div class="kpi-value"><?= money($grand['total_out']) ?></div><div class="kpi-label">Outstanding Customer Credit</div></div>
    <div class="kpi"><div class="kpi-icon bg-c2"><i class="fa-solid fa-calendar-week"></i></div>
        <div class="kpi-value"><?= money($grand['weekly_out']) ?></div><div class="kpi-label">Weekly Accounts Outstanding</div></div>
    <div class="kpi"><div class="kpi-icon bg-c3"><i class="fa-solid fa-calendar-days"></i></div>
        <div class="kpi-value"><?= money($grand['monthly_out']) ?></div><div class="kpi-label">Monthly Accounts Outstanding</div></div>
</div>
<p class="text-muted small mb-3"><i class="fa-solid fa-circle-info"></i> These credit balances are <strong>not</strong> included in Today's Sales. Only actual payments received are counted as revenue.</p>

<div class="row g-3">
    <!-- Accounts list -->
    <div class="col-lg-<?= $selCustomer ? 6 : 12 ?>">
        <div class="card table-card">
            <div class="card-body pb-0">
                <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                    <h3 class="section-title mb-0">Weekly &amp; Monthly Accounts</h3>
                    <form class="d-flex gap-2" method="get">
                        <?php if ($selId): ?><input type="hidden" name="id" value="<?= $selId ?>"><?php endif; ?>
                        <input type="text" name="q" class="form-control form-control-sm" placeholder="Search name / phone" value="<?= e($search) ?>">
                        <button class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-magnifying-glass"></i></button>
                    </form>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr>
                        <th>Customer</th><th>Plan</th><th class="text-end">Outstanding</th>
                        <th class="text-end">Credit Purchases</th><th class="text-end">Paid</th><th>Last Payment</th><th></th>
                    </tr></thead>
                    <tbody>
                    <?php if (!$accounts): ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">No weekly or monthly account customers yet. Set a customer's <strong>Account Type</strong> on the Customers page.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($accounts as $a): ?>
                        <tr class="<?= $selId === (int)$a['id'] ? 'table-active' : '' ?>">
                            <td><strong><?= e($a['name']) ?></strong><br><small class="text-muted"><?= e($a['phone'] ?: '—') ?></small></td>
                            <td><span class="badge-soft <?= $a['account_type'] === 'weekly' ? 'badge-warn' : 'badge-ok' ?>"><?= ucfirst($a['account_type']) ?></span></td>
                            <td class="text-end fw-bold <?= $a['outstanding'] > 0 ? 'text-danger' : 'text-success' ?>"><?= money($a['outstanding']) ?></td>
                            <td class="text-end"><?= money($a['credit_total']) ?></td>
                            <td class="text-end"><?= money($a['paid_total']) ?></td>
                            <td><small><?= $a['last_payment'] ? e(date('d M Y', strtotime($a['last_payment']))) : '—' ?></small></td>
                            <td class="text-end"><a class="btn btn-sm btn-brand" href="?id=<?= $a['id'] ?>"><i class="fa-solid fa-folder-open"></i> Open</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php if ($selCustomer): ?>
    <!-- Selected account detail -->
    <div class="col-lg-6">
        <div class="card mb-3"><div class="card-body">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                <div>
                    <h3 class="section-title mb-1"><?= e($selCustomer['name']) ?>
                        <span class="badge-soft <?= $selCustomer['account_type'] === 'weekly' ? 'badge-warn' : 'badge-ok' ?>"><?= ucfirst($selCustomer['account_type']) ?> Plan</span>
                    </h3>
                    <div class="text-muted small"><i class="fa-solid fa-phone"></i> <?= e($selCustomer['phone'] ?: '—') ?></div>
                </div>
                <a class="btn btn-sm btn-outline-secondary" href="customer_accounts.php"><i class="fa-solid fa-xmark"></i> Close</a>
            </div>

            <div class="row g-2 mt-2 text-center">
                <div class="col-6 col-md-3"><div class="p-2 rounded bg-body-tertiary"><div class="fw-bold text-danger"><?= money($summary['outstanding']) ?></div><small class="text-muted">Outstanding</small></div></div>
                <div class="col-6 col-md-3"><div class="p-2 rounded bg-body-tertiary"><div class="fw-bold"><?= money($summary['credit_total']) ?></div><small class="text-muted">Credit Purchases</small></div></div>
                <div class="col-6 col-md-3"><div class="p-2 rounded bg-body-tertiary"><div class="fw-bold text-success"><?= money($summary['paid_total']) ?></div><small class="text-muted">Total Paid</small></div></div>
                <div class="col-6 col-md-3"><div class="p-2 rounded bg-body-tertiary"><div class="fw-bold"><?= $summary['next_payment_date'] ? e(date('d M Y', strtotime($summary['next_payment_date']))) : '—' ?></div><small class="text-muted">Next Payment</small></div></div>
            </div>

            <?php if ($canPay): ?>
            <button class="btn btn-success w-100 mt-3 fw-bold py-2" id="btnAddPayment"
                    <?= $summary['outstanding'] > 0 ? '' : 'disabled' ?>
                    onclick="AccountPay.open(<?= (int)$selCustomer['id'] ?>, <?= json_encode($selCustomer['name']) ?>, <?= (float)$summary['outstanding'] ?>)">
                <i class="fa-solid fa-money-bill-wave me-1"></i> ADD PAYMENT
            </button>
            <?php endif; ?>
        </div></div>

        <!-- Credit orders -->
        <div class="card mb-3"><div class="card-body">
            <h3 class="section-title">Credit Orders</h3>
            <?php if (!$orders): ?><p class="text-muted mb-0">No credit orders on this account.</p><?php endif; ?>
            <?php foreach ($orders as $o): ?>
                <div class="border rounded p-2 mb-2">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-1">
                        <div>
                            <strong>#<?= e($o['order_no']) ?></strong>
                            <?= $statusBadge($o['status']) ?>
                            <br><small class="text-muted">
                                <?= e(date('d M Y H:i', strtotime($o['created_at']))) ?>
                                <?= $o['table_name'] ? ' · Table ' . e($o['table_name']) : '' ?>
                            </small>
                        </div>
                        <div class="text-end">
                            <div class="fw-bold"><?= money($o['total']) ?></div>
                            <?php if ((float)$o['amount_paid'] > 0): ?>
                                <small class="text-muted">Paid <?= money($o['amount_paid']) ?> · Bal <?= money($o['total'] - $o['amount_paid']) ?></small>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if (!empty($o['items'])): ?>
                        <div class="mt-1 small text-muted">
                            <?php foreach ($o['items'] as $it): ?>
                                <span class="me-2"><?= (int)$it['qty'] ?>× <?= e($it['product_name']) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div></div>

        <!-- Payment history -->
        <div class="card"><div class="card-body">
            <h3 class="section-title">Payment History</h3>
            <?php if (!$payments): ?><p class="text-muted mb-0">No payments recorded yet.</p><?php endif; ?>
            <?php foreach ($payments as $pm): ?>
                <div class="d-flex justify-content-between border-bottom py-2">
                    <div>
                        <strong class="text-success"><?= money($pm['amount']) ?></strong>
                        <span class="badge-soft badge-warn ms-1"><?= e($pm['payment_method']) ?></span>
                        <br><small class="text-muted">
                            <?= e(date('d M Y H:i', strtotime($pm['created_at']))) ?> ·
                            Bal <?= money($pm['previous_balance']) ?> → <?= money($pm['remaining_balance']) ?>
                            · Received by <?= e($pm['staff'] ?? '—') ?>
                        </small>
                    </div>
                </div>
            <?php endforeach; ?>
        </div></div>
    </div>
    <?php endif; ?>
</div>

<?php if ($canPay): ?>
<!-- Add Payment modal -->
<div class="modal fade" id="payModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="fa-solid fa-money-bill-wave me-1"></i> Add Payment — <span id="payCustName"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="d-flex justify-content-between p-2 rounded bg-body-tertiary mb-3">
            <span class="text-muted">Outstanding Balance</span>
            <strong class="text-danger" id="payOutstanding">—</strong>
        </div>
        <label class="form-label">Amount Paid *</label>
        <div class="input-group mb-2">
            <span class="input-group-text"><?= e(currency()) ?></span>
            <input type="number" id="payAmount" class="form-control text-end" min="0" step="0.01" placeholder="0.00">
        </div>
        <div class="d-flex gap-2 mb-3">
            <button type="button" class="btn btn-sm btn-outline-secondary flex-fill" onclick="AccountPay.payFull()">Pay Full Balance</button>
        </div>
        <label class="form-label">Payment Method *</label>
        <div class="pay-grid mb-3" id="payMethods">
            <div class="pay-opt active" data-pay="Cash"><i class="fa-solid fa-money-bill"></i> Cash</div>
            <div class="pay-opt" data-pay="M-Pesa"><i class="fa-solid fa-mobile-screen"></i> M-Pesa</div>
            <div class="pay-opt" data-pay="Card"><i class="fa-solid fa-credit-card"></i> Card</div>
        </div>
        <label class="form-label">Note (optional)</label>
        <input type="text" id="payNote" class="form-control" placeholder="Reference / remarks">
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-success fw-bold" id="payConfirmBtn" onclick="AccountPay.submit()">
            <i class="fa-solid fa-check me-1"></i> Record Payment
        </button>
      </div>
    </div>
  </div>
</div>

<script>
const AccountPay = {
    modal: null,
    customerId: null,
    outstanding: 0,
    method: 'Cash',

    ensureModal() {
        if (!this.modal) this.modal = new bootstrap.Modal('#payModal');
        return this.modal;
    },

    open(customerId, name, outstanding) {
        this.customerId = customerId;
        this.outstanding = parseFloat(outstanding) || 0;
        this.method = 'Cash';
        document.getElementById('payCustName').textContent = name;
        document.getElementById('payOutstanding').textContent = fmtMoney(this.outstanding);
        document.getElementById('payAmount').value = '';
        document.getElementById('payNote').value = '';
        document.querySelectorAll('#payMethods .pay-opt').forEach(o =>
            o.classList.toggle('active', o.dataset.pay === 'Cash'));
        this.ensureModal().show();
    },

    payFull() {
        document.getElementById('payAmount').value = this.outstanding.toFixed(2);
    },

    submit() {
        const amount = parseFloat(document.getElementById('payAmount').value) || 0;
        if (amount <= 0) { alert('Enter a payment amount greater than zero.'); return; }
        if (amount > this.outstanding + 0.001) {
            alert('Payment cannot exceed the outstanding balance of ' + fmtMoney(this.outstanding) + '.');
            return;
        }
        const btn = document.getElementById('payConfirmBtn');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving…';

        postJSON(BASE_URL + '/api/account_payment.php', {
            customer_id: this.customerId,
            amount: amount,
            payment_method: this.method,
            note: document.getElementById('payNote').value
        }).then(res => {
            if (res.ok) {
                alert('Payment recorded. Remaining balance: ' + fmtMoney(res.remaining_balance));
                location.reload();
            } else {
                alert(res.error || 'Payment failed.');
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-check me-1"></i> Record Payment';
            }
        }).catch(err => {
            alert('Error: ' + (err.message || 'Could not record payment.'));
            btn.disabled = false;
            btn.innerHTML = '<i class="fa-solid fa-check me-1"></i> Record Payment';
        });
    }
};

// Payment-method selector
document.addEventListener('click', (e) => {
    const opt = e.target.closest('#payMethods .pay-opt');
    if (!opt) return;
    document.querySelectorAll('#payMethods .pay-opt').forEach(o => o.classList.remove('active'));
    opt.classList.add('active');
    AccountPay.method = opt.dataset.pay;
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
