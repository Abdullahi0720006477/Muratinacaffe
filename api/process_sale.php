<?php
/**
 * Process a POS sale — atomic transaction.
 * Validates stock, recalculates totals server-side (never trust the client),
 * writes sale + items, decrements stock, records movements, awards loyalty,
 * and handles loyalty points redemption.
 */
require_once __DIR__ . '/../includes/auth.php';
require_permission('pos');

header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true) ?: [];

// CSRF from header
if (!csrf_verify($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    json_out(['ok' => false, 'error' => 'Invalid security token. Refresh the page.'], 419);
}

$items          = $input['items'] ?? [];
$manualDiscount = max(0, (float) ($input['discount'] ?? 0));
$pointsRedeemed = max(0, (int) ($input['points_redeemed'] ?? 0));
$method         = $input['payment_method'] ?? 'Cash';
$custId         = (int) ($input['customer_id'] ?? 0) ?: null;
$waiterId       = (int) ($input['waiter_id'] ?? 0) ?: null;
$tableId        = (int) ($input['table_id'] ?? 0) ?: null;
$tableName      = mb_substr(trim((string) ($input['table_name'] ?? '')), 0, 50) ?: null;
$note           = mb_substr(trim($input['note'] ?? ''), 0, 255);
$clientOrderId  = trim((string) ($input['client_order_id'] ?? ''));

if (!preg_match('/^[A-Za-z0-9-]{16,64}$/', $clientOrderId)) {
    json_out(['ok' => false, 'error' => 'Invalid order identifier. Refresh the POS and try again.'], 422);
}

$validMethods = ['Cash', 'M-Pesa', 'Card', 'Bank Transfer'];
if (!in_array($method, $validMethods, true)) {
    json_out(['ok' => false, 'error' => 'Invalid payment method.'], 422);
}
if (!is_array($items) || !count($items)) {
    json_out(['ok' => false, 'error' => 'Cart is empty.'], 422);
}

$pdo = db();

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

// Return the original result when a client retries an order after a lost response.
$existingStmt = $pdo->prepare('SELECT receipt_no, total FROM sales WHERE client_order_id = ? AND user_id = ? LIMIT 1');
$existingStmt->execute([$clientOrderId, current_user()['id']]);
if ($existing = $existingStmt->fetch()) {
    json_out(['ok' => true, 'receipt_no' => $existing['receipt_no'], 'total' => (float) $existing['total'], 'replayed' => true]);
}

if (user_role() === 'waiter') {
    $waiterId = (int) current_user()['id'];
}

if (!$waiterId) {
    json_out(['ok' => false, 'error' => 'Please select a waiter for this order.'], 422);
}

$vStmt = $pdo->prepare("SELECT 1 FROM users WHERE id = ? AND role = 'waiter' AND is_active = 1");
$vStmt->execute([$waiterId]);
if (!$vStmt->fetch()) {
    json_out(['ok' => false, 'error' => 'Selected waiter is invalid or inactive.'], 422);
}

try {
    $pdo->beginTransaction();

    $subtotal = 0;
    $resolved = [];

    // Verify stock and calculate subtotal
    foreach ($items as $row) {
        $pid = (int) ($row['id'] ?? 0);
        $qty = (int) ($row['qty'] ?? 0);
        if ($pid <= 0 || $qty <= 0) {
            throw new RuntimeException('Invalid cart item.');
        }
        // Lock the product row for the stock check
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

    if ($custId) {
        $customerCheck = $pdo->prepare('SELECT id FROM customers WHERE id = ?');
        $customerCheck->execute([$custId]);
        if (!$customerCheck->fetchColumn()) {
            throw new RuntimeException('Selected customer is invalid.');
        }
    }

    // Loyalty Points Redemption validation
    $redemptionDiscount = 0;
    if ($pointsRedeemed > 0) {
        if (!$custId) {
            throw new RuntimeException('A customer must be selected to redeem loyalty points.');
        }
        // Fetch and lock the customer record
        $custStmt = $pdo->prepare('SELECT loyalty_points FROM customers WHERE id = ? FOR UPDATE');
        $custStmt->execute([$custId]);
        $customerPts = (int)$custStmt->fetchColumn();

        if ($customerPts < $pointsRedeemed) {
            throw new RuntimeException("Insufficient loyalty points balance (Available: $customerPts).");
        }

        // Limit redemption value to subtotal after manual discount
        $maxRedemptionNeeded = max(0, (int) floor($subtotal - $manualDiscount));
        if ($pointsRedeemed > $maxRedemptionNeeded) {
            $pointsRedeemed = $maxRedemptionNeeded;
        }

        $redemptionDiscount = $pointsRedeemed * 1.0; // 1 Point = KSh 1.00
    }

    $discount = min($manualDiscount + $redemptionDiscount, $subtotal);
    $taxable  = max(0, $subtotal - $discount);
    // VAT is INCLUSIVE — prices already contain tax, so it is the business's
    // portion for records/KRA and is NOT added on top of what the customer pays.
    $taxRate  = (float) ($set['tax_rate'] ?? 0);
    $tax      = $taxRate > 0 ? round($taxable - $taxable / (1 + $taxRate / 100), 2) : 0;
    $service  = round($taxable * (float) ($set['service_charge'] ?? 0) / 100, 2);
    $total    = round($taxable + $service, 2); // tax already included in $taxable

    $receiptNo = 'RCP-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));

    $saleStmt = $pdo->prepare(
        'INSERT INTO sales (receipt_no, client_order_id, user_id, waiter_id, customer_id, table_id, table_name, subtotal, discount, tax, service_charge, total, paid, change_due, payment_method, note, points_redeemed)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    $saleStmt->execute([
        $receiptNo, $clientOrderId, current_user()['id'], $waiterId, $custId, $tableId, $tableName,
        $subtotal, $discount, $tax, $service, $total, $total, 0, $method, $note, $pointsRedeemed
    ]);
    $saleId = (int) $pdo->lastInsertId();

    if ($tableId) {
        $pdo->prepare("UPDATE restaurant_tables SET status = 'available' WHERE id = ?")->execute([$tableId]);
        $pdo->prepare("DELETE FROM table_orders WHERE table_id = ?")->execute([$tableId]);
    }

    // Save sale items & stock deduction
    $itemStmt = $pdo->prepare(
        'INSERT INTO sale_items (sale_id, product_id, product_name, qty, price, cost, line_total)
         VALUES (?,?,?,?,?,?,?)'
    );
    $stockStmt = $pdo->prepare('UPDATE products SET stock_qty = stock_qty - ? WHERE id = ?');
    $moveStmt  = $pdo->prepare(
        'INSERT INTO stock_movements (product_id, type, qty, reason, user_id) VALUES (?,?,?,?,?)'
    );

    foreach ($resolved as $r) {
        $itemStmt->execute([$saleId, $r['id'], $r['name'], $r['qty'], $r['price'], $r['cost'], $r['line']]);
        $stockStmt->execute([$r['qty'], $r['id']]);
        $moveStmt->execute([$r['id'], 'out', $r['qty'], 'Sale ' . $receiptNo, current_user()['id']]);
    }

    // Process customer points deduction
    if ($custId && $pointsRedeemed > 0) {
        $pdo->prepare('UPDATE customers SET loyalty_points = loyalty_points - ? WHERE id = ?')
            ->execute([$pointsRedeemed, $custId]);
    }

    // Award loyalty points on net spent amount (total paid)
    if ($custId) {
        $rate = max(1, (int) ($set['loyalty_rate'] ?? 100));
        $pointsEarned = (int) floor($total / $rate);
        if ($pointsEarned > 0) {
            $pdo->prepare('UPDATE customers SET loyalty_points = loyalty_points + ? WHERE id = ?')
                ->execute([$pointsEarned, $custId]);
        }
    }

    $pdo->commit();
    audit('sale', "Sale $receiptNo total " . number_format($total, 2) . " (Redeemed: $pointsRedeemed pts)");

    json_out(['ok' => true, 'receipt_no' => $receiptNo, 'total' => $total]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e instanceof PDOException && $e->getCode() === '23000') {
        $existingStmt->execute([$clientOrderId, current_user()['id']]);
        if ($existing = $existingStmt->fetch()) {
            json_out(['ok' => true, 'receipt_no' => $existing['receipt_no'], 'total' => (float) $existing['total'], 'replayed' => true]);
        }
    }
    if ($e instanceof RuntimeException) {
        json_out(['ok' => false, 'error' => $e->getMessage()], 400);
    }
    error_log('Sale processing failed: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Sale could not be completed. Please retry or contact a manager.'], 500);
}
