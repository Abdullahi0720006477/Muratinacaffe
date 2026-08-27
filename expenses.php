<?php
/**
 * Expenses — record and review operating expenses (rent, supplies, utilities…).
 * These are tracked separately from sales and never affect POS/payment logic.
 */
require_once __DIR__ . '/includes/auth.php';
require_permission('expenses');

$pdo = db();

$categories = ['Supplies', 'Rent', 'Utilities', 'Salaries', 'Transport', 'Maintenance', 'Marketing', 'Other'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM expenses WHERE id = ?')->execute([(int) $_POST['id']]);
        audit('expense_delete', 'Expense #' . (int) $_POST['id']);
        flash('Expense deleted.');
    } else {
        $date     = $_POST['date'] ?: date('Y-m-d');
        $title    = trim($_POST['title'] ?? '');
        $amount   = (float) ($_POST['amount'] ?? 0);
        $category = in_array($_POST['category'] ?? '', $categories, true) ? $_POST['category'] : 'Other';
        $note     = trim($_POST['note'] ?? '') ?: null;

        if ($title === '' || $amount <= 0) {
            flash('Please enter a title and an amount greater than zero.', 'error');
        } elseif (!empty($_POST['id'])) {
            $pdo->prepare('UPDATE expenses SET date=?, title=?, amount=?, category=?, note=? WHERE id=?')
                ->execute([$date, $title, $amount, $category, $note, (int) $_POST['id']]);
            audit('expense_update', $title . ' (' . money($amount) . ')');
            flash('Expense updated.');
        } else {
            $pdo->prepare('INSERT INTO expenses (date, title, amount, category, note, user_id) VALUES (?,?,?,?,?,?)')
                ->execute([$date, $title, $amount, $category, $note, (int) current_user()['id']]);
            audit('expense_create', $title . ' (' . money($amount) . ')');
            flash('Expense recorded.');
        }
    }
    redirect('expenses.php');
}

// ---- Filter by month (default: current month) ----
$month = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date('Y-m');
}
$rows = $pdo->prepare(
    "SELECT e.*, u.full_name FROM expenses e
     LEFT JOIN users u ON u.id = e.user_id
     WHERE DATE_FORMAT(e.date, '%Y-%m') = ?
     ORDER BY e.date DESC, e.id DESC"
);
$rows->execute([$month]);
$expenses = $rows->fetchAll();
$monthTotal = array_sum(array_map(fn($r) => (float) $r['amount'], $expenses));

$pageTitle = 'Expenses';
$activeNav = 'expenses';
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <h3 class="section-title mb-0">Expenses</h3>
    <div class="d-flex align-items-center gap-2">
        <form method="get" class="d-flex align-items-center gap-2">
            <input type="month" name="month" value="<?= e($month) ?>" class="form-control form-control-sm" onchange="this.form.submit()">
        </form>
        <button class="btn btn-brand" onclick="openExp()"><i class="fa-solid fa-plus"></i> Add Expense</button>
    </div>
</div>

<div class="card mb-3"><div class="card-body d-flex justify-content-between align-items-center">
    <span class="text-muted">Total for <?= e(date('F Y', strtotime($month . '-01'))) ?></span>
    <strong class="fs-5"><?= money($monthTotal) ?></strong>
</div></div>

<div class="card table-card"><div class="table-responsive">
<table class="table align-middle mb-0">
    <thead><tr><th>Date</th><th>Title</th><th>Category</th><th>Note</th><th>Recorded By</th><th class="text-end">Amount</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($expenses as $ex): ?>
        <tr>
            <td><small><?= e(date('d M Y', strtotime($ex['date']))) ?></small></td>
            <td><strong><?= e($ex['title']) ?></strong></td>
            <td><span class="badge-soft badge-warn"><?= e($ex['category']) ?></span></td>
            <td><small><?= e($ex['note'] ?: '—') ?></small></td>
            <td><small><?= e($ex['full_name'] ?: '—') ?></small></td>
            <td class="text-end fw-bold"><?= money($ex['amount']) ?></td>
            <td class="text-end">
                <button class="btn btn-sm btn-outline-secondary" onclick='openExp(<?= json_encode($ex) ?>)'><i class="fa-solid fa-pen"></i></button>
                <form method="post" class="d-inline" onsubmit="return confirm('Delete this expense?')"><?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $ex['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button></form>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$expenses): ?><tr><td colspan="7" class="text-center text-muted py-4">No expenses recorded for this month.</td></tr><?php endif; ?>
    </tbody>
</table>
</div></div>

<div class="modal fade" id="expModal" tabindex="-1"><div class="modal-dialog">
    <form class="modal-content" method="post"><?= csrf_field() ?><input type="hidden" name="id" id="exid">
        <div class="modal-header"><h5 class="modal-title" id="exTitle">Add Expense</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body row g-2">
            <div class="col-md-6"><label class="form-label">Date *</label><input type="date" name="date" id="exdate" class="form-control" value="<?= e(date('Y-m-d')) ?>" required></div>
            <div class="col-md-6"><label class="form-label">Amount *</label><input type="number" name="amount" id="examount" class="form-control" step="0.01" min="0" required></div>
            <div class="col-12"><label class="form-label">Title *</label><input name="title" id="extitle" class="form-control" maxlength="150" required></div>
            <div class="col-md-6"><label class="form-label">Category</label>
                <select name="category" id="excat" class="form-select">
                    <?php foreach ($categories as $c): ?><option value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?>
                </select></div>
            <div class="col-md-6"><label class="form-label">Note</label><input name="note" id="exnote" class="form-control" maxlength="255"></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-brand">Save</button></div>
    </form>
</div></div>

<script>
let expModal = null;
function openExp(x) {
    if (!expModal) expModal = new bootstrap.Modal('#expModal');
    document.querySelector('#expModal form').reset();
    document.getElementById('exTitle').textContent = x ? 'Edit Expense' : 'Add Expense';
    document.getElementById('exid').value = x ? x.id : '';
    document.getElementById('exdate').value = x ? x.date : '<?= e(date('Y-m-d')) ?>';
    document.getElementById('examount').value = x ? x.amount : '';
    document.getElementById('extitle').value = x ? x.title : '';
    document.getElementById('excat').value = x ? (x.category || 'Other') : 'Other';
    document.getElementById('exnote').value = x ? (x.note || '') : '';
    expModal.show();
}
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
