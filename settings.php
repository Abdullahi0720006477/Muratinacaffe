<?php
require_once __DIR__ . '/includes/auth.php';
require_permission('settings'); // managers only

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? 'save_settings';

    if ($action === 'change_password') {
        // Logged-in manager changes their own password
        $me = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $me->execute([current_user()['id']]);
        $hash = $me->fetchColumn();
        $cur  = $_POST['current_password'] ?? '';
        $new  = $_POST['new_password'] ?? '';
        if (!password_verify($cur, $hash)) {
            flash('Current password is incorrect.', 'error');
        } elseif (strlen($new) < 6) {
            flash('New password must be at least 6 characters.', 'error');
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_BCRYPT), current_user()['id']]);
            audit('password_change', 'Manager changed own password');
            flash('Your password has been updated.');
        }
        redirect('settings.php#security');

    } elseif ($action === 'set_pin') {
        // Set / change the manager's own login passcode (PIN)
        $pin = trim($_POST['manager_pin'] ?? '');
        if (!preg_match('/^\d{4,8}$/', $pin)) {
            flash('Manager passcode must be 4–8 digits.', 'error');
        } elseif (passcode_in_use($pin, (int) current_user()['id'])) {
            flash('That passcode is already used by another staff member.', 'error');
        } else {
            $pdo->prepare('UPDATE users SET passcode = ? WHERE id = ?')
                ->execute([password_hash($pin, PASSWORD_BCRYPT), current_user()['id']]);
            audit('manager_pin', 'Manager passcode updated');
            flash('Manager passcode updated.');
        }
        redirect('settings.php#security');

    } elseif ($action === 'set_delete_password') {
        // Set / change the dedicated Order Deletion Password (independent of login).
        $new = (string) ($_POST['delete_password'] ?? '');
        if (strlen($new) < 4) {
            flash('Order deletion password must be at least 4 characters.', 'error');
        } else {
            $pdo->prepare('UPDATE settings SET order_delete_password_hash = ? WHERE id = 1')
                ->execute([password_hash($new, PASSWORD_BCRYPT)]);
            audit('order_delete_pw_set', 'Order deletion password set/updated');
            flash('Order deletion password saved.');
        }
        redirect('settings.php#security');

    } elseif ($action === 'clear_delete_password') {
        // Remove the dedicated Order Deletion Password.
        $pdo->prepare('UPDATE settings SET order_delete_password_hash = NULL WHERE id = 1')->execute();
        audit('order_delete_pw_clear', 'Order deletion password removed');
        flash('Order deletion password removed. Deletion now falls back to the manager account password.');
        redirect('settings.php#security');

    } else {
        // Save all company / sales / receipt settings
        $logo = $_POST['existing_logo'] ?? null;
        if (!empty($_FILES['logo']['name']) && is_uploaded_file($_FILES['logo']['tmp_name'])) {
            $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'svg'], true)) {
                $fn = 'logo_' . time() . '.' . $ext;
                move_uploaded_file($_FILES['logo']['tmp_name'], UPLOAD_DIR . '/logo/' . $fn);
                $logo = 'uploads/logo/' . $fn;
            }
        }

        $pdo->prepare(
            'UPDATE settings SET
                company_name=?, logo=?, currency=?, tax_rate=?, service_charge=?, loyalty_rate=?, waiter_commission_rate=?,
                low_stock_default=?, address=?, phone=?, email=?, kra_pin=?, default_theme=?, session_timeout=?,
                receipt_name=?, receipt_header_note=?, receipt_footer=?, receipt_width=?,
                receipt_show_logo=?, receipt_show_tax=?, receipt_show_served=?, receipt_show_customer=?,
                receipt_show_table=?, receipt_show_phone=?, receipt_show_kra=?, receipt_show_payment_method=?,
                mpesa_paybill=?, mpesa_account=?, mpesa_number_size=?
             WHERE id=1'
        )->execute([
            trim($_POST['company_name']), $logo, trim($_POST['currency']),
            (float) $_POST['tax_rate'], (float) $_POST['service_charge'], max(1, (int) $_POST['loyalty_rate']), (float) $_POST['waiter_commission_rate'],
            max(0, (int) $_POST['low_stock_default']), trim($_POST['address']), trim($_POST['phone']),
            trim($_POST['email']), trim($_POST['kra_pin']),
            $_POST['default_theme'] === 'dark' ? 'dark' : 'light', max(1, (int) $_POST['session_timeout']),
            trim($_POST['receipt_name']), trim($_POST['receipt_header_note']), trim($_POST['receipt_footer']),
            $_POST['receipt_width'] === '58' ? '58' : '80',
            isset($_POST['receipt_show_logo']) ? 1 : 0,
            isset($_POST['receipt_show_tax']) ? 1 : 0,
            isset($_POST['receipt_show_served']) ? 1 : 0,
            isset($_POST['receipt_show_customer']) ? 1 : 0,
            isset($_POST['receipt_show_table']) ? 1 : 0,
            isset($_POST['receipt_show_phone']) ? 1 : 0,
            isset($_POST['receipt_show_kra']) ? 1 : 0,
            isset($_POST['receipt_show_payment_method']) ? 1 : 0,
            // Only the Receipt tab posts these; other tabs keep the saved value.
            trim($_POST['mpesa_paybill'] ?? (settings()['mpesa_paybill'] ?? '')),
            trim($_POST['mpesa_account'] ?? (settings()['mpesa_account'] ?? '')),
            max(12, min(48, (int) ($_POST['mpesa_number_size'] ?? (settings()['mpesa_number_size'] ?? 22)))),
        ]);
        audit('settings_update', 'Company settings updated');
        flash('Settings saved.');
        redirect('settings.php');
    }
}

