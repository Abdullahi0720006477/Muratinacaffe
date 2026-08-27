<?php
require_once __DIR__ . '/includes/auth.php';
require_permission('dashboard');

$pdo = db();
$role = user_role();

// Cashiers and waiters see a slim, sales-focused dashboard scoped to themselves.
$ownFilter = in_array($role, ['cashier', 'waiter'], true)
    ? ' AND user_id = ' . (int) current_user()['id'] : '';
$ownSalesFilter = in_array($role, ['cashier', 'waiter'], true)
    ? ' AND s.user_id = ' . (int) current_user()['id'] : '';

$todaySales   = $pdo->query("SELECT COALESCE(SUM(total),0) FROM sales WHERE DATE(created_at)=CURDATE()$ownFilter")->fetchColumn();
$monthSales   = $pdo->query("SELECT COALESCE(SUM(total),0) FROM sales WHERE MONTH(created_at)=MONTH(CURDATE()) AND YEAR(created_at)=YEAR(CURDATE())$ownFilter")->fetchColumn();
$totalOrders  = $pdo->query("SELECT COUNT(*) FROM sales WHERE 1$ownFilter")->fetchColumn();
$totalProducts = $pdo->query("SELECT COUNT(*) FROM products WHERE is_active=1")->fetchColumn();
$lowStock     = $pdo->query("SELECT COUNT(*) FROM products WHERE stock_qty <= low_stock AND is_active=1")->fetchColumn();
$activeUsers  = $pdo->query("SELECT COUNT(*) FROM users WHERE is_active=1")->fetchColumn();
// Deleted-orders audit counter — shown only to users who can review the audit.
$deletedOrders = can('deleted_records')
    ? $pdo->query("SELECT COUNT(*) FROM deleted_records WHERE record_type='order'")->fetchColumn()
    : null;

// Profit & Loss (this month) — sensitive, so only for users who can see reports.
// Revenue & COGS come from sold line items (consistent with the Profit report);
// Net Profit then nets off this month's recorded expenses.
$pnl = null;
if (can('reports')) {
    $rc = $pdo->query(
        "SELECT COALESCE(SUM(si.line_total),0) revenue, COALESCE(SUM(si.cost*si.qty),0) cogs
         FROM sale_items si JOIN sales s ON s.id = si.sale_id
         WHERE s.entry_type='sale'
           AND MONTH(s.created_at)=MONTH(CURDATE()) AND YEAR(s.created_at)=YEAR(CURDATE())"
    )->fetch();
    $expenses = (float) $pdo->query(
        "SELECT COALESCE(SUM(amount),0) FROM expenses
         WHERE MONTH(date)=MONTH(CURDATE()) AND YEAR(date)=YEAR(CURDATE())"
    )->fetchColumn();
    $revenue = (float) $rc['revenue'];
    $cogs    = (float) $rc['cogs'];
    $gross   = $revenue - $cogs;
    $net     = $gross - $expenses;
    $margin  = $revenue > 0 ? ($net / $revenue * 100) : 0;
    $pnl = compact('revenue', 'cogs', 'gross', 'expenses', 'net', 'margin');
}

// Daily sales — last 7 days
$daily = $pdo->query(
    "SELECT DATE(created_at) d, SUM(total) t FROM sales
     WHERE created_at >= CURDATE() - INTERVAL 6 DAY $ownFilter
     GROUP BY DATE(created_at)"
)->fetchAll(PDO::FETCH_KEY_PAIR);
$dayLabels = []; $dayData = [];
for ($k = 6; $k >= 0; $k--) {
    $d = date('Y-m-d', strtotime("-$k day"));
    $dayLabels[] = date('D', strtotime($d));
    $dayData[]   = (float) ($daily[$d] ?? 0);
}

// Top products by revenue
$topProducts = $pdo->query(
    "SELECT si.product_name, SUM(si.line_total) rev FROM sale_items si
     JOIN sales s ON s.id = si.sale_id
     WHERE 1 $ownSalesFilter
     GROUP BY si.product_name ORDER BY rev DESC LIMIT 6"
)->fetchAll();

