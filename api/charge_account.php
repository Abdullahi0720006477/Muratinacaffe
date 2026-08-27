<?php
/**
 * Charge an occupied table's order to a registered customer's account (CREDIT).
 *
 * Mirrors api/process_sale.php (server-side totals, stock validation, stock
 * deduction, idempotency) BUT:
 *   - Writes the order to credit_orders / credit_order_items, NOT to `sales`.
 *   - Therefore the amount does NOT hit Today's Sales (money not yet received).
 *   - Marks the order UNPAID and increases the customer's outstanding balance.
 *   - Clears the table and makes it Available.
 */
require_once __DIR__ . '/../includes/auth.php';
require_permission('account_charge');

header('Content-Type: application/json');

// CSRF from header
if (!csrf_verify($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    json_out(['ok' => false, 'error' => 'Invalid security token. Refresh the page.'], 419);
}

$input = json_decode(file_get_contents('php://input'), true) ?: [];

$items         = $input['items'] ?? [];
$manualDiscount = max(0, (float) ($input['discount'] ?? 0));
$custId        = (int) ($input['customer_id'] ?? 0) ?: null;
$waiterId      = (int) ($input['waiter_id'] ?? 0) ?: null;
$tableId       = (int) ($input['table_id'] ?? 0) ?: null;
$note          = mb_substr(trim((string) ($input['note'] ?? '')), 0, 255);
$clientOrderId = trim((string) ($input['client_order_id'] ?? ''));

if (!preg_match('/^[A-Za-z0-9-]{16,64}$/', $clientOrderId)) {
    json_out(['ok' => false, 'error' => 'Invalid order identifier. Refresh the POS and try again.'], 422);
}
if (!$custId) {
    json_out(['ok' => false, 'error' => 'Please select the registered account customer.'], 422);
}
if (!is_array($items) || !count($items)) {
    json_out(['ok' => false, 'error' => 'Cart is empty.'], 422);
}

$pdo = db();

// Idempotent replay: return the original result if this charge already landed.
$existingStmt = $pdo->prepare('SELECT order_no, total FROM credit_orders WHERE client_order_id = ? LIMIT 1');
$existingStmt->execute([$clientOrderId]);
if ($existing = $existingStmt->fetch()) {
    json_out(['ok' => true, 'order_no' => $existing['order_no'], 'total' => (float) $existing['total'], 'replayed' => true]);
}

// Waiters charging their own tables are recorded as the waiter automatically.
if (user_role() === 'waiter') {
    $waiterId = (int) current_user()['id'];
}

try {
    $pdo->beginTransaction();

    // Customer must be a registered weekly/monthly account holder.
    $custStmt = $pdo->prepare('SELECT id, name, account_type FROM customers WHERE id = ? FOR UPDATE');
    $custStmt->execute([$custId]);
    $customer = $custStmt->fetch();
    if (!$customer) {
        throw new RuntimeException('Selected customer is invalid.');
    }
    if (!in_array($customer['account_type'], ['weekly', 'monthly'], true)) {
        throw new RuntimeException('This customer is not on a Weekly or Monthly account. Set their account type first, or take payment now.');
    }

    if ($waiterId) {
        $vStmt = $pdo->prepare("SELECT 1 FROM users WHERE id = ? AND role = 'waiter' AND is_active = 1");
        $vStmt->execute([$waiterId]);
        if (!$vStmt->fetch()) {
            $waiterId = null;
        }
    }

    $subtotal = 0;
    $resolved = [];

    // Validate stock and recompute the subtotal server-side (never trust client).
    foreach ($items as $row) {
        $pid = (int) ($row['id'] ?? 0);
        $qty = (int) ($row['qty'] ?? 0);
        if ($pid <= 0 || $qty <= 0) {
            throw new RuntimeException('Invalid cart item.');
        }
        $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ? AND is_active = 1 FOR UPDATE');
        $stmt->execute([$pid]);
        $p = $stmt->fetch();
        if (!$p) {
            throw new RuntimeException('Product not found.');
        }
        if ($p['stock_qty'] < $qty) {
            throw new RuntimeException("Insufficient stock for {$p['name']} (only {$p['stock_qty']} left).");
        }
        $line = $qty * (float) $p['selling_price'];
        $subtotal += $line;
        $resolved[] = [
            'id'    => $pid,
            'name'  => $p['name'],
            'qty'   => $qty,
            'price' => (float) $p['selling_price'],
            'cost'  => (float) $p['purchase_price'],
            'line'  => $line,
        ];
    }

    $set = settings();
    $discount = min($manualDiscount, $subtotal);
    $taxable  = max(0, $subtotal - $discount);
    $tax      = round($taxable * (float) ($set['tax_rate'] ?? 0) / 100, 2);
    $service  = round($taxable * (float) ($set['service_charge'] ?? 0) / 100, 2);
    $total    = round($taxable + $tax + $service, 2);

    // Resolve the table name for the record.
    $tableName = null;
    if ($tableId) {
        $tCheck = $pdo->prepare('SELECT table_number FROM restaurant_tables WHERE id = ?');
        $tCheck->execute([$tableId]);
        $foundTable = $tCheck->fetch();
        if ($foundTable) {
            $tableName = $foundTable['table_number'];
        } else {
            $tableId = null;
        }
    }

    $orderNo = 'CRD-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));

    $orderStmt = $pdo->prepare(
        'INSERT INTO credit_orders
           (order_no, client_order_id, customer_id, user_id, waiter_id, table_id, table_name,
            subtotal, discount, tax, service_charge, total, amount_paid, status, note)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    $orderStmt->execute([
        $orderNo, $clientOrderId, $custId, current_user()['id'], $waiterId, $tableId, $tableName,
        $subtotal, $discount, $tax, $service, $total, 0, 'unpaid', $note ?: null
    ]);
    $orderId = (int) $pdo->lastInsertId();

    // Items + stock deduction (the food WAS consumed, so inventory drops now).
    $itemStmt = $pdo->prepare(
        'INSERT INTO credit_order_items (credit_order_id, product_id, product_name, qty, price, cost, line_total)
         VALUES (?,?,?,?,?,?,?)'
    );
    $stockStmt = $pdo->prepare('UPDATE products SET stock_qty = stock_qty - ? WHERE id = ?');
    $moveStmt  = $pdo->prepare(
        'INSERT INTO stock_movements (product_id, type, qty, reason, user_id) VALUES (?,?,?,?,?)'
    );
    foreach ($resolved as $r) {
        $itemStmt->execute([$orderId, $r['id'], $r['name'], $r['qty'], $r['price'], $r['cost'], $r['line']]);
        $stockStmt->execute([$r['qty'], $r['id']]);
        $moveStmt->execute([$r['id'], 'out', $r['qty'], 'Credit order ' . $orderNo, current_user()['id']]);
    }

    // Clear the table draft order and free the table.
    if ($tableId) {
        $pdo->prepare('DELETE FROM table_orders WHERE table_id = ?')->execute([$tableId]);
        $pdo->prepare("UPDATE restaurant_tables SET status = 'available' WHERE id = ?")->execute([$tableId]);
    }

    $pdo->commit();
    audit('credit_charge', "Credit order $orderNo for {$customer['name']} total " . number_format($total, 2));

    json_out([
        'ok'         => true,
        'order_no'   => $orderNo,
        'total'      => $total,
        'customer'   => $customer['name'],
        'table_id'   => $tableId,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e instanceof PDOException && $e->getCode() === '23000') {
        // Unique clash on client_order_id — return the original result.
        $existingStmt->execute([$clientOrderId]);
        if ($existing = $existingStmt->fetch()) {
            json_out(['ok' => true, 'order_no' => $existing['order_no'], 'total' => (float) $existing['total'], 'replayed' => true]);
        }
    }
    if ($e instanceof RuntimeException) {
        json_out(['ok' => false, 'error' => $e->getMessage()], 400);
    }
    error_log('Credit charge failed: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'The order could not be charged to the account. Please retry.'], 500);
}
