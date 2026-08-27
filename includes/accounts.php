<?php
/**
 * Customer Credit / Account domain logic.
 *
 * Single source of truth for account balances and for recording account
 * payments, shared by customer_accounts.php and api/account_payment.php so the
 * money math can never drift between the page and the API.
 *
 * Key rule (see the feature spec, section 7):
 *   - A credit order lives ONLY in credit_orders — never in `sales` — so it is
 *     never counted in Today's Sales while unpaid.
 *   - When the customer actually pays, ONLY the amount received is written to
 *     `sales` (entry_type = 'account_payment'), so Today's Sales rises by the
 *     received amount and the same money is never counted twice.
 */
require_once __DIR__ . '/functions.php';

/** Outstanding balance = sum of (total - amount_paid) across not-fully-paid credit orders. */
function account_outstanding_balance(PDO $pdo, int $customerId): float
{
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(total - amount_paid), 0)
         FROM credit_orders
         WHERE customer_id = ? AND status <> 'paid'"
    );
    $stmt->execute([$customerId]);
    return round((float) $stmt->fetchColumn(), 2);
}

/**
 * Rolled-up account figures for display.
 * Returns: credit_total, paid_total, outstanding, orders_count,
 *          last_payment_date, next_payment_date (per plan, or null).
 */
function account_summary(PDO $pdo, int $customerId, ?string $accountType = null): array
{
    $credit = $pdo->prepare(
        'SELECT COALESCE(SUM(total),0) total, COUNT(*) cnt FROM credit_orders WHERE customer_id = ?'
    );
    $credit->execute([$customerId]);
    $c = $credit->fetch();

    $paid = $pdo->prepare(
        'SELECT COALESCE(SUM(amount),0) total, MAX(created_at) last FROM account_payments WHERE customer_id = ?'
    );
    $paid->execute([$customerId]);
    $p = $paid->fetch();

    $lastPayment = $p['last'] ?: null;

    // Next payment date is a best-effort convenience: last payment (or first
    // unpaid order date) + the plan interval. Only shown for weekly/monthly.
    $next = null;
    if ($accountType === 'weekly' || $accountType === 'monthly') {
        $anchor = $lastPayment;
        if (!$anchor) {
            $firstOrder = $pdo->prepare(
                "SELECT MIN(created_at) FROM credit_orders WHERE customer_id = ? AND status <> 'paid'"
            );
            $firstOrder->execute([$customerId]);
            $anchor = $firstOrder->fetchColumn() ?: null;
        }
        if ($anchor) {
            $interval = $accountType === 'weekly' ? '+7 days' : '+1 month';
            $next = date('Y-m-d', strtotime($anchor . ' ' . $interval));
        }
    }

    return [
        'credit_total'      => round((float) $c['total'], 2),
        'orders_count'      => (int) $c['cnt'],
        'paid_total'        => round((float) $p['total'], 2),
        'outstanding'       => account_outstanding_balance($pdo, $customerId),
        'last_payment_date' => $lastPayment,
        'next_payment_date' => $next,
    ];
}

/**
 * Record a customer account payment as an atomic transaction:
 *   1. Allocate the amount across the customer's oldest unpaid/partial credit
 *      orders (FIFO), updating each order's amount_paid + status.
 *   2. Insert an account_payments history row (with previous/remaining balance
 *      and the staff member who received it).
 *   3. Insert ONE `sales` row (entry_type = 'account_payment') so the received
 *      amount flows into Today's Sales / revenue reports — with no line items,
 *      so product & profit reports are unaffected.
 *
 * Caller must have already validated permission and CSRF.
 * Returns ['previous_balance','remaining_balance','sale_id','payment_id','receipt_no'].
 * Throws RuntimeException on validation problems.
 */