$s = settings();
$hasPin = !empty($s) && db()->query('SELECT passcode FROM users WHERE id = ' . (int) current_user()['id'])->fetchColumn();
$hasDeletePw = !empty($s['order_delete_password_hash']);
$pageTitle = 'Settings';
$activeNav = 'settings';
require __DIR__ . '/includes/header.php';
?>

<div class="mb-3">
    <h4 class="fw-bold mb-1 text-brand"><i class="fa-solid fa-gear me-2"></i> System & Business Settings</h4>
    <small class="text-muted">Configure store profile, sales tax, loyalty, receipt layout, and security options.</small>
</div>

<ul class="nav nav-pills settings-tabs mb-3" id="settingsTabs" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tab-general"><i class="fa-solid fa-building me-1"></i> Business & Store</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-sales"><i class="fa-solid fa-percent me-1"></i> Sales, Tax & Loyalty</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-receipt"><i class="fa-solid fa-receipt me-1"></i> Thermal Receipt</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-security"><i class="fa-solid fa-shield-halved me-1"></i> Security & Passcode</button></li>
</ul>

<div class="tab-content" id="settingsTabContent">
    <!-- ============ Tab 1: General Business ============ -->
    <div class="tab-pane fade show active" id="tab-general">
        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_settings">
            <input type="hidden" name="existing_logo" value="<?= e($s['logo'] ?? '') ?>">

            <div class="card border-0 shadow-sm"><div class="card-body row g-3 p-3">
                <h5 class="section-title mb-0 text-brand"><i class="fa-solid fa-building me-1"></i> Business / Company Details</h5>
                <div class="col-md-6"><label class="form-label fw-semibold">System / Company Name</label>
                    <input name="company_name" class="form-control" value="<?= e($s['company_name'] ?? '') ?>" required></div>
                <div class="col-md-3"><label class="form-label fw-semibold">Currency Symbol</label>
                    <input name="currency" class="form-control" value="<?= e($s['currency'] ?? 'KSh') ?>"></div>
                <div class="col-md-3"><label class="form-label fw-semibold">KRA / Tax PIN</label>
                    <input name="kra_pin" class="form-control" value="<?= e($s['kra_pin'] ?? '') ?>" placeholder="P0512…"></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Phone Number</label>
                    <input name="phone" class="form-control" value="<?= e($s['phone'] ?? '') ?>"></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Email Address</label>
                    <input type="email" name="email" class="form-control" value="<?= e($s['email'] ?? '') ?>"></div>
                <div class="col-12"><label class="form-label fw-semibold">Store Address</label>
                    <input name="address" class="form-control" value="<?= e($s['address'] ?? '') ?>"></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Default Theme (Day / Night)</label>
                    <select name="default_theme" class="form-select">
                        <option value="light" <?= ($s['default_theme'] ?? '') === 'light' ? 'selected' : '' ?>>☀️ Day (Light)</option>
                        <option value="dark"  <?= ($s['default_theme'] ?? '') === 'dark'  ? 'selected' : '' ?>>🌙 Night (Dark)</option>
                    </select></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Company Logo</label>
                    <input type="file" name="logo" class="form-control" accept="image/*">
                    <?php if (!empty($s['logo'])): ?><small class="text-muted">Current logo: <?= e($s['logo']) ?></small><?php endif; ?></div>
            </div></div>

            <!-- M-Pesa Paybill/Till now lives on the Thermal Receipt tab (next to the size control & preview). -->

            <!-- Pass-through values for required fields on other tabs -->
            <input type="hidden" name="tax_rate" value="<?= e($s['tax_rate'] ?? 16) ?>">
            <input type="hidden" name="service_charge" value="<?= e($s['service_charge'] ?? 0) ?>">
            <input type="hidden" name="loyalty_rate" value="<?= e($s['loyalty_rate'] ?? 100) ?>">
            <input type="hidden" name="waiter_commission_rate" value="<?= e($s['waiter_commission_rate'] ?? 10) ?>">
            <input type="hidden" name="low_stock_default" value="<?= e($s['low_stock_default'] ?? 5) ?>">
            <input type="hidden" name="session_timeout" value="<?= e($s['session_timeout'] ?? 30) ?>">
            <input type="hidden" name="receipt_name" value="<?= e($s['receipt_name'] ?? '') ?>">
            <input type="hidden" name="receipt_header_note" value="<?= e($s['receipt_header_note'] ?? '') ?>">
            <input type="hidden" name="receipt_footer" value="<?= e($s['receipt_footer'] ?? '') ?>">
            <input type="hidden" name="receipt_width" value="<?= e($s['receipt_width'] ?? '80') ?>">
            <?php if (($s['receipt_show_logo'] ?? 1)): ?><input type="hidden" name="receipt_show_logo" value="1"><?php endif; ?>
            <?php if (($s['receipt_show_tax'] ?? 1)): ?><input type="hidden" name="receipt_show_tax" value="1"><?php endif; ?>
            <?php if (($s['receipt_show_served'] ?? 1)): ?><input type="hidden" name="receipt_show_served" value="1"><?php endif; ?>
            <?php if (($s['receipt_show_customer'] ?? 1)): ?><input type="hidden" name="receipt_show_customer" value="1"><?php endif; ?>
            <?php if (($s['receipt_show_table'] ?? 1)): ?><input type="hidden" name="receipt_show_table" value="1"><?php endif; ?>
            <?php if (($s['receipt_show_phone'] ?? 1)): ?><input type="hidden" name="receipt_show_phone" value="1"><?php endif; ?>
            <?php if (($s['receipt_show_kra'] ?? 1)): ?><input type="hidden" name="receipt_show_kra" value="1"><?php endif; ?>
            <?php if (($s['receipt_show_payment_method'] ?? 1)): ?><input type="hidden" name="receipt_show_payment_method" value="1"><?php endif; ?>

            <div class="text-end mt-3">
                <button type="submit" class="btn btn-brand btn-lg px-4 shadow-sm"><i class="fa-solid fa-floppy-disk me-1"></i> Save Settings</button>
            </div>
        </form>
    </div>

    <!-- ============ Tab 2: Sales & Tax ============ -->
    <div class="tab-pane fade" id="tab-sales">
        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_settings">
            <input type="hidden" name="existing_logo" value="<?= e($s['logo'] ?? '') ?>">
            <input type="hidden" name="company_name" value="<?= e($s['company_name'] ?? '') ?>">
            <input type="hidden" name="currency" value="<?= e($s['currency'] ?? 'KSh') ?>">
            <input type="hidden" name="kra_pin" value="<?= e($s['kra_pin'] ?? '') ?>">
            <input type="hidden" name="phone" value="<?= e($s['phone'] ?? '') ?>">
            <input type="hidden" name="email" value="<?= e($s['email'] ?? '') ?>">
            <input type="hidden" name="address" value="<?= e($s['address'] ?? '') ?>">
            <input type="hidden" name="default_theme" value="<?= e($s['default_theme'] ?? 'light') ?>">

            <div class="card border-0 shadow-sm"><div class="card-body row g-3 p-3">
                <h5 class="section-title mb-0 text-brand"><i class="fa-solid fa-percent me-1"></i> Sales, Tax &amp; Loyalty Configuration</h5>
                <div class="col-md-3"><label class="form-label fw-semibold">VAT Tax Rate (%)</label>
                    <input type="number" step="0.01" name="tax_rate" class="form-control" value="<?= e($s['tax_rate'] ?? 16) ?>"></div>
                <div class="col-md-3"><label class="form-label fw-semibold">Service Charge (%)</label>
                    <input type="number" step="0.01" name="service_charge" class="form-control" value="<?= e($s['service_charge'] ?? 0) ?>"></div>
                <div class="col-md-3"><label class="form-label fw-semibold">Loyalty: spend per 1 point</label>
                    <input type="number" name="loyalty_rate" class="form-control" value="<?= e($s['loyalty_rate'] ?? 100) ?>"></div>
                <div class="col-md-3"><label class="form-label fw-semibold">Waiter Commission (%)</label>
                    <input type="number" step="0.01" name="waiter_commission_rate" class="form-control" value="<?= e($s['waiter_commission_rate'] ?? 10) ?>"></div>
                <div class="col-md-4"><label class="form-label fw-semibold">Default Low-Stock Threshold</label>
                    <input type="number" name="low_stock_default" class="form-control" value="<?= e($s['low_stock_default'] ?? 5) ?>"></div>
                <div class="col-md-4"><label class="form-label fw-semibold">Session Timeout (minutes)</label>
                    <input type="number" name="session_timeout" class="form-control" value="<?= e($s['session_timeout'] ?? 30) ?>"></div>
                <div class="col-12"><small class="text-muted">Service charge is added to every order alongside VAT. Loyalty: 1 point earned per <?= e($s['loyalty_rate'] ?? 100) ?> spent.</small></div>
            </div></div>

            <input type="hidden" name="receipt_name" value="<?= e($s['receipt_name'] ?? '') ?>">
            <input type="hidden" name="receipt_header_note" value="<?= e($s['receipt_header_note'] ?? '') ?>">
            <input type="hidden" name="receipt_footer" value="<?= e($s['receipt_footer'] ?? '') ?>">
            <input type="hidden" name="receipt_width" value="<?= e($s['receipt_width'] ?? '80') ?>">
            <?php if (($s['receipt_show_logo'] ?? 1)): ?><input type="hidden" name="receipt_show_logo" value="1"><?php endif; ?>
            <?php if (($s['receipt_show_tax'] ?? 1)): ?><input type="hidden" name="receipt_show_tax" value="1"><?php endif; ?>
            <?php if (($s['receipt_show_served'] ?? 1)): ?><input type="hidden" name="receipt_show_served" value="1"><?php endif; ?>
            <?php if (($s['receipt_show_customer'] ?? 1)): ?><input type="hidden" name="receipt_show_customer" value="1"><?php endif; ?>
            <?php if (($s['receipt_show_table'] ?? 1)): ?><input type="hidden" name="receipt_show_table" value="1"><?php endif; ?>
            <?php if (($s['receipt_show_phone'] ?? 1)): ?><input type="hidden" name="receipt_show_phone" value="1"><?php endif; ?>
            <?php if (($s['receipt_show_kra'] ?? 1)): ?><input type="hidden" name="receipt_show_kra" value="1"><?php endif; ?>
            <?php if (($s['receipt_show_payment_method'] ?? 1)): ?><input type="hidden" name="receipt_show_payment_method" value="1"><?php endif; ?>

            <div class="text-end mt-3">
                <button type="submit" class="btn btn-brand btn-lg px-4 shadow-sm"><i class="fa-solid fa-floppy-disk me-1"></i> Save Settings</button>
            </div>
        </form>
    </div>

    <!-- ============ Tab 3: Receipt Settings ============ -->
    <div class="tab-pane fade" id="tab-receipt">
        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_settings">
            <input type="hidden" name="existing_logo" value="<?= e($s['logo'] ?? '') ?>">
            <input type="hidden" name="company_name" value="<?= e($s['company_name'] ?? '') ?>">
            <input type="hidden" name="currency" value="<?= e($s['currency'] ?? 'KSh') ?>">
            <input type="hidden" name="kra_pin" value="<?= e($s['kra_pin'] ?? '') ?>">
            <input type="hidden" name="phone" value="<?= e($s['phone'] ?? '') ?>">
            <input type="hidden" name="email" value="<?= e($s['email'] ?? '') ?>">
            <input type="hidden" name="address" value="<?= e($s['address'] ?? '') ?>">
            <input type="hidden" name="default_theme" value="<?= e($s['default_theme'] ?? 'light') ?>">
            <input type="hidden" name="tax_rate" value="<?= e($s['tax_rate'] ?? 16) ?>">
            <input type="hidden" name="service_charge" value="<?= e($s['service_charge'] ?? 0) ?>">
            <input type="hidden" name="loyalty_rate" value="<?= e($s['loyalty_rate'] ?? 100) ?>">
            <input type="hidden" name="waiter_commission_rate" value="<?= e($s['waiter_commission_rate'] ?? 10) ?>">
            <input type="hidden" name="low_stock_default" value="<?= e($s['low_stock_default'] ?? 5) ?>">
            <input type="hidden" name="session_timeout" value="<?= e($s['session_timeout'] ?? 30) ?>">