// Monthly revenue trend — last 6 months
$trend = $pdo->query(
    "SELECT DATE_FORMAT(s.created_at,'%Y-%m') m, SUM(s.total) t FROM sales s
     WHERE s.created_at >= CURDATE() - INTERVAL 5 MONTH $ownSalesFilter
     GROUP BY DATE_FORMAT(s.created_at,'%Y-%m')"
)->fetchAll(PDO::FETCH_KEY_PAIR);
$trendLabels = []; $trendData = [];
for ($k = 5; $k >= 0; $k--) {
    $m = date('Y-m', strtotime("first day of -$k month"));
    $trendLabels[] = date('M', strtotime($m . '-01'));
    $trendData[]   = (float) ($trend[$m] ?? 0);
}

// Recent sales
$recent = $pdo->query(
    "SELECT s.receipt_no, s.total, s.payment_method, s.created_at, u.full_name
     FROM sales s LEFT JOIN users u ON u.id = s.user_id
     WHERE 1 $ownFilter ORDER BY s.id DESC LIMIT 8"
)->fetchAll();

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<div class="kpi-grid">
    <div class="kpi"><div class="kpi-icon bg-c1"><i class="fa-solid fa-sack-dollar"></i></div>
        <div class="kpi-value"><?= money($todaySales) ?></div><div class="kpi-label">Today's Sales</div></div>
    <div class="kpi"><div class="kpi-icon bg-c2"><i class="fa-solid fa-calendar-day"></i></div>
        <div class="kpi-value"><?= money($monthSales) ?></div><div class="kpi-label">Monthly Sales</div></div>
    <div class="kpi"><div class="kpi-icon bg-c3"><i class="fa-solid fa-receipt"></i></div>
        <div class="kpi-value"><?= number_format($totalOrders) ?></div><div class="kpi-label">Total Orders</div></div>
    <div class="kpi"><div class="kpi-icon bg-c4"><i class="fa-solid fa-box"></i></div>
        <div class="kpi-value"><?= number_format($totalProducts) ?></div><div class="kpi-label">Total Products</div></div>
    <div class="kpi"><div class="kpi-icon bg-c5"><i class="fa-solid fa-triangle-exclamation"></i></div>
        <div class="kpi-value"><?= number_format($lowStock) ?></div><div class="kpi-label">Low Stock Items</div></div>
    <div class="kpi"><div class="kpi-icon bg-c6"><i class="fa-solid fa-users"></i></div>
        <div class="kpi-value"><?= number_format($activeUsers) ?></div><div class="kpi-label">Active Users</div></div>
    <?php if ($deletedOrders !== null): ?>
    <a href="<?= BASE_URL ?>/deleted_records.php" class="kpi text-reset text-decoration-none">
        <div class="kpi-icon bg-c5"><i class="fa-solid fa-trash-can-arrow-up"></i></div>
        <div class="kpi-value text-danger"><?= number_format($deletedOrders) ?></div><div class="kpi-label">Deleted Orders</div></a>
    <?php endif; ?>
</div>