function record_account_payment(
    PDO $pdo,
    int $customerId,
    float $amount,
    string $method,
    int $staffId,
    string $note = ''
): array {
    $amount = round($amount, 2);
    if ($amount <= 0) {
        throw new RuntimeException('Payment amount must be greater than zero.');
    }
    $validMethods = ['Cash', 'M-Pesa', 'Card'];
    if (!in_array($method, $validMethods, true)) {
        throw new RuntimeException('Invalid payment method.');
    }

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        // Confirm the customer exists and lock their open credit orders.
        $custStmt = $pdo->prepare('SELECT id, name FROM customers WHERE id = ? FOR UPDATE');
        $custStmt->execute([$customerId]);
        $customer = $custStmt->fetch();
        if (!$customer) {
            throw new RuntimeException('Selected customer was not found.');
        }

        $ordersStmt = $pdo->prepare(
            "SELECT id, total, amount_paid FROM credit_orders
             WHERE customer_id = ? AND status <> 'paid'
             ORDER BY created_at ASC, id ASC
             FOR UPDATE"
        );
        $ordersStmt->execute([$customerId]);
        $orders = $ordersStmt->fetchAll();

        $previousBalance = 0.0;
        foreach ($orders as $o) {
            $previousBalance += (float) $o['total'] - (float) $o['amount_paid'];
        }
        $previousBalance = round($previousBalance, 2);

        if ($previousBalance <= 0) {
            throw new RuntimeException('This customer has no outstanding balance.');
        }
        if ($amount > $previousBalance + 0.001) {
            throw new RuntimeException(
                'Payment (' . money($amount) . ') exceeds the outstanding balance (' . money($previousBalance) . ').'
            );
        }

        // FIFO allocation across the oldest orders first.
        $remainingToApply = $amount;
        $updateOrder = $pdo->prepare(
            'UPDATE credit_orders SET amount_paid = ?, status = ?, paid_at = ? WHERE id = ?'
        );
        foreach ($orders as $o) {
            if ($remainingToApply <= 0.001) {
                break;
            }
            $orderRemaining = round((float) $o['total'] - (float) $o['amount_paid'], 2);
            if ($orderRemaining <= 0) {
                continue;
            }
            $applied     = min($remainingToApply, $orderRemaining);
            $newPaid     = round((float) $o['amount_paid'] + $applied, 2);
            $fullyPaid   = $newPaid + 0.001 >= (float) $o['total'];
            $newStatus   = $fullyPaid ? 'paid' : 'partial';
            $paidAt      = $fullyPaid ? date('Y-m-d H:i:s') : null;
            $updateOrder->execute([$newPaid, $newStatus, $paidAt, $o['id']]);
            $remainingToApply = round($remainingToApply - $applied, 2);
        }

        $remainingBalance = round($previousBalance - $amount, 2);

        // Revenue row in `sales` — this is what makes the received money appear
        // in Today's Sales. No sale_items are written, so item-level reports
        // (product/profit/waiter) are untouched.
        $receiptNo = 'PAY-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        $saleStmt = $pdo->prepare(
            'INSERT INTO sales
               (receipt_no, user_id, customer_id, subtotal, total, paid, payment_method, note, entry_type)
             VALUES (?,?,?,?,?,?,?,?,?)'
        );
        $saleNote = 'Account payment — ' . $customer['name'] . ($note !== '' ? ' (' . $note . ')' : '');
        $saleStmt->execute([
            $receiptNo, $staffId, $customerId, $amount, $amount, $amount, $method,
            mb_substr($saleNote, 0, 255), 'account_payment'
        ]);
        $saleId = (int) $pdo->lastInsertId();

        // Payment history row.
        $payStmt = $pdo->prepare(
            'INSERT INTO account_payments
               (customer_id, user_id, sale_id, amount, payment_method, previous_balance, remaining_balance, note)
             VALUES (?,?,?,?,?,?,?,?)'
        );
        $payStmt->execute([
            $customerId, $staffId, $saleId, $amount, $method,
            $previousBalance, $remainingBalance, mb_substr($note, 0, 255) ?: null
        ]);
        $paymentId = (int) $pdo->lastInsertId();

        if ($ownTransaction) {
            $pdo->commit();
        }

        return [
            'previous_balance'  => $previousBalance,
            'remaining_balance' => $remainingBalance,
            'sale_id'           => $saleId,
            'payment_id'        => $paymentId,
            'receipt_no'        => $receiptNo,
        ];
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
