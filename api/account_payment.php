<?php
/**
 * Receive a payment against a customer's outstanding account balance.
 *
 * Full or partial payments are allowed. The heavy lifting (FIFO allocation,
 * balance math, sales revenue row, history row) lives in includes/accounts.php
 * so the page and this API stay in lock-step.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/accounts.php';
require_permission('account_payment');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'Invalid request method.'], 405);
}
if (!csrf_verify($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    json_out(['ok' => false, 'error' => 'Invalid security token. Refresh the page.'], 419);
}

$input = json_decode(file_get_contents('php://input'), true) ?: $_POST;

$customerId = (int) ($input['customer_id'] ?? 0);
$amount     = (float) ($input['amount'] ?? 0);
$method     = (string) ($input['payment_method'] ?? 'Cash');
$note       = mb_substr(trim((string) ($input['note'] ?? '')), 0, 255);

if (!$customerId) {
    json_out(['ok' => false, 'error' => 'Customer is required.'], 422);
}

$pdo = db();

try {
    $result = record_account_payment($pdo, $customerId, $amount, $method, (int) current_user()['id'], $note);

    audit('account_payment', sprintf(
        'Received %s from customer #%d — balance %s -> %s',
        number_format($amount, 2), $customerId,
        number_format($result['previous_balance'], 2),
        number_format($result['remaining_balance'], 2)
    ));

    json_out([
        'ok'                => true,
        'previous_balance'  => $result['previous_balance'],
        'remaining_balance' => $result['remaining_balance'],
        'receipt_no'        => $result['receipt_no'],
    ]);
} catch (RuntimeException $e) {
    json_out(['ok' => false, 'error' => $e->getMessage()], 400);
} catch (Throwable $e) {
    error_log('Account payment failed: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'The payment could not be recorded. Please retry.'], 500);
}