<?php if ($pnl !== null): ?>
<div class="card mb-3"><div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h3 class="section-title mb-0"><i class="fa-solid fa-scale-balanced me-2"></i>Profit &amp; Loss — <?= e(date('F Y')) ?></h3>
        <a href="<?= BASE_URL ?>/reports.php?type=profit" class="btn btn-sm btn-outline-secondary">Profit report</a>
    </div>
    <div class="row g-3 text-center pnl-row">
        <div class="col-6 col-md">
            <div class="text-muted small text-uppercase">Revenue</div>
            <div class="fw-bold fs-5"><?= money($pnl['revenue']) ?></div>
        </div>
        <div class="col-6 col-md">
            <div class="text-muted small text-uppercase">Cost of Goods</div>
            <div class="fw-bold fs-5 text-danger">− <?= money($pnl['cogs']) ?></div>
        </div>
        <div class="col-6 col-md">
            <div class="text-muted small text-uppercase">Gross Profit</div>
            <div class="fw-bold fs-5"><?= money($pnl['gross']) ?></div>
        </div>
        <div class="col-6 col-md">
            <div class="text-muted small text-uppercase">Expenses</div>
            <div class="fw-bold fs-5 text-danger">− <?= money($pnl['expenses']) ?></div>
        </div>
        <div class="col-12 col-md">
            <div class="text-muted small text-uppercase">Net Profit</div>
            <div class="fw-bold fs-4 <?= $pnl['net'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= money($pnl['net']) ?></div>
            <div class="small <?= $pnl['net'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= number_format($pnl['margin'], 1) ?>% margin</div>
        </div>
    </div>
    <div class="small text-muted mt-2">Revenue and cost of goods are for items sold this month; Net Profit subtracts recorded <a href="<?= BASE_URL ?>/expenses.php">expenses</a>. Order-level discounts and tax are excluded.</div>
</div></div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card mb-3"><div class="card-body">
            <h3 class="section-title">Daily Sales — Last 7 Days</h3>
            <canvas id="dailyChart" height="110"></canvas>
        </div></div>
    </div>
    <div class="col-lg-4">
        <div class="card mb-3"><div class="card-body">
            <h3 class="section-title">Top Products</h3>
            <canvas id="topChart" height="200"></canvas>
        </div></div>
    </div>
    <div class="col-lg-6">
        <div class="card mb-3"><div class="card-body">
            <h3 class="section-title">Revenue Trend — Last 6 Months</h3>
            <canvas id="trendChart" height="120"></canvas>
        </div></div>
    </div>
    <div class="col-lg-6">
        <div class="card table-card mb-3"><div class="card-body">
            <h3 class="section-title">Recent Sales</h3>
            <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead><tr><th>Receipt</th><th>Cashier</th><th>Method</th><th class="text-end">Total</th></tr></thead>
                <tbody>
                <?php if (!$recent): ?>
                    <tr><td colspan="4" class="text-center text-muted py-3">No sales yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($recent as $r): ?>
                    <tr>
                        <td><a href="<?= BASE_URL ?>/receipt.php?no=<?= e($r['receipt_no']) ?>"><?= e($r['receipt_no']) ?></a></td>
                        <td><?= e($r['full_name'] ?? '—') ?></td>
                        <td><span class="badge-soft badge-warn"><?= e($r['payment_method']) ?></span></td>
                        <td class="text-end fw-bold"><?= money($r['total']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div></div>
    </div>
</div>

<script>
const gridColor = getComputedStyle(document.body).getPropertyValue('--border');
const textColor = getComputedStyle(document.body).getPropertyValue('--muted');
Chart.defaults.color = textColor;
Chart.defaults.borderColor = gridColor;

new Chart(document.getElementById('dailyChart'), {
    type: 'bar',
    data: { labels: <?= json_encode($dayLabels) ?>,
        datasets: [{ label: 'Sales', data: <?= json_encode($dayData) ?>,
            backgroundColor: '#b5651d', borderRadius: 8, maxBarThickness: 42 }] },
    options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
});

new Chart(document.getElementById('topChart'), {
    type: 'doughnut',
    data: { labels: <?= json_encode(array_column($topProducts, 'product_name')) ?>,
        datasets: [{ data: <?= json_encode(array_map('floatval', array_column($topProducts, 'rev'))) ?>,
            backgroundColor: ['#b5651d','#e09f3e','#2a9d8f','#3a86ff','#8338ec','#e63946'] }] },
    options: { plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 10 } } } } }
});

new Chart(document.getElementById('trendChart'), {
    type: 'line',
    data: { labels: <?= json_encode($trendLabels) ?>,
        datasets: [{ label: 'Revenue', data: <?= json_encode($trendData) ?>,
            borderColor: '#e09f3e', backgroundColor: 'rgba(224,159,62,.15)', fill: true, tension: .35, pointRadius: 4 }] },
    options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