<?php
            // Sample data for the live preview (real store details, dummy order).
            $pvName    = $s['receipt_name'] ?: ($s['company_name'] ?? 'Muratina Café');
            $pvTaxRate = (float) ($s['tax_rate'] ?? 16);
            $pvSvcRate = (float) ($s['service_charge'] ?? 0);
            $pvSub     = 950.00;
            // VAT included in price (not added on top).
            $pvTax     = $pvTaxRate > 0 ? round($pvSub - $pvSub / (1 + $pvTaxRate / 100), 2) : 0;
            $pvSvc     = round($pvSub * $pvSvcRate / 100, 2);
            $pvTotal   = $pvSub + $pvSvc;
            $w58 = ($s['receipt_width'] ?? '80') === '58';
            $sw = fn($k) => ($s[$k] ?? 1) ? '' : 'display:none';
            $ck = fn($k) => ($s[$k] ?? 1) ? 'checked' : '';
            ?>
            <div class="row g-3">
                <!-- ---------- Controls ---------- -->
                <div class="col-lg-7">
                    <div class="card border-0 shadow-sm mb-3"><div class="card-body p-3">
                        <h6 class="text-brand fw-bold mb-3"><i class="fa-solid fa-heading me-1"></i> Header &amp; Paper</h6>
                        <div class="row g-3">
                            <div class="col-md-7"><label class="form-label fw-semibold">Receipt Title / Header Name</label>
                                <input name="receipt_name" class="form-control" value="<?= e($s['receipt_name'] ?? '') ?>" placeholder="Defaults to company name"></div>
                            <div class="col-md-5"><label class="form-label fw-semibold">Paper Width</label>
                                <select name="receipt_width" class="form-select">
                                    <option value="80" <?= ($s['receipt_width'] ?? '80') === '80' ? 'selected' : '' ?>>80 mm Standard Thermal</option>
                                    <option value="58" <?= ($s['receipt_width'] ?? '80') === '58' ? 'selected' : '' ?>>58 mm Small Thermal</option>
                                </select></div>
                            <div class="col-12"><label class="form-label fw-semibold">Header Note (e.g. TILL No / VAT Reg / Wifi Pass)</label>
                                <input name="receipt_header_note" class="form-control" value="<?= e($s['receipt_header_note'] ?? '') ?>" placeholder="Optional line under the store details"></div>
                            <div class="col-12"><label class="form-label fw-semibold">Footer Thank You Message</label>
                                <input name="receipt_footer" class="form-control" value="<?= e($s['receipt_footer'] ?? '') ?>"></div>
                            <div class="col-md-6"><label class="form-label fw-semibold">M-Pesa Paybill / Till Number</label>
                                <input name="mpesa_paybill" class="form-control" value="<?= e($s['mpesa_paybill'] ?? '') ?>" placeholder="e.g. 5475355 — printed on the receipt"></div>
                            <div class="col-md-6"><label class="form-label fw-semibold">Account No. <span class="text-muted">(optional)</span></label>
                                <input name="mpesa_account" class="form-control" value="<?= e($s['mpesa_account'] ?? '') ?>" placeholder="Leave blank for Buy Goods / Till"></div>
                            <div class="col-12">
                                <label class="form-label fw-semibold">Till / Paybill number size on receipt</label>
                                <div class="d-flex align-items-center gap-2">
                                    <button type="button" class="btn btn-outline-secondary" id="numMinus" title="Smaller"><i class="fa-solid fa-minus"></i></button>
                                    <span id="numSizeLabel" class="fw-bold" style="min-width:60px;text-align:center"><?= (int) ($s['mpesa_number_size'] ?? 22) ?> px</span>
                                    <button type="button" class="btn btn-outline-secondary" id="numPlus" title="Larger"><i class="fa-solid fa-plus"></i></button>
                                    <input type="hidden" name="mpesa_number_size" id="numSize" value="<?= (int) ($s['mpesa_number_size'] ?? 22) ?>">
                                    <small class="text-muted ms-2">Makes the Till number bigger or smaller on the receipt. Applies when a Paybill/Till is set.</small>
                                </div>
                            </div>
                        </div>
                    </div></div>

                    <div class="card border-0 shadow-sm"><div class="card-body p-3">
                        <h6 class="text-brand fw-bold mb-1"><i class="fa-solid fa-sliders me-1"></i> Show / Hide Sections</h6>
                        <p class="text-muted small mb-3">Toggle a row to see it appear or disappear on the preview instantly.</p>

                        <div class="text-uppercase text-muted small fw-bold mb-1">Header</div>
                        <label class="rcpt-toggle"><span><i class="fa-solid fa-mug-hot me-2 text-muted"></i>Logo / Icon Header</span>
                            <span class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" name="receipt_show_logo" <?= $ck('receipt_show_logo') ?>></span></label>
                        <label class="rcpt-toggle"><span><i class="fa-solid fa-location-dot me-2 text-muted"></i>Store Phone / Address</span>
                            <span class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" name="receipt_show_phone" <?= $ck('receipt_show_phone') ?>></span></label>
                        <label class="rcpt-toggle"><span><i class="fa-solid fa-id-card me-2 text-muted"></i>KRA Tax PIN</span>
                            <span class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" name="receipt_show_kra" <?= $ck('receipt_show_kra') ?>></span></label>

                        <div class="text-uppercase text-muted small fw-bold mb-1 mt-3">Order Details</div>
                        <label class="rcpt-toggle"><span><i class="fa-solid fa-chair me-2 text-muted"></i>Table Number</span>
                            <span class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" name="receipt_show_table" <?= $ck('receipt_show_table') ?>></span></label>
                        <label class="rcpt-toggle"><span><i class="fa-solid fa-user-clock me-2 text-muted"></i>Served By (Staff &amp; Waiter)</span>
                            <span class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" name="receipt_show_served" <?= $ck('receipt_show_served') ?>></span></label>
                        <label class="rcpt-toggle"><span><i class="fa-solid fa-user me-2 text-muted"></i>Customer Name</span>
                            <span class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" name="receipt_show_customer" <?= $ck('receipt_show_customer') ?>></span></label>

                        <div class="text-uppercase text-muted small fw-bold mb-1 mt-3">Totals</div>
                        <label class="rcpt-toggle"><span><i class="fa-solid fa-percent me-2 text-muted"></i>Tax Breakdown Line</span>
                            <span class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" name="receipt_show_tax" <?= $ck('receipt_show_tax') ?>></span></label>
                        <label class="rcpt-toggle"><span><i class="fa-solid fa-money-bill me-2 text-muted"></i>Payment Method</span>
                            <span class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" name="receipt_show_payment_method" <?= $ck('receipt_show_payment_method') ?>></span></label>
                    </div></div>

                    <div class="text-end mt-3">
                        <button type="submit" class="btn btn-brand btn-lg px-4 shadow-sm"><i class="fa-solid fa-floppy-disk me-1"></i> Save Settings</button>
                    </div>
                </div>

                <!-- ---------- Live preview ---------- -->
                <div class="col-lg-5">
                    <div class="rcpt-preview-wrap">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="text-brand fw-bold mb-0"><i class="fa-solid fa-eye me-1"></i> Live Preview</h6>
                            <span class="badge-soft badge-warn">Sample data</span>
                        </div>
                        <div class="rcpt-paper">
                            <div class="rcpt-preview <?= $w58 ? 'w58' : 'w80' ?>" id="rcptPreview">
                                <div id="pvLogo" style="<?= $sw('receipt_show_logo') ?>">
                                    <div class="rp-logo"><i class="fa-solid fa-mug-hot"></i></div>
                                    <div class="rp-center rp-title" id="pvTitle"><?= e($pvName) ?></div>
                                </div>
                                <div id="pvContact" class="rp-center rp-muted" style="<?= $sw('receipt_show_phone') ?>">
                                    <div><?= e($s['address'] ?? '') ?></div>
                                    <div><?= e($s['phone'] ?? '') ?></div>
                                    <div><?= e($s['email'] ?? '') ?></div>
                                </div>
                                <div id="pvKra" class="rp-center rp-muted" style="<?= (($s['receipt_show_kra'] ?? 1) && !empty($s['kra_pin'])) ? '' : 'display:none' ?>">PIN: <?= e($s['kra_pin'] ?? '') ?></div>
                                <div id="pvNoteRow" class="rp-center rp-muted" style="<?= !empty($s['receipt_header_note']) ? '' : 'display:none' ?>"><span id="pvNote"><?= e($s['receipt_header_note'] ?? '') ?></span></div>
                                <div class="rp-line"></div>
                                <table>
                                    <tr><td>Receipt #</td><td class="r">RCP-260825-8F3A2</td></tr>
                                    <tr><td>Date</td><td class="r"><?= e(date('d M Y H:i')) ?></td></tr>
                                    <tr id="pvTableRow" style="<?= $sw('receipt_show_table') ?>"><td>Table</td><td class="r"><strong>Table A5</strong></td></tr>
                                    <tr id="pvServedRow" style="<?= $sw('receipt_show_served') ?>"><td>Served by</td><td class="r">Brian Waiter (Waiter)</td></tr>
                                    <tr id="pvCashierRow" style="<?= $sw('receipt_show_served') ?>"><td>Cashier</td><td class="r">System Manager</td></tr>
                                    <tr id="pvCustomerRow" style="<?= $sw('receipt_show_customer') ?>"><td>Customer</td><td class="r">Abdullahi Muktar</td></tr>
                                </table>
                                <div class="rp-line"></div>
                                <table>
                                    <thead><tr><td><b>Item</b></td><td class="rp-center"><b>Qty</b></td><td class="r"><b>Total</b></td></tr></thead>
                                    <tbody>
                                        <tr><td>Cappuccino<br><small><?= money(250) ?></small></td><td class="rp-center">2</td><td class="r"><?= money(500) ?></td></tr>
                                        <tr><td>Beef Burger<br><small><?= money(450) ?></small></td><td class="rp-center">1</td><td class="r"><?= money(450) ?></td></tr>
                                    </tbody>
                                </table>
                                <div class="rp-line"></div>
                                <table>
                                    <tr><td>Subtotal</td><td class="r"><?= money($pvSub) ?></td></tr>
                                    <tr id="pvTaxRow" style="<?= $sw('receipt_show_tax') ?>"><td>VAT incl. (<?= e($pvTaxRate) ?>%)</td><td class="r"><?= money($pvTax) ?></td></tr>
                                    <?php if ($pvSvc > 0): ?><tr><td>Service Charge</td><td class="r"><?= money($pvSvc) ?></td></tr><?php endif; ?>
                                    <tr class="rp-total"><td>TOTAL</td><td class="r"><?= money($pvTotal) ?></td></tr>
                                    <tr id="pvPayRow" style="<?= $sw('receipt_show_payment_method') ?>"><td>Payment</td><td class="r">M-Pesa</td></tr>
                                </table>
                                <div class="rp-line"></div>
                                <div id="pvTillWrap" style="<?= !empty($s['mpesa_paybill']) ? '' : 'display:none' ?>">
                                    <div class="rp-center">PAY VIA M-PESA</div>
                                    <div class="rp-center">Paybill / Till</div>
                                    <div class="rp-center"><span id="pvTillNum" style="font-weight:bold;font-size:<?= (int) ($s['mpesa_number_size'] ?? 22) ?>px"><?= e($s['mpesa_paybill'] ?? '') ?></span></div>
                                    <div class="rp-center" id="pvTillAcctWrap" style="<?= !empty($s['mpesa_account']) ? '' : 'display:none' ?>">Acc: <span id="pvTillAcct"><?= e($s['mpesa_account'] ?? '') ?></span></div>
                                    <div class="rp-line"></div>
                                </div>
                                <div class="rp-center" id="pvFooter"><?= e($s['receipt_footer'] ?? 'Thank you!') ?></div>
                                <div class="rp-center" style="margin-top:.4rem">&#9733; &#9733; &#9733;</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <!-- ============ Tab 4: Security ============ -->
    <div class="tab-pane fade" id="tab-security">
        <div class="row g-3">
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm"><div class="card-body p-3">
                    <h5 class="section-title text-brand"><i class="fa-solid fa-key me-1"></i> Change Manager Password</h5>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="change_password">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Current Password</label>
                            <input type="password" name="current_password" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">New Password</label>
                            <input type="password" name="new_password" class="form-control" minlength="6" required>
                        </div>
                        <button type="submit" class="btn btn-brand w-100 fw-bold">Update Password</button>
                    </form>
                </div></div>
            </div>

            <div class="col-lg-6">
                <div class="card border-0 shadow-sm"><div class="card-body p-3">
                    <h5 class="section-title text-brand"><i class="fa-solid fa-id-badge me-1"></i> Manager Keypad Passcode (PIN)</h5>
                    <p class="text-muted small mb-2">Used for POS quick keypad login and authorizing staff actions.</p>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="set_pin">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">New Manager PIN <?= $hasPin ? '<span class="badge-soft badge-ok ms-1">PIN Active</span>' : '' ?></label>
                            <input name="manager_pin" class="form-control" inputmode="numeric" pattern="\d{4,8}" maxlength="8" placeholder="4–8 digits" required>
                        </div>
                        <button type="submit" class="btn btn-brand w-100 fw-bold">Save Manager PIN</button>
                    </form>
                </div></div>
            </div>

            <div class="col-lg-6">
                <div class="card border-0 shadow-sm"><div class="card-body p-3">
                    <h5 class="section-title text-brand"><i class="fa-solid fa-trash-can-arrow-up me-1"></i> Order Deletion Password</h5>
                    <p class="text-muted small mb-2">
                        A dedicated password required to delete an order on the Orders page. Only the
                        manager sets it — cashiers and waiters still cannot delete orders.
                        <?= $hasDeletePw
                            ? '<span class="badge-soft badge-ok ms-1">Configured</span>'
                            : '<span class="badge-soft badge-low ms-1">Not set — falls back to manager account password</span>' ?>
                    </p>
                    <form method="post" autocomplete="off">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="set_delete_password">
                        <div class="mb-3">
                            <label class="form-label fw-semibold"><?= $hasDeletePw ? 'Change' : 'Set' ?> Deletion Password</label>
                            <input type="password" name="delete_password" class="form-control" minlength="4" placeholder="At least 4 characters" required autocomplete="new-password">
                        </div>
                        <button type="submit" class="btn btn-brand w-100 fw-bold"><?= $hasDeletePw ? 'Update' : 'Set' ?> Deletion Password</button>
                    </form>
                    <?php if ($hasDeletePw): ?>
                    <form method="post" class="mt-2" onsubmit="return confirm('Remove the order deletion password? Deletion will then require the manager account password.')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="clear_delete_password">
                        <button type="submit" class="btn btn-outline-danger w-100"><i class="fa-solid fa-xmark me-1"></i> Remove Deletion Password</button>
                    </form>
                    <?php endif; ?>
                </div></div>
            </div>
        </div>
    </div>
