<?php
require_once __DIR__ . '/includes/auth.php';
require_permission('tables');

$pdo = db();

// Handle form submissions if non-AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action   = $_POST['action'] ?? 'save';
    $id       = !empty($_POST['id']) ? (int) $_POST['id'] : null;
    $number   = trim($_POST['table_number'] ?? '');
    $capacity = max(1, (int) ($_POST['capacity'] ?? 4));
    $status   = $_POST['status'] ?? 'available';

    if ($action === 'delete' && $id) {
        $pdo->prepare('DELETE FROM restaurant_tables WHERE id = ?')->execute([$id]);
        flash('Table deleted.');
    } elseif ($action === 'seed_default') {
        $stmt = $pdo->prepare("INSERT IGNORE INTO restaurant_tables (table_number, capacity, status) VALUES (?, ?, 'available')");
        for ($i = 1; $i <= 40; $i++) {
            $cap = $i > 30 ? 8 : ($i > 20 ? 6 : 4);
            $stmt->execute(["Table A$i", $cap]);
        }
        flash('Default Tables A1 to A40 generated.');
    } elseif (!empty($number)) {
        if ($id) {
            $pdo->prepare('UPDATE restaurant_tables SET table_number=?, capacity=?, status=? WHERE id=?')
                ->execute([$number, $capacity, $status, $id]);
            flash('Table updated.');
        } else {
            $pdo->prepare('INSERT INTO restaurant_tables (table_number, capacity, status) VALUES (?,?,?)')
                ->execute([$number, $capacity, $status]);
            flash('Table added.');
        }
    }
    redirect('tables.php');
}

$tables = $pdo->query('SELECT * FROM restaurant_tables ORDER BY id ASC')->fetchAll();

// Statistics
$totalCount = count($tables);
$availCount = count(array_filter($tables, fn($t) => $t['status'] === 'available'));
$occCount   = count(array_filter($tables, fn($t) => $t['status'] === 'occupied'));
$resCount   = count(array_filter($tables, fn($t) => $t['status'] === 'reserved'));

$pageTitle = 'Table Management';
$activeNav = 'tables';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="section-title mb-0"><i class="fa-solid fa-chair text-brand me-2"></i> Restaurant Tables</h3>
        <small class="text-muted">Manage layout, table numbers, seating capacity, and occupancy status.</small>
    </div>
    <div class="d-flex gap-2">
        <form method="post" class="d-inline" onsubmit="return confirm('Generate default Tables A1 through A40?')">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="seed_default">
            <button type="submit" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-wand-magic-sparkles me-1"></i> Auto-Generate A1–A40</button>
        </form>
        <button class="btn btn-brand btn-sm" onclick="openTableModal()"><i class="fa-solid fa-plus me-1"></i> Add Table</button>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card shadow-sm border-0"><div class="card-body py-3 d-flex align-items-center gap-3">
            <div class="rounded-circle bg-primary bg-opacity-10 p-3 text-primary"><i class="fa-solid fa-table-cells fa-xl"></i></div>
            <div><div class="text-muted small">Total Tables</div><h4 class="mb-0 fw-bold"><?= $totalCount ?></h4></div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm border-0"><div class="card-body py-3 d-flex align-items-center gap-3">
            <div class="rounded-circle bg-success bg-opacity-10 p-3 text-success"><i class="fa-solid fa-circle-check fa-xl"></i></div>
            <div><div class="text-muted small">Available</div><h4 class="mb-0 fw-bold text-success"><?= $availCount ?></h4></div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm border-0"><div class="card-body py-3 d-flex align-items-center gap-3">
            <div class="rounded-circle bg-warning bg-opacity-10 p-3 text-warning"><i class="fa-solid fa-user-group fa-xl"></i></div>
            <div><div class="text-muted small">Occupied</div><h4 class="mb-0 fw-bold text-warning"><?= $occCount ?></h4></div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm border-0"><div class="card-body py-3 d-flex align-items-center gap-3">
            <div class="rounded-circle bg-info bg-opacity-10 p-3 text-info"><i class="fa-solid fa-bookmark fa-xl"></i></div>
            <div><div class="text-muted small">Reserved</div><h4 class="mb-0 fw-bold text-info"><?= $resCount ?></h4></div>
        </div></div>
    </div>
</div>

<!-- Filters & Search -->
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div class="btn-group btn-group-sm" id="tableFilters">
        <button type="button" class="btn btn-outline-secondary active" data-filter="all">All (<?= $totalCount ?>)</button>
        <button type="button" class="btn btn-outline-success" data-filter="available">Available (<?= $availCount ?>)</button>
        <button type="button" class="btn btn-outline-warning" data-filter="occupied">Occupied (<?= $occCount ?>)</button>
        <button type="button" class="btn btn-outline-info" data-filter="reserved">Reserved (<?= $resCount ?>)</button>
    </div>
    <div style="max-width:250px" class="w-100">
        <input type="text" id="tableSearch" class="form-control form-control-sm" placeholder="🔍 Search table (e.g. A1)...">
    </div>
</div>

