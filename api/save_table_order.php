<?php
/**
 * API: Save / Sync active table order, fetch open orders, or clear table order.
 */
require_once __DIR__ . '/../includes/auth.php';
require_permission('pos');

header('Content-Type: application/json');

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? 'fetch';
    if ($action === 'fetch') {
        // Return all open table orders with items
        $orders = $pdo->query('
            SELECT o.*, t.table_number, t.capacity, t.status AS table_status
            FROM table_orders o
            JOIN restaurant_tables t ON t.id = o.table_id
        ')->fetchAll();

        $result = [];
        $itemStmt = $pdo->prepare('
            SELECT oi.*, p.name AS product_name, p.selling_price
            FROM table_order_items oi
            JOIN products p ON p.id = oi.product_id
            WHERE oi.order_id = ?
        ');

        foreach ($orders as $ord) {
            $itemStmt->execute([$ord['id']]);
            $items = $itemStmt->fetchAll();
            $result[$ord['table_id']] = [
                'order_id'    => (int) $ord['id'],
                'table_id'    => (int) $ord['table_id'],
                'table_number'=> $ord['table_number'],
                'waiter_id'   => $ord['waiter_id'] ? (int) $ord['waiter_id'] : null,
                'customer_id' => $ord['customer_id'] ? (int) $ord['customer_id'] : null,
                'discount'    => (float) $ord['discount'],
                'note'        => $ord['note'] ?? '',
                'status'      => $ord['status'],
                'items'       => array_map(fn($i) => [
                    'id'    => (int) $i['product_id'],
                    'name'  => $i['product_name'],
                    'price' => (float) $i['price'],
                    'qty'   => (int) $i['qty'],
                    'note'  => $i['note'] ?? '',
                ], $items)
            ];
        }

        json_out(['ok' => true, 'table_orders' => $result]);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'Invalid request method.'], 405);
}

// Verify CSRF
if (!csrf_verify($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    json_out(['ok' => false, 'error' => 'Invalid security token.'], 419);
}

$input = json_decode(file_get_contents('php://input'), true) ?: $_POST;

$action  = $input['action'] ?? 'sync';
$tableId = (int) ($input['table_id'] ?? 0);

if (!$tableId) {
    json_out(['ok' => false, 'error' => 'Table ID is required.'], 422);
}

try {
    if ($action === 'clear') {
        $pdo->prepare('DELETE FROM table_orders WHERE table_id = ?')->execute([$tableId]);
        $pdo->prepare("UPDATE restaurant_tables SET status = 'available' WHERE id = ?")->execute([$tableId]);
        json_out(['ok' => true, 'message' => 'Table cleared.']);
    } else {
        $items        = $input['items'] ?? [];
        $waiterId     = (int) ($input['waiter_id'] ?? 0) ?: null;
        $customerId   = (int) ($input['customer_id'] ?? 0) ?: null;
        $discount     = max(0, (float) ($input['discount'] ?? 0));
        $note         = mb_substr(trim((string) ($input['note'] ?? '')), 0, 255);
        $targetStatus = $input['target_status'] ?? 'occupied'; // 'occupied', 'bill_printed', 'available'

        if (!is_array($items) || count($items) === 0) {
            $pdo->prepare('DELETE FROM table_orders WHERE table_id = ?')->execute([$tableId]);
            $pdo->prepare("UPDATE restaurant_tables SET status = 'available' WHERE id = ?")->execute([$tableId]);
            json_out(['ok' => true, 'table_id' => $tableId, 'status' => 'available', 'items_count' => 0]);
        }

        $pdo->beginTransaction();

        // Check if order exists for this table
        $stmt = $pdo->prepare('SELECT id FROM table_orders WHERE table_id = ? FOR UPDATE');
        $stmt->execute([$tableId]);
        $existingId = $stmt->fetchColumn();

        if ($existingId) {
            $orderId = (int) $existingId;
            $pdo->prepare('UPDATE table_orders SET waiter_id = ?, customer_id = ?, discount = ?, note = ?, status = ? WHERE id = ?')
                ->execute([$waiterId, $customerId, $discount, $note, $targetStatus === 'bill_printed' ? 'bill_printed' : 'open', $orderId]);
            
            // Clear old items and insert fresh
            $pdo->prepare('DELETE FROM table_order_items WHERE order_id = ?')->execute([$orderId]);
        } else {
            $insertOrder = $pdo->prepare('INSERT INTO table_orders (table_id, waiter_id, customer_id, discount, note, status) VALUES (?, ?, ?, ?, ?, ?)');
            $insertOrder->execute([$tableId, $waiterId, $customerId, $discount, $note, $targetStatus === 'bill_printed' ? 'bill_printed' : 'open']);
            $orderId = (int) $pdo->lastInsertId();
        }

        // Insert items
        $itemInsert = $pdo->prepare('INSERT INTO table_order_items (order_id, product_id, qty, price, printed_to_kitchen, note) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($items as $it) {
            $pid   = (int) ($it['id'] ?? 0);
            $qty   = max(1, (int) ($it['qty'] ?? 1));
            $price = (float) ($it['price'] ?? 0);
            $inote = mb_substr(trim((string) ($it['note'] ?? '')), 0, 120) ?: null;
            if ($pid > 0) {
                $itemInsert->execute([$orderId, $pid, $qty, $price, 1, $inote]);
            }
        }

        // Update table status
        $dbStatus = ($targetStatus === 'bill_printed') ? 'bill_printed' : 'occupied';
        $pdo->prepare('UPDATE restaurant_tables SET status = ? WHERE id = ?')->execute([$dbStatus, $tableId]);

        $pdo->commit();

        json_out([
            'ok'           => true,
            'table_id'     => $tableId,
            'order_id'     => $orderId,
            'status'       => $dbStatus,
            'items_count'  => count($items)
        ]);
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Table order save failed: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Could not save the table order. Please retry.'], 500);
}