</div>

<style>
#tab-receipt .rcpt-toggle{display:flex;justify-content:space-between;align-items:center;padding:.55rem .25rem;border-bottom:1px solid var(--border);cursor:pointer;margin:0;font-weight:500;}
#tab-receipt .rcpt-toggle:last-child{border-bottom:0;}
#tab-receipt .rcpt-preview-wrap{position:sticky;top:1rem;}
#tab-receipt .rcpt-paper{background:#cfc9c0;padding:1.25rem;border-radius:10px;display:flex;justify-content:center;overflow-x:auto;}
#tab-receipt .rcpt-preview{background:#fff;color:#111;font-family:'Courier New',Consolas,monospace;font-size:12px;line-height:1.45;padding:16px 14px;box-shadow:0 8px 26px rgba(0,0,0,.28);flex:0 0 auto;}
#tab-receipt .rcpt-preview.w80{width:300px;}
#tab-receipt .rcpt-preview.w58{width:230px;font-size:11px;}
#tab-receipt .rcpt-preview table{width:100%;border-collapse:collapse;}
#tab-receipt .rcpt-preview td{padding:1px 0;vertical-align:top;color:#111;}
#tab-receipt .rcpt-preview small{color:#555;}
#tab-receipt .rcpt-preview .r{text-align:right;}
#tab-receipt .rcpt-preview .rp-center{text-align:center;}
#tab-receipt .rcpt-preview .rp-title{font-weight:800;font-size:15px;margin:4px 0 2px;}
#tab-receipt .rcpt-preview .rp-muted{color:#333;font-size:11px;}
#tab-receipt .rcpt-preview .rp-line{border-top:1px dashed #9a9a9a;margin:7px 0;}
#tab-receipt .rcpt-preview .rp-total{font-weight:800;font-size:1.12em;}
#tab-receipt .rcpt-preview .rp-total td{border-top:1px solid #111;border-bottom:1px solid #111;padding:3px 0;}
#tab-receipt .rcpt-preview .rp-logo{width:46px;height:46px;border-radius:50%;background:#b5651d;color:#fff;display:flex;align-items:center;justify-content:center;margin:0 auto;font-size:20px;}
</style>
<script>
document.addEventListener('DOMContentLoaded', () => {
    if (location.hash) {
        const btn = document.querySelector('[data-bs-target="#tab-' + location.hash.slice(1) + '"]');
        if (btn) new bootstrap.Tab(btn).show();
    }
});