<!-- Tables Grid -->
<div class="row g-3" id="tablesGrid">
    <?php foreach ($tables as $t): ?>
        <?php
        $badgeClass = match($t['status']) {
            'occupied'     => 'bg-warning text-dark',
            'bill_printed' => 'bg-info text-white',
            'reserved'     => 'bg-secondary text-white',
            default        => 'bg-success text-white'
        };
        $statusIcon = match($t['status']) {
            'occupied'     => 'fa-user-group',
            'bill_printed' => 'fa-file-invoice-dollar',
            'reserved'     => 'fa-bookmark',
            default        => 'fa-circle-check'
        };
        $statusLabel = match($t['status']) {
            'bill_printed' => 'Bill Printed',
            'occupied'     => 'Occupied',
            'reserved'     => 'Reserved',
            default        => 'Available'
        };
        ?>
        <div class="col-6 col-sm-4 col-md-3 col-lg-2 table-card-item" 
             data-status="<?= e($t['status']) ?>" 
             data-number="<?= e(strtolower($t['table_number'])) ?>">
            <div class="card h-100 border-0 shadow-sm text-center p-2 position-relative table-tile">
                <div class="position-absolute top-0 end-0 p-2">
                    <div class="dropdown">
                        <button class="btn btn-link text-muted p-0" data-bs-toggle="dropdown"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                            <li><a class="dropdown-item" href="#" onclick='openTableModal(<?= json_encode($t) ?>); return false;'><i class="fa-solid fa-pen me-2"></i>Edit Table</a></li>
                            <li><a class="dropdown-item text-primary" href="<?= BASE_URL ?>/pos.php?table=<?= $t['id'] ?>"><i class="fa-solid fa-cash-register me-2"></i>Open in POS</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form method="post" onsubmit="return confirm('Delete <?= e($t['table_number']) ?>?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= $t['id'] ?>">
                                    <button type="submit" class="dropdown-item text-danger"><i class="fa-solid fa-trash me-2"></i>Delete</button>
                                </form>
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="my-2">
                    <div class="fs-1 text-secondary mb-1"><i class="fa-solid fa-chair"></i></div>
                    <h5 class="fw-bold mb-1"><?= e($t['table_number']) ?></h5>
                    <div class="small text-muted mb-2"><i class="fa-solid fa-users me-1"></i> Seats <?= (int)$t['capacity'] ?></div>
                    <span class="badge <?= $badgeClass ?> px-2 py-1" style="font-size:0.75rem">
                        <i class="fa-solid <?= $statusIcon ?> me-1"></i><?= e($statusLabel) ?>
                    </span>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (!$tables): ?>
        <div class="col-12 text-center py-5 text-muted">
            <i class="fa-solid fa-chair fa-3x mb-3"></i>
            <p>No tables configured yet.</p>
            <form method="post" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="seed_default">
                <button type="submit" class="btn btn-brand"><i class="fa-solid fa-wand-magic-sparkles me-1"></i> Generate Tables A1–A40</button>
            </form>
        </div>
    <?php endif; ?>
</div>

<!-- Table Modal -->
<div class="modal fade" id="tableModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" id="tId">
            <div class="modal-header">
                <h5 class="modal-title" id="tModalTitle">Add Table</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body row g-3">
                <div class="col-12">
                    <label class="form-label">Table Number / Name *</label>
                    <input type="text" name="table_number" id="tNumber" class="form-control" placeholder="e.g. Table A1" required>
                </div>
                <div class="col-6">
                    <label class="form-label">Seating Capacity</label>
                    <input type="number" name="capacity" id="tCapacity" class="form-control" value="4" min="1" max="50">
                </div>
                <div class="col-6">
                    <label class="form-label">Status</label>
                    <select name="status" id="tStatus" class="form-select">
                        <option value="available">Available</option>
                        <option value="occupied">Occupied</option>
                        <option value="reserved">Reserved</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-brand">Save Table</button>
            </div>
        </form>
    </div>
</div>

<script>
let tableModal = null;

function openTableModal(t) {
    if (!tableModal) tableModal = new bootstrap.Modal('#tableModal');
    document.querySelector('#tableModal form').reset();
    if (t) {
        document.getElementById('tModalTitle').textContent = 'Edit Table';
        document.getElementById('tId').value = t.id;
        document.getElementById('tNumber').value = t.table_number;
        document.getElementById('tCapacity').value = t.capacity || 4;
        document.getElementById('tStatus').value = t.status || 'available';
    } else {
        document.getElementById('tModalTitle').textContent = 'Add Table';
        document.getElementById('tId').value = '';
        document.getElementById('tCapacity').value = 4;
        document.getElementById('tStatus').value = 'available';
    }
    tableModal.show();
}

// Client-side filtering & search
document.addEventListener('DOMContentLoaded', () => {
    let currentFilter = 'all';
    let searchQuery = '';

    const filterItems = () => {
        const items = document.querySelectorAll('.table-card-item');
        items.forEach(item => {
            const status = item.dataset.status;
            const number = item.dataset.number;
            const matchesStatus = currentFilter === 'all' || status === currentFilter;
            const matchesSearch = number.includes(searchQuery.toLowerCase());

            if (matchesStatus && matchesSearch) {
                item.classList.remove('d-none');
            } else {
                item.classList.add('d-none');
            }
        });
    };

    document.querySelectorAll('#tableFilters button').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('#tableFilters button').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            currentFilter = btn.dataset.filter;
            filterItems();
        });
    });

    document.getElementById('tableSearch').addEventListener('input', e => {
        searchQuery = e.target.value;
        filterItems();
    });
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
