<?php
/**
 * API: Save / Edit / Delete / Seed table via AJAX or form post.
 */
require_once __DIR__ . '/../includes/auth.php';
require_permission('tables');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'Invalid request method.'], 405);
}

require_csrf();

$action   = $_POST['action'] ?? 'save';
$id       = !empty($_POST['id']) ? (int) $_POST['id'] : null;
$number   = trim($_POST['table_number'] ?? '');
$capacity = max(1, (int) ($_POST['capacity'] ?? 4));
$status   = $_POST['status'] ?? 'available';

$validStatuses = ['available', 'occupied', 'reserved'];
if (!in_array($status, $validStatuses, true)) {
    $status = 'available';
}

$pdo = db();

try {
    if ($action === 'delete' && $id) {
        $pdo->prepare('DELETE FROM restaurant_tables WHERE id = ?')->execute([$id]);
        audit('table_delete', "Deleted table #$id");
        json_out(['ok' => true, 'message' => 'Table deleted.']);
    } elseif ($action === 'seed_default') {
        $stmt = $pdo->prepare("INSERT IGNORE INTO restaurant_tables (table_number, capacity, status) VALUES (?, ?, 'available')");
        for ($i = 1; $i <= 40; $i++) {
            $cap = $i > 30 ? 8 : ($i > 20 ? 6 : 4);
            $stmt->execute(["Table A$i", $cap]);
        }
        audit('table_seed', "Seeded default tables A1-A40");
        json_out(['ok' => true, 'message' => 'Default Tables A1 to A40 generated successfully.']);
    } else {
        if (empty($number)) {
            json_out(['ok' => false, 'error' => 'Table number/name is required.'], 422);
        }

        if ($id) {
            // Check uniqueness
            $check = $pdo->prepare('SELECT id FROM restaurant_tables WHERE table_number = ? AND id != ?');
            $check->execute([$number, $id]);
            if ($check->fetch()) {
                json_out(['ok' => false, 'error' => "Table '$number' already exists."], 422);
            }

            $stmt = $pdo->prepare('UPDATE restaurant_tables SET table_number = ?, capacity = ?, status = ? WHERE id = ?');
            $stmt->execute([$number, $capacity, $status, $id]);
            audit('table_save', "Updated table $number");
        } else {
            // Check uniqueness
            $check = $pdo->prepare('SELECT id FROM restaurant_tables WHERE table_number = ?');
            $check->execute([$number]);
            if ($check->fetch()) {
                json_out(['ok' => false, 'error' => "Table '$number' already exists."], 422);
            }

            $stmt = $pdo->prepare('INSERT INTO restaurant_tables (table_number, capacity, status) VALUES (?, ?, ?)');
            $stmt->execute([$number, $capacity, $status]);
            $id = (int) $pdo->lastInsertId();
            audit('table_save', "Created table $number");
        }

        json_out([
            'ok' => true,
            'table' => [
                'id' => $id,
                'table_number' => $number,
                'capacity' => $capacity,
                'status' => $status,
            ]
        ]);
    }
} catch (Throwable $e) {
    error_log('Save table failed: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Could not save the table. Please retry.'], 500);
}