// ---- Live thermal-receipt preview ----
(function () {
    const pane = document.getElementById('tab-receipt');
    if (!pane) return;
    const form = pane.querySelector('form');
    const preview = document.getElementById('rcptPreview');
    const q = n => form.querySelector('[name="' + n + '"]');
    const show = (id, on) => { const el = document.getElementById(id); if (el) el.style.display = on ? '' : 'none'; };
    const txt = (id, val, fb) => { const el = document.getElementById(id); if (el) el.textContent = (val && val.trim()) ? val : fb; };
    const companyName = <?= json_encode($s['company_name'] ?? 'Muratina Café') ?>;
    const hasKra = <?= !empty($s['kra_pin']) ? 'true' : 'false' ?>;

    function render() {
        txt('pvTitle', q('receipt_name').value, companyName);
        const note = q('receipt_header_note').value;
        txt('pvNote', note, '');
        show('pvNoteRow', !!note.trim());
        txt('pvFooter', q('receipt_footer').value, 'Thank you!');
        show('pvLogo', q('receipt_show_logo').checked);
        show('pvContact', q('receipt_show_phone').checked);
        show('pvKra', q('receipt_show_kra').checked && hasKra);
        show('pvTableRow', q('receipt_show_table').checked);
        show('pvServedRow', q('receipt_show_served').checked);
        show('pvCashierRow', q('receipt_show_served').checked);
        show('pvCustomerRow', q('receipt_show_customer').checked);
        show('pvTaxRow', q('receipt_show_tax').checked);
        show('pvPayRow', q('receipt_show_payment_method').checked);
        const w = q('receipt_width').value;
        preview.classList.toggle('w58', w === '58');
        preview.classList.toggle('w80', w !== '58');
        // Till/Paybill shows as a big centered block above the footer, sized by +/-.
        const pb = pbInput ? pbInput.value.trim() : '';
        const pa = paInput ? paInput.value.trim() : '';
        const size = parseInt(numSize.value) || 22;
        show('pvTillWrap', !!pb);
        if (pb) {
            const numEl = document.getElementById('pvTillNum');
            numEl.textContent = pb;
            numEl.style.fontSize = size + 'px';
        }
        show('pvTillAcctWrap', !!(pb && pa));
        if (pa) document.getElementById('pvTillAcct').textContent = pa;
    }
    const pbInput = form.querySelector('[name="mpesa_paybill"]');
    const paInput = form.querySelector('[name="mpesa_account"]');
    const numSize = document.getElementById('numSize');
    const numLabel = document.getElementById('numSizeLabel');
    function setSize(px) { px = Math.max(12, Math.min(48, px)); numSize.value = px; numLabel.textContent = px + ' px'; render(); }
    const nm = document.getElementById('numMinus'); if (nm) nm.addEventListener('click', () => setSize((parseInt(numSize.value) || 22) - 2));
    const npl = document.getElementById('numPlus'); if (npl) npl.addEventListener('click', () => setSize((parseInt(numSize.value) || 22) + 2));
    pane.querySelectorAll('input, select, textarea').forEach(el => {
        el.addEventListener('input', render);
        el.addEventListener('change', render);
    });
    [pbInput, paInput].forEach(el => {
        if (el) { el.addEventListener('input', render); el.addEventListener('change', render); }
    });
    render();
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
