<?php
require_once __DIR__ . '/includes/auth.php';
require_permission('pos');

$pdo = db();
$categories = $pdo->query('SELECT * FROM categories ORDER BY name')->fetchAll();
$products   = $pdo->query(
    'SELECT p.id, p.name, p.selling_price, p.purchase_price, p.stock_qty, p.category_id, p.image, p.sku, p.barcode, p.low_stock, p.expiry_date, c.name AS cat_name, c.icon AS cat_icon 
     FROM products p 
     LEFT JOIN categories c ON c.id = p.category_id 
     WHERE p.is_active=1 
     ORDER BY p.name'
)->fetchAll();

foreach ($products as &$p) {
    if (!empty($p['image']) && !file_exists(__DIR__ . '/' . $p['image'])) {
        $p['image'] = '';
    }
}
unset($p);

$suppliers  = $pdo->query('SELECT id, name FROM suppliers ORDER BY name')->fetchAll();
$customers  = $pdo->query('SELECT id, name, loyalty_points, account_type, phone FROM customers ORDER BY name')->fetchAll();
$waiters    = $pdo->query("SELECT id, full_name FROM users WHERE role='waiter' AND is_active=1 ORDER BY full_name")->fetchAll();
$tables     = $pdo->query('SELECT * FROM restaurant_tables ORDER BY id ASC')->fetchAll();
$taxRate    = (float) (settings()['tax_rate'] ?? 0);

$pageTitle = 'POS Sales';
$activeNav = 'pos';
require __DIR__ . '/includes/header.php';
?>
<script>
const BASE_URL = window.BASE_URL || '';
window.CSRF = "<?= csrf_token() ?>"; 
window.TAX_RATE = <?= $taxRate ?>; 
window.SVC_RATE = <?= (float) (settings()['service_charge'] ?? 0) ?>;
window.CAN_EDIT = <?= can('products') ? 'true' : 'false' ?>;
window.CAN_CHARGE_ACCOUNT = <?= can('account_charge') ? 'true' : 'false' ?>;
window.MPESA_PAYBILL = <?= json_encode(settings()['mpesa_paybill'] ?? '') ?>;
window.MPESA_ACCOUNT = <?= json_encode(settings()['mpesa_account'] ?? '') ?>;
</script>

<style>
/* Custom POS Styles */
.pos-table-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(130px, 1fr));
    gap: 12px;
    max-height: 70vh;
    overflow-y: auto;
    padding: 4px;
}
.pos-table-card {
    border: 2px solid var(--bs-border-color, #e0e0e0);
    border-radius: 12px;
    padding: 12px 8px;
    text-align: center;
    cursor: pointer;
    transition: all 0.2s ease-in-out;
    background: var(--bs-body-bg, #fff);
    position: relative;
}
.pos-table-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
    border-color: #b5651d;
}
.pos-table-card.active-table {
    border-color: #b5651d;
    background-color: rgba(181, 101, 29, 0.08);
    box-shadow: 0 0 0 3px rgba(181, 101, 29, 0.25);
}
.pos-table-card .t-icon {
    font-size: 1.8rem;
    color: #6c757d;
    margin-bottom: 4px;
}
.pos-table-card .t-title {
    font-size: 1.1rem;
    font-weight: 800;
    margin-bottom: 2px;
}
.pos-table-card .t-cap {
    font-size: 0.75rem;
    color: #6c757d;
    margin-bottom: 6px;
}
.pos-table-card.status-occupied { border-color: #ffc107; }
.pos-table-card.status-occupied .t-icon { color: #d39e00; }
.pos-table-card.status-bill_printed { border-color: #0dcaf0; }
.pos-table-card.status-bill_printed .t-icon { color: #0aa2c0; }
.pos-table-card.status-available { border-color: #198754; }
.pos-table-card.status-available .t-icon { color: #198754; }

/* Category Cards Grid */
.pos-cat-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
    gap: 14px;
    padding: 6px 2px;
}
.pos-cat-card {
    border: 2px solid var(--bs-border-color, #e0e0e0);
    border-radius: 16px;
    padding: 20px 12px;
    text-align: center;
    cursor: pointer;
    transition: all 0.2s ease-in-out;
    background: var(--bs-body-bg, #fff);
    box-shadow: 0 4px 12px rgba(0,0,0,0.03);
}
.pos-cat-card:hover {
    transform: translateY(-3px);
    border-color: #b5651d;
    box-shadow: 0 8px 20px rgba(181, 101, 29, 0.15);
}
.pos-cat-card .cat-icon-circle {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    background: linear-gradient(135deg, #b5651d 0%, #e09f3e 100%);
    color: #fff;
    font-size: 1.8rem;
    display: grid;
    place-items: center;
    margin: 0 auto 10px;
    box-shadow: 0 4px 12px rgba(181, 101, 29, 0.25);
}
.pos-cat-card .cat-title {
    font-size: 1.15rem;
    font-weight: 800;
    margin-bottom: 2px;
}
.pos-cat-card .cat-count {
    font-size: 0.8rem;
    color: #6c757d;
    font-weight: 600;
}

.cart-action-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
    margin-top: 10px;
}
.food-badge-emoji {
    position: absolute;
    top: 6px;
    left: 6px;
    font-size: 0.95rem;
    background: rgba(0,0,0,0.35);
    backdrop-filter: blur(4px);
    border-radius: 50%;
    width: 26px;
    height: 26px;
    display: grid;
    place-items: center;
    z-index: 2;
    box-shadow: 0 2px 6px rgba(0,0,0,0.25);
}

/* Cart row upgrades */
.cart-row { display:flex; align-items:flex-start; gap:8px; }
.cart-row .ci-main { flex:1; min-width:0; }
.cart-row .ci-name { font-weight:600; display:flex; align-items:center; gap:6px; }
.ci-remove {
    border:none; background:transparent; color:#c0453b; font-size:1.15rem; line-height:1;
    cursor:pointer; padding:0 2px; margin-left:auto; opacity:.7;
}
.ci-remove:hover { opacity:1; }
.ci-note {
    width:100%; margin-top:4px; border:1px dashed var(--bs-border-color,#d5cec2);
    background:transparent; border-radius:6px; padding:2px 8px; font-size:.76rem; color:inherit;
}
.ci-note:focus { outline:none; border-style:solid; border-color:#b5651d; }
.cart-row .ci-qty { display:flex; align-items:center; gap:4px; flex:none; }
.qty-input {
    width:44px; text-align:center; border:1px solid var(--bs-border-color,#d5cec2);
    border-radius:6px; padding:3px 2px; font-weight:700; background:var(--bs-body-bg,#fff); color:inherit;
    -moz-appearance:textfield;
}
.qty-input::-webkit-outer-spin-button,.qty-input::-webkit-inner-spin-button{ -webkit-appearance:none; margin:0; }
#checkoutBtn:disabled, #btnChargeAccount:disabled { opacity:.5; cursor:not-allowed; }
#cartCountBadge { font-size:.72rem; }
</style>

<div class="pos-layout">
    <!-- Main Left Panel: Tables Grid -> Categories Grid -> Food Products Grid -->
    <div>
        <!-- Table Context Navigation Header -->
        <div class="card p-2 mb-3 bg-body-tertiary border-0 shadow-sm" id="tableHeaderBar">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <button class="btn btn-outline-secondary btn-sm fw-bold" id="btnBackToTables" onclick="POS.showTablesView()">
                        <i class="fa-solid fa-arrow-left me-1"></i> All Tables
                    </button>
                    <span class="badge bg-brand fs-6 px-3 py-2" id="selectedTableBadge">
                        <i class="fa-solid fa-chair me-1"></i> <span id="selectedTableName">Select Table</span>
                    </span>
                    <span class="badge bg-secondary" id="selectedTableCap">Seats —</span>
                    <span class="badge bg-success" id="selectedTableStatus">Available</span>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <button class="btn btn-outline-danger btn-sm fw-bold" id="btnClearOccupiedTable" onclick="POS.clearOccupiedTable()" style="display:none">
                        <i class="fa-solid fa-broom me-1"></i> Clear Occupied Table
                    </button>
                    <button class="btn btn-outline-brand btn-sm fw-semibold" onclick="POS.showTablesView()">
                        <i class="fa-solid fa-table-cells me-1"></i> Switch Table (A1–A40)
                    </button>
                </div>
            </div>
        </div>

        <!-- STEP 1: TABLES SELECTION GRID (Shown First when opening POS) -->
        <div id="viewTables" class="d-block">
            <div class="d-flex justify-content-between align-items-center mb-3 gap-2">
                <h5 class="fw-bold mb-0 text-brand"><i class="fa-solid fa-chair me-2"></i> Step 1: Select a Table to Order (Table A1 – A40)</h5>
                <div style="max-width:240px" class="w-100">
                    <input type="text" id="tableSearchPos" class="form-control form-control-sm" placeholder="🔍 Search table (e.g. A2)..." oninput="POS.filterTablesView()">
                </div>
            </div>
            
            <div class="pos-table-grid" id="posTableGrid">
                <!-- Rendered dynamically by JS -->
            </div>
        </div>

        <!-- STEP 2: CATEGORIES SELECTION GRID (Shown after clicking Table) -->
        <div id="viewCategories" class="d-none">
            <div class="d-flex justify-content-between align-items-center mb-3 gap-2">
                <h5 class="fw-bold mb-0 text-brand"><i class="fa-solid fa-layer-group me-2"></i> Step 2: Select Food Category</h5>
                <button class="btn btn-outline-secondary btn-sm fw-bold" onclick="POS.showTablesView()">
                    <i class="fa-solid fa-arrow-left me-1"></i> Change Table
                </button>
            </div>
            
            <div class="pos-cat-grid" id="posCatGrid">
                <!-- Rendered dynamically by JS -->
            </div>
        </div>

        <!-- STEP 3: FOOD PRODUCTS GRID (Shown after clicking Category) -->
        <div id="viewProducts" class="d-none">
            <div class="d-flex justify-content-between align-items-center mb-3 gap-2">
                <div class="d-flex align-items-center gap-2">
                    <button class="btn btn-outline-secondary btn-sm fw-bold" onclick="POS.showCategoriesView()">
                        <i class="fa-solid fa-arrow-left me-1"></i> Back to Categories
                    </button>
                    <h6 class="fw-bold mb-0 text-brand" id="activeCategoryTitle">Food Items</h6>
                </div>
                <?php if (can('products')): ?>
                    <div class="d-flex gap-2">
                        <button class="btn btn-brand btn-sm px-3" onclick="POS.addProduct()"><i class="fa-solid fa-plus"></i> Product</button>
                        <button class="btn btn-outline-secondary btn-sm px-3" onclick="POS.addCat()"><i class="fa-solid fa-folder-plus"></i> Category</button>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Top Category Filter Pills -->
            <div class="pos-cats mb-3" id="posCats">
                <!-- Rendered dynamically by JS -->
            </div>

            <div class="mb-3">
                <input type="text" id="posSearch" class="form-control" placeholder="🔍 Search food product inside category or scan barcode…">
            </div>

            <!-- Food Products Grid -->
            <div class="product-grid" id="productGrid">
                <!-- Rendered dynamically by JS -->
            </div>
        </div>
    </div>

    <!-- Cart & Order Management Panel -->
    <div class="cart-panel">
        <div class="cart-head d-flex justify-content-between align-items-center">
            <span>
                <i class="fa-solid fa-cart-shopping"></i> <span id="cartHeaderTitle">Order</span>
                <span class="badge bg-brand ms-1" id="cartCountBadge" style="display:none"></span>
                <small class="d-block text-muted" style="font-weight:600">
                    <i class="fa-solid fa-user-clock"></i> Served by <?= e(user_role() === 'waiter' ? 'Waiter Staff' : current_user()['full_name']) ?> (<?= e(ucfirst(user_role())) ?>)
                </small>
            </span>
            <button class="btn btn-sm btn-outline-danger" onclick="POS.clear()" title="Clear Cart Items"><i class="fa-solid fa-trash"></i></button>
        </div>
        
        <div class="cart-items" id="cartItems">
            <div class="empty-cart"><i class="fa-solid fa-mug-hot fa-2x mb-2"></i><br>Select a table & tap food items to add</div>
        </div>

        <div class="cart-foot">
            <div class="mb-2 row gx-2">
                <div class="col-6">
                    <label class="form-label mb-1 text-muted" style="font-size: 0.72rem; font-weight: 600;"><i class="fa-solid fa-user"></i> Customer</label>
                    <select id="customerSelect" class="form-select form-select-sm" onchange="POS.customerChanged()">
                        <?php foreach ($customers as $cu): ?>
                            <option value="<?= $cu['id'] ?>"><?= e($cu['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label mb-1 text-muted" style="font-size: 0.72rem; font-weight: 600;"><i class="fa-solid fa-user-tag"></i> Waiter *</label>
                    <select id="waiterSelect" class="form-select form-select-sm" onchange="POS.syncCurrentOrder()">
                        <option value="">— Select Waiter —</option>
                        <?php foreach ($waiters as $wa): ?>
                            <option value="<?= $wa['id'] ?>" <?= (user_role() === 'waiter' && (int)current_user()['id'] === (int)$wa['id']) ? 'selected' : '' ?>><?= e($wa['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="mb-2">
                <div class="d-flex justify-content-between align-items-center mt-1">
                    <small class="text-muted" id="loyaltyBalanceText">Balance: 0 pts</small>
                    <div class="form-check form-switch d-none" id="redeemToggleDiv">
                        <input class="form-check-input" type="checkbox" id="redeemCheckbox" onchange="POS.toggleRedeem()">
                        <label class="form-check-label" for="redeemCheckbox" style="font-size:0.78rem;font-weight:600">Redeem points</label>
                    </div>
                </div>
            </div>
            
            <div class="mb-2 d-none" id="redeemInputDiv">
                <div class="input-group input-group-sm">
                    <span class="input-group-text">Redeem</span>
                    <input type="number" id="redeemedPoints" class="form-control text-end" value="0" min="0" oninput="POS.calculateRedemption()">
                    <span class="input-group-text" id="redeemValLabel">KSh 0.00</span>
                </div>
            </div>

            <div class="cart-line"><span>Subtotal</span><span id="cSubtotal"><?= money(0) ?></span></div>
            <div class="cart-line">
                <span>Discount</span>
                <span><input type="number" id="cDiscount" value="0" min="0" class="form-control form-control-sm text-end" style="width:90px;display:inline-block" oninput="POS.discountInputChanged()"></span>
            </div>
            <div class="cart-line d-none" id="cRedeemLine"><span>Loyalty Disc.</span><span id="cRedeemVal">- <?= money(0) ?></span></div>
            <div class="cart-line"><span>VAT incl. (<?= $taxRate ?>%)</span><span id="cTax"><?= money(0) ?></span></div>
            <?php if ((float) (settings()['service_charge'] ?? 0) > 0): ?>
            <div class="cart-line"><span>Service (<?= (float) settings()['service_charge'] ?>%)</span><span id="cSvc"><?= money(0) ?></span></div>
            <?php endif; ?>
            <div class="cart-line cart-total"><span>Total</span><span id="cTotal"><?= money(0) ?></span></div>

            <div class="pay-grid mb-2">
                <div class="pay-opt active" data-pay="Cash"><i class="fa-solid fa-money-bill"></i> Cash</div>
                <div class="pay-opt" data-pay="M-Pesa"><i class="fa-solid fa-mobile-screen"></i> M-Pesa</div>
                <div class="pay-opt" data-pay="Card"><i class="fa-solid fa-credit-card"></i> Card</div>
                <div class="pay-opt" data-pay="Bank Transfer"><i class="fa-solid fa-building-columns"></i> Bank</div>
            </div>

            <input type="text" id="cNote" class="form-control form-control-sm mb-2" placeholder="Order note for kitchen (optional)" onchange="POS.syncCurrentOrder()">

            <!-- Action Printing Buttons & Clear Table Button -->
            <div class="cart-action-grid mb-2">
                <button class="btn btn-outline-warning btn-sm py-2 fw-bold" onclick="POS.printKitchenOrder()">
                    <i class="fa-solid fa-utensils me-1"></i> 🍳 Print Order
                </button>
                <button class="btn btn-outline-info btn-sm py-2 fw-bold" onclick="POS.printCustomerBill()">
                    <i class="fa-solid fa-file-invoice-dollar me-1"></i> 📄 Print Bill
                </button>
            </div>

            <?php if (!empty(settings()['mpesa_paybill'])): ?>
            <button type="button" class="btn btn-outline-success w-100 btn-sm mb-2 py-2 fw-bold" onclick="openPayBill()">
                <i class="fa-solid fa-mobile-screen me-1"></i> Pay Bill (M-Pesa)
            </button>
            <?php endif; ?>

            <button class="btn btn-outline-danger w-100 btn-sm mb-2 py-2 fw-bold" id="btnCartClearTable" onclick="POS.clearOccupiedTable()" style="display:none">
                <i class="fa-solid fa-broom me-1"></i> Clear / Vacate Occupied Table
            </button>

            <button class="btn btn-success w-100 btn-lg py-2 fw-bold shadow-sm mb-2" id="checkoutBtn" onclick="POS.checkout()">
                <i class="fa-solid fa-circle-check me-1"></i> PAID NOW — Pay & Complete Sale (<span id="chargeAmt"><?= money(0) ?></span>)
            </button>

            <?php if (can('account_charge')): ?>
            <button class="btn btn-outline-dark w-100 py-2 fw-bold" id="btnChargeAccount" onclick="POS.openChargeAccount()">
                <i class="fa-solid fa-hand-holding-dollar me-1"></i> CHARGE TO CUSTOMER ACCOUNT (Credit)
            </button>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if (can('account_charge')): ?>
<!-- Charge Order to Customer Account (Credit) Modal -->
<div class="modal fade" id="chargeAccountModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="fa-solid fa-hand-holding-dollar me-1"></i> Charge to Customer Account</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="text-muted small mb-3">The order is saved as <strong>UNPAID credit</strong> under the customer's account, the table is cleared, and the amount is <strong>not</strong> added to Today's Sales until they pay.</p>
        <label class="form-label">Registered Account Customer *</label>
        <input type="text" id="caSearch" class="form-control mb-2" placeholder="🔍 Search name or phone…" oninput="POS.filterAccountCustomers()" autocomplete="off">
        <select id="caCustomer" class="form-select mb-3" size="6"></select>
        <div id="caEmpty" class="text-muted small mb-3 d-none">No weekly/monthly account customers found. Set a customer's Account Type on the Customers page first.</div>
        <div class="d-flex justify-content-between p-2 rounded bg-body-tertiary">
            <span class="text-muted">Order Total</span>
            <strong id="caTotal">—</strong>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-dark fw-bold" id="caConfirmBtn" onclick="POS.confirmChargeAccount()">
            <i class="fa-solid fa-check me-1"></i> Confirm Account Charge
        </button>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if (can('products')): ?>
<!-- Product Quick Edit/Add Modal -->
<div class="modal fade" id="productModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form class="modal-content" id="productForm" method="post" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="id" id="pid">
      <input type="hidden" name="existing_image" id="pexisting">
      <div class="modal-header">
        <h5 class="modal-title" id="pmTitle">Add Product</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-md-6"><label class="form-label">Product Name *</label><input name="name" id="pname" class="form-control" required></div>
        <div class="col-md-3"><label class="form-label">SKU</label><input name="sku" id="psku" class="form-control"></div>
        <div class="col-md-3"><label class="form-label">Barcode</label><input name="barcode" id="pbarcode" class="form-control"></div>
        <div class="col-md-6"><label class="form-label">Category</label><select name="category_id" id="pcat" class="form-select"><option value="">—</option></select></div>
        <div class="col-md-6"><label class="form-label">Supplier</label><select name="supplier_id" id="psup" class="form-select"><option value="">—</option></select></div>
        <div class="col-md-3"><label class="form-label">Purchase Price</label><input type="number" step="0.01" name="purchase_price" id="pbuy" class="form-control" value="0"></div>
        <div class="col-md-3"><label class="form-label">Selling Price *</label><input type="number" step="0.01" name="selling_price" id="psell" class="form-control" value="0" required></div>
        <div class="col-md-3"><label class="form-label">Stock Qty</label><input type="number" name="stock_qty" id="pstock" class="form-control" value="0"></div>
        <div class="col-md-3"><label class="form-label">Low Stock Alert</label><input type="number" name="low_stock" id="plow" class="form-control" value="5"></div>
        <div class="col-md-6"><label class="form-label">Expiry Date</label><input type="date" name="expiry_date" id="pexp" class="form-control"></div>
        <div class="col-md-6"><label class="form-label">Product Image</label><input type="file" name="image" id="pimage" class="form-control" accept="image/*"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-brand" id="saveProductBtn">Save Product</button>
      </div>
    </form>
  </div>
</div>

<!-- Category Quick Edit/Add Modal -->
<div class="modal fade" id="catModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="catForm" method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="id" id="cid">
      <div class="modal-header">
        <h5 class="modal-title" id="cmTitle">Add Category</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3"><label class="form-label fw-semibold">Category Name *</label><input name="name" id="cname" class="form-control" placeholder="e.g. Breakfast, Coffee, Snacks" required></div>
        <div class="mb-3">
          <label class="form-label fw-semibold">Food Symbol / Icon *</label>
          <input name="icon" id="cicon" class="form-control mb-2" placeholder="fa-mug-hot" value="fa-mug-hot">
          <label class="form-label text-muted small d-block mb-1">Click a food symbol below to choose design:</label>
          <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-sm btn-outline-secondary symbol-pick-btn" onclick="POS.pickIcon('fa-egg')">🍳 Breakfast</button>
            <button type="button" class="btn btn-sm btn-outline-secondary symbol-pick-btn" onclick="POS.pickIcon('fa-mug-hot')">☕ Coffee</button>
            <button type="button" class="btn btn-sm btn-outline-secondary symbol-pick-btn" onclick="POS.pickIcon('fa-bowl-food')">🍲 Meals</button>
            <button type="button" class="btn btn-sm btn-outline-secondary symbol-pick-btn" onclick="POS.pickIcon('fa-cookie-bite')">🍟 Snacks</button>
            <button type="button" class="btn btn-sm btn-outline-secondary symbol-pick-btn" onclick="POS.pickIcon('fa-glass-water')">🧃 Juice</button>
            <button type="button" class="btn btn-sm btn-outline-secondary symbol-pick-btn" onclick="POS.pickIcon('fa-ice-cream')">🍨 Desserts</button>
            <button type="button" class="btn btn-sm btn-outline-secondary symbol-pick-btn" onclick="POS.pickIcon('fa-mug-saucer')">🫖 Tea</button>
            <button type="button" class="btn btn-sm btn-outline-secondary symbol-pick-btn" onclick="POS.pickIcon('fa-pizza-slice')">🍕 Pizza</button>
            <button type="button" class="btn btn-sm btn-outline-secondary symbol-pick-btn" onclick="POS.pickIcon('fa-burger')">🍔 Burger</button>
            <button type="button" class="btn btn-sm btn-outline-secondary symbol-pick-btn" onclick="POS.pickIcon('fa-carrot')">🥗 Salad</button>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-brand" id="saveCatBtn">Save Category</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
let PRODUCTS = <?= json_encode($products) ?>;
let CATEGORIES = <?= json_encode($categories) ?>;
let CUSTOMERS = <?= json_encode($customers) ?>;
let TABLES = <?= json_encode($tables) ?>;
const SUPPLIERS = <?= json_encode($suppliers) ?>;

function escapeHtml(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[c]));
}

function getFoodSymbolTheme(icon = '', name = '') {
    const i = (icon || '').toLowerCase();
    const n = (name || '').toLowerCase();

    if (i.includes('egg') || i.includes('bread') || n.includes('breakfast')) {
        return { grad: 'linear-gradient(135deg, #ff9f43 0%, #ff5252 100%)', icon: 'fa-egg', emoji: '🍳', label: 'Breakfast' };
    }
    if (i.includes('mug') || i.includes('coffee') || n.includes('coffee')) {
        return { grad: 'linear-gradient(135deg, #6d4c41 0%, #3e2723 100%)', icon: 'fa-mug-hot', emoji: '☕', label: 'Coffee' };
    }
    if (i.includes('bowl') || i.includes('utensils') || n.includes('meal')) {
        return { grad: 'linear-gradient(135deg, #ee5253 0%, #ff793f 100%)', icon: 'fa-bowl-food', emoji: '🍲', label: 'Meals' };
    }
    if (i.includes('cookie') || i.includes('burger') || n.includes('snack')) {
        return { grad: 'linear-gradient(135deg, #f39c12 0%, #d35400 100%)', icon: 'fa-cookie-bite', emoji: '🍟', label: 'Snacks' };
    }
    if (i.includes('glass') || n.includes('juice') || n.includes('drink')) {
        return { grad: 'linear-gradient(135deg, #10ac84 0%, #1dd1a1 100%)', icon: 'fa-glass-water', emoji: '🧃', label: 'Juice' };
    }
    if (i.includes('ice') || n.includes('dessert') || n.includes('sweet')) {
        return { grad: 'linear-gradient(135deg, #fd79a8 0%, #e84393 100%)', icon: 'fa-ice-cream', emoji: '🍨', label: 'Dessert' };
    }
    if (i.includes('saucer') || n.includes('tea')) {
        return { grad: 'linear-gradient(135deg, #b5651d 0%, #8b4513 100%)', icon: 'fa-mug-saucer', emoji: '🫖', label: 'Tea' };
    }
    if (i.includes('pizza')) {
        return { grad: 'linear-gradient(135deg, #e67e22 0%, #e74c3c 100%)', icon: 'fa-pizza-slice', emoji: '🍕', label: 'Pizza' };
    }
    return { grad: 'linear-gradient(135deg, #b5651d 0%, #e09f3e 100%)', icon: icon || 'fa-utensils', emoji: '🍽️', label: name || 'Food' };
}

const POS = {
    cart: [], 
    carts: {}, // Stores per-table carts indexed by table ID
    selectedTableId: null,
    category: 'all', 
    search: '', 
    payment: 'Cash',
    prodModal: null, 
    catModal: null,

    init() {
        // Inject connection status badge in the header
        const actions = document.querySelector('.topbar-actions');
        if (actions) {
            const statusDiv = document.createElement('div');
            statusDiv.id = 'connectionStatus';
            statusDiv.className = 'badge bg-success me-2 d-flex align-items-center gap-1';
            statusDiv.style.cssText = 'font-size:0.8rem; padding: 0.4rem 0.7rem; border-radius: 20px;';
            statusDiv.innerHTML = '<span class="spinner-grow spinner-grow-sm d-none" id="syncSpinner" style="width:10px; height:10px;"></span><i class="fa-solid fa-wifi"></i> <span id="statusText">Online</span>';
            actions.insertBefore(statusDiv, actions.firstChild);
        }

        if (window.CAN_EDIT) {
            this.prodModal = new bootstrap.Modal('#productModal');
            this.catModal = new bootstrap.Modal('#catModal');
            this.populateSelectors();
            this.setupFormListeners();
        }

        // Fetch open active table orders from database
        this.fetchTableOrders().then(() => {
            const urlParams = new URLSearchParams(window.location.search);
            const requestedTableId = parseInt(urlParams.get('table')) || null;
            
            if (requestedTableId && TABLES.some(t => t.id == requestedTableId)) {
                this.selectTable(requestedTableId);
            } else {
                this.showTablesView();
            }
        });

        this.cats();
        this.customerChanged();

        // Initialize offline database and sync listeners
        this.initDB().then(() => {
            this.checkOfflineCount();
            window.addEventListener('online', () => this.checkOfflineCount());
            window.addEventListener('offline', () => this.checkOfflineCount());
        }).catch(err => console.error('IndexedDB failed to init:', err));
    },

    fetchTableOrders() {
        return fetch(BASE_URL + '/api/save_table_order.php?action=fetch')
            .then(r => r.json())
            .then(res => {
                if (res.ok && res.table_orders) {
                    for (const tableId in res.table_orders) {
                        const o = res.table_orders[tableId];
                        this.carts[tableId] = o.items || [];
                        const t = TABLES.find(x => x.id == tableId);
                        if (t && o.status) {
                            t.status = o.status === 'bill_printed' ? 'bill_printed' : 'occupied';
                        }
                    }
                }
            })
            .catch(err => console.warn('Could not fetch active table orders:', err));
    },

    showTablesView() {
        document.getElementById('viewTables').className = 'd-block';
        document.getElementById('viewCategories').className = 'd-none';
        document.getElementById('viewProducts').className = 'd-none';
        
        document.getElementById('selectedTableName').textContent = 'Select Table';
        document.getElementById('selectedTableCap').textContent = 'Seats —';
        document.getElementById('selectedTableStatus').textContent = 'Available';
        document.getElementById('selectedTableStatus').className = 'badge bg-success';
        
        this.renderTablesGrid();
    },

    showCategoriesView() {
        document.getElementById('viewTables').className = 'd-none';
        document.getElementById('viewCategories').className = 'd-block';
        document.getElementById('viewProducts').className = 'd-none';
        this.renderCategoriesGrid();
    },

    showProductsView(catId) {
        if (catId) {
            this.category = catId;
        }
        document.getElementById('viewTables').className = 'd-none';
        document.getElementById('viewCategories').className = 'd-none';
        document.getElementById('viewProducts').className = 'd-block';

        const catName = this.category === 'all' 
            ? 'All Foods' 
            : (CATEGORIES.find(c => c.id == this.category)?.name || 'Food Items');
        
        const titleEl = document.getElementById('activeCategoryTitle');
        if (titleEl) {
            titleEl.textContent = `Category: ${catName}`;
        }

        this.cats();
        this.grid();
    },

    renderTablesGrid(query = '') {
        const box = document.getElementById('posTableGrid');
        if (!box) return;

        const filtered = TABLES.filter(t => t.table_number.toLowerCase().includes(query.toLowerCase()));

        if (!filtered.length) {
            box.innerHTML = '<div class="col-12 text-center text-muted py-4">No matching tables found.</div>';
            return;
        }

        box.innerHTML = filtered.map(t => {
            const isSelected = t.id == this.selectedTableId;
            const tableCart = this.carts[t.id] || [];
            const itemCount = tableCart.reduce((sum, item) => sum + item.qty, 0);
            const cartTotal = tableCart.reduce((sum, item) => sum + (item.price * item.qty), 0);

            const statusClass = t.status === 'occupied' ? 'status-occupied' : (t.status === 'bill_printed' ? 'status-bill_printed' : 'status-available');
            const badgeBg = t.status === 'occupied' ? 'bg-warning text-dark' : (t.status === 'bill_printed' ? 'bg-info text-white' : 'bg-success text-white');
            const statusLabel = t.status === 'bill_printed' ? 'Bill Printed' : (t.status === 'occupied' ? 'Occupied' : 'Available');

            return `
                <div class="pos-table-card ${statusClass} ${isSelected ? 'active-table' : ''}" onclick="POS.selectTable(${t.id})">
                    <div class="t-icon"><i class="fa-solid fa-chair"></i></div>
                    <div class="t-title">${t.table_number}</div>
                    <div class="t-cap"><i class="fa-solid fa-users me-1"></i>Seats ${t.capacity || 4}</div>
                    <span class="badge ${badgeBg} mb-1" style="font-size:0.7rem">${statusLabel}</span>
                    ${itemCount > 0 ? `<div class="mt-1"><span class="badge bg-danger rounded-pill"><i class="fa-solid fa-cart-shopping me-1"></i>${itemCount} items (${fmtMoney(cartTotal)})</span></div>` : ''}
                </div>
            `;
        }).join('');
    },

    renderCategoriesGrid() {
        const box = document.getElementById('posCatGrid');
        if (!box) return;

        let html = `
            <div class="pos-cat-card" onclick="POS.selectCategory('all')">
                <div class="cat-icon-circle" style="background: linear-gradient(135deg, #b5651d 0%, #e09f3e 100%)"><i class="fa-solid fa-utensils"></i></div>
                <div class="cat-title">🍽️ All Categories</div>
                <div class="cat-count">${PRODUCTS.length} items available</div>
            </div>
        `;

        html += CATEGORIES.map(c => {
            const count = PRODUCTS.filter(p => p.category_id == c.id).length;
            const theme = getFoodSymbolTheme(c.icon, c.name);
            return `
                <div class="pos-cat-card" onclick="POS.selectCategory(${c.id})">
                    <div class="cat-icon-circle" style="background: ${theme.grad}">
                        <i class="fa-solid ${theme.icon}"></i>
                    </div>
                    <div class="cat-title">${theme.emoji} ${c.name}</div>
                    <div class="cat-count">${count} food items</div>
                </div>
            `;
        }).join('');

        box.innerHTML = html;
    },

    filterTablesView() {
        const query = document.getElementById('tableSearchPos')?.value || '';
        this.renderTablesGrid(query);
    },

    selectTable(tableId) {
        const t = TABLES.find(x => x.id == tableId);
        if (!t) return;

        if (this.selectedTableId !== null && this.selectedTableId !== t.id) {
            this.carts[this.selectedTableId] = this.cart;
        }

        this.selectedTableId = t.id;
        this.cart = this.carts[t.id] || [];
        this.carts[t.id] = this.cart;

        // Update Header
        document.getElementById('selectedTableName').textContent = t.table_number;
        document.getElementById('selectedTableCap').textContent = `Seats ${t.capacity || 4}`;
        
        const statusEl = document.getElementById('selectedTableStatus');
        if (statusEl) {
            const label = t.status === 'bill_printed' ? 'Bill Printed' : (t.status === 'occupied' ? 'Occupied' : 'Available');
            statusEl.textContent = label;
            statusEl.className = 'badge ' + (t.status === 'occupied' ? 'bg-warning text-dark' : (t.status === 'bill_printed' ? 'bg-info' : 'bg-success'));
        }

        const cartHeader = document.getElementById('cartHeaderTitle');
        if (cartHeader) {
            cartHeader.textContent = `Order — ${t.table_number}`;
        }

        // STEP 2: When Table is clicked, show Category Cards Grid first!
        this.showCategoriesView();
        this.render();
    },

    selectCategory(catId) {
        this.category = catId;
        this.showProductsView(catId);
    },

    cats() {
        const box = document.getElementById('posCats');
        if (!box) return;
        box.innerHTML = `<button class="cat-pill ${this.category === 'all' ? 'active' : ''}" onclick="POS.selectCategory('all')">🍽️ All</button>` +
            CATEGORIES.map(c => {
                const theme = getFoodSymbolTheme(c.icon, c.name);
                return `
                    <button class="cat-pill ${this.category == c.id ? 'active' : ''}" onclick="POS.selectCategory(${c.id})">
                        <i class="fa-solid ${theme.icon}"></i> ${theme.emoji} ${c.name}
                        ${window.CAN_EDIT ? `<span class="cat-edit-btn" onclick="event.stopPropagation(); POS.editCat(${c.id})" title="Edit Category"><i class="fa-solid fa-pen"></i></span>` : ''}
                    </button>
                `;
            }).join('');
    },

    grid() {
        const g = document.getElementById('productGrid');
        if (!g) return;
        const q = this.search.trim().toLowerCase();
        const list = PRODUCTS.filter(p => {
            if (q) {
                // Searching: match across ALL categories, by name, SKU or barcode.
                return p.name.toLowerCase().includes(q)
                    || (p.sku || '').toLowerCase().includes(q)
                    || (p.barcode || '').toLowerCase().includes(q);
            }
            // Not searching: respect the selected category.
            return this.category === 'all' || p.category_id == this.category;
        });
        
        g.innerHTML = list.map(p => {
            const out = p.stock_qty <= 0;
            const low = p.stock_qty > 0 && p.stock_qty <= (p.low_stock || 5);
            const cat = CATEGORIES.find(c => c.id == p.category_id);
            const theme = getFoodSymbolTheme(p.cat_icon || (cat ? cat.icon : ''), cat ? cat.name : '');

            const thumb = p.image ? `<img src="${window.BASE_URL}/${p.image}" class="p-img" alt="${p.name}" onerror="POS.imageError(this, '${theme.icon}')">` : `<i class="fa-solid ${theme.icon}"></i>`;
            const editBtn = window.CAN_EDIT ? `<button class="p-edit-btn" onclick="event.stopPropagation(); POS.editProduct(${p.id})" title="Edit Product"><i class="fa-solid fa-pen"></i></button>` : '';
            return `<div class="product-tile ${out ? 'out' : ''}" onclick="POS.add(${p.id})">
                <span class="stock-tag badge-soft ${out ? 'badge-low' : (low ? 'badge-warn' : 'badge-ok')}">${out ? 'Out' : p.stock_qty + ' left'}</span>
                <div class="p-thumb" style="background: ${theme.grad}">
                    <span class="food-badge-emoji" title="${theme.label}">${theme.emoji}</span>
                    ${thumb}
                </div>
                <div class="p-name">${p.name}</div>
                <div class="p-price">${fmtMoney(p.selling_price)}</div>
                ${editBtn}
            </div>`;
        }).join('') || '<div class="col-12 text-center text-muted py-4">No products found in this category.</div>';
    },

    pickIcon(iconClass) {
        const input = document.getElementById('cicon');
        if (input) {
            input.value = iconClass;
        }
    },

    imageError(img, iconClass) {
        const parent = img.parentNode;
        if (parent) {
            parent.innerHTML = `<i class="fa-solid ${iconClass}"></i>`;
        }
    },

    add(id) {
        if (!this.selectedTableId) {
            toast('Select a table first.', 'warn');
            this.showTablesView();
            return;
        }
        const p = PRODUCTS.find(x => x.id == id);
        const inCart = this.cart.find(x => x.id == id);
        const qty = inCart ? inCart.qty + 1 : 1;
        if (qty > p.stock_qty) {
            toast(`Only ${p.stock_qty} × ${p.name} in stock.`, 'warn');
            return;
        }
        if (inCart) inCart.qty = qty;
        else this.cart.push({ id: p.id, name: p.name, price: +p.selling_price, qty: 1, max: p.stock_qty, note: '' });

        this.carts[this.selectedTableId] = this.cart;
        this.queueSync();
        this.render();
    },

    // Product's available stock — falls back to PRODUCTS when an item came from the DB draft.
    stockOf(id, it) {
        if (it && typeof it.max === 'number') return it.max;
        const p = PRODUCTS.find(x => x.id == id);
        return p ? p.stock_qty : Infinity;
    },

    setQty(id, delta) {
        const it = this.cart.find(x => x.id == id);
        if (!it) return;
        const max = this.stockOf(id, it);
        it.qty += delta;
        if (it.qty <= 0) this.cart = this.cart.filter(x => x.id != id);
        else if (it.qty > max) { it.qty = max; toast(`Only ${max} in stock.`, 'warn'); }

        this.carts[this.selectedTableId] = this.cart;
        this.queueSync();
        this.render();
    },

    // Tap-to-type an exact quantity.
    setQtyAbs(id, val) {
        const it = this.cart.find(x => x.id == id);
        if (!it) return;
        let q = parseInt(val, 10);
        if (isNaN(q) || q < 0) q = 0;
        const max = this.stockOf(id, it);
        if (q > max) { q = max; toast(`Only ${max} in stock.`, 'warn'); }
        if (q <= 0) this.cart = this.cart.filter(x => x.id != id);
        else it.qty = q;

        this.carts[this.selectedTableId] = this.cart;
        this.queueSync();
        this.render();
    },

    // Remove a whole line in one tap.
    removeItem(id) {
        this.cart = this.cart.filter(x => x.id != id);
        this.carts[this.selectedTableId] = this.cart;
        this.queueSync();
        this.render();
    },

    // Per-item kitchen note (e.g. "no sugar") — flows to the Print Order ticket.
    setNote(id, val) {
        const it = this.cart.find(x => x.id == id);
        if (!it) return;
        it.note = (val || '').slice(0, 120);
        this.carts[this.selectedTableId] = this.cart;
        this.queueSync();
    },

    clear() { 
        if (!this.cart.length) return;
        if (!confirm('Clear order items for this table?')) return;
        this.cart = []; 
        if (this.selectedTableId) {
            this.carts[this.selectedTableId] = [];
            this.clearTableOrderDB(this.selectedTableId);
        }
        document.getElementById('cDiscount').value = 0; 
        document.getElementById('redeemCheckbox').checked = false;
        document.getElementById('redeemInputDiv').classList.add('d-none');
        document.getElementById('redeemedPoints').value = 0;
        this.render(); 
    },

    discountInputChanged() {
        this.queueSync();
        this.render();
    },

    // Debounced sync — coalesce rapid +/- taps into one server write.
    _syncTimer: null,
    _syncPending: null,
    queueSync(targetStatus = 'occupied') {
        clearTimeout(this._syncTimer);
        this._syncTimer = setTimeout(() => { this._syncPending = this.syncCurrentOrder(targetStatus); }, 350);
    },
    // Force any pending sync to run now and resolve when the server has it.
    flushSync(targetStatus = 'occupied') {
        clearTimeout(this._syncTimer);
        this._syncPending = this.syncCurrentOrder(targetStatus);
        return this._syncPending || Promise.resolve();
    },

    syncCurrentOrder(targetStatus = 'occupied') {
        if (!this.selectedTableId) return Promise.resolve();
        const waiterSelect = document.getElementById('waiterSelect');
        const waiterId = waiterSelect ? waiterSelect.value : null;
        const customerId = document.getElementById('customerSelect')?.value || null;
        const discount = parseFloat(document.getElementById('cDiscount')?.value) || 0;
        const note = document.getElementById('cNote')?.value || '';

        const payload = {
            action: 'sync',
            table_id: this.selectedTableId,
            items: this.cart,
            waiter_id: waiterId,
            customer_id: customerId,
            discount: discount,
            note: note,
            target_status: targetStatus
        };

        return postJSON(BASE_URL + '/api/save_table_order.php', payload)
            .then(res => {
                if (res.ok) {
                    const t = TABLES.find(x => x.id == this.selectedTableId);
                    if (t) {
                        t.status = res.status;
                        const statusEl = document.getElementById('selectedTableStatus');
                        if (statusEl) {
                            statusEl.textContent = res.status === 'bill_printed' ? 'Bill Printed' : (res.status === 'occupied' ? 'Occupied' : 'Available');
                            statusEl.className = 'badge ' + (res.status === 'occupied' ? 'bg-warning text-dark' : (res.status === 'bill_printed' ? 'bg-info' : 'bg-success'));
                        }
                    }
                }
                return res;
            })
            .catch(err => console.warn('Failed to sync table order:', err));
    },

    clearTableOrderDB(tableId) {
        postJSON(BASE_URL + '/api/save_table_order.php', { action: 'clear', table_id: tableId })
            .then(res => {
                if (res.ok) {
                    const t = TABLES.find(x => x.id == tableId);
                    if (t) t.status = 'available';
                }
            });
    },

    // 🧹 CLEAR / VACATE OCCUPIED TABLE
    clearOccupiedTable() {
        if (!this.selectedTableId) {
            alert('Please select a table first.');
            return;
        }
        const t = TABLES.find(x => x.id == this.selectedTableId);
        const name = t ? t.table_number : 'this table';
        
        if (!confirm(`Clear and vacate ${name}? This will reset its status to Available and clear its active order.`)) {
            return;
        }

        this.cart = [];
        if (this.selectedTableId) {
            this.carts[this.selectedTableId] = [];
        }
        if (t) t.status = 'available';

        postJSON(BASE_URL + '/api/save_table_order.php', { action: 'clear', table_id: this.selectedTableId })
            .then(res => {
                if (res.ok) {
                    const statusEl = document.getElementById('selectedTableStatus');
                    if (statusEl) {
                        statusEl.textContent = 'Available';
                        statusEl.className = 'badge bg-success';
                    }
                    this.render();
                    this.renderTablesGrid();
                    alert(`${name} has been cleared and reset to Available.`);
                }
            })
            .catch(err => alert('Failed to clear table: ' + err.message));
    },

    // 🍳 PRINT KITCHEN ORDER TICKET (Print Order)
    printKitchenOrder() {
        if (!this.selectedTableId) {
            toast('Please select a table first.', 'warn');
            return;
        }
        if (!this.cart.length) {
            toast('Cart is empty. Add food items before printing kitchen order.', 'warn');
            return;
        }

        // Open the print window on the user gesture, then point it at the ticket
        // once the server has the latest items (including per-item notes).
        const w = window.open('', '_blank', 'width=400,height=600');
        this.flushSync('occupied').then(() => {
            const url = BASE_URL + '/kitchen_order.php?table_id=' + this.selectedTableId;
            if (w) w.location = url; else window.open(url, '_blank', 'width=400,height=600');
        });
    },

    // 📄 PRINT CUSTOMER BILL (Print Bill)
    printCustomerBill() {
        if (!this.selectedTableId) {
            toast('Please select a table first.', 'warn');
            return;
        }
        if (!this.cart.length) {
            toast('Cart is empty. Add food items before printing bill.', 'warn');
            return;
        }

        const w = window.open('', '_blank', 'width=400,height=600');
        this.flushSync('bill_printed').then(() => {
            const url = BASE_URL + '/bill.php?table_id=' + this.selectedTableId;
            if (w) w.location = url; else window.open(url, '_blank', 'width=400,height=600');
        });
    },

    totals() {
        const sub = this.cart.reduce((s, i) => s + i.price * i.qty, 0);
        let disc = Math.min(parseFloat(document.getElementById('cDiscount').value) || 0, sub);
        
        let redeemPoints = 0;
        let redeemDisc = 0;
        const checkbox = document.getElementById('redeemCheckbox');
        if (checkbox && checkbox.checked) {
            const pointsInput = document.getElementById('redeemedPoints');
            const id = document.getElementById('customerSelect').value;
            const cust = CUSTOMERS.find(c => c.id == id);
            const pts = cust ? parseInt(cust.loyalty_points) || 0 : 0;
            
            const maxRedeem = Math.min(pts, Math.floor(sub - disc));
            redeemPoints = Math.min(parseInt(pointsInput.value) || 0, maxRedeem);
            if (pointsInput.value != redeemPoints) {
                pointsInput.value = redeemPoints;
            }
            redeemDisc = redeemPoints * 1.0;
        }

        const taxable = Math.max(0, sub - disc - redeemDisc);
        // VAT is included in the price — shown for records, never added on top.
        const rate = (window.TAX_RATE || 0) / 100;
        const tax = rate > 0 ? taxable - taxable / (1 + rate) : 0;
        const svc = taxable * ((window.SVC_RATE || 0) / 100);
        return { sub, disc, redeemPoints, redeemDisc, tax, svc, total: taxable + svc };
    },

    render() {
        const box = document.getElementById('cartItems');
        if (!this.cart || !this.cart.length) {
            box.innerHTML = '<div class="empty-cart"><i class="fa-solid fa-mug-hot fa-2x mb-2"></i><br>Select a table & tap food items to add</div>';
        } else {
            box.innerHTML = this.cart.map(i => `
                <div class="cart-row">
                    <div class="ci-main">
                        <div class="ci-name">${escapeHtml(i.name)}
                            <button class="ci-remove" onclick="POS.removeItem(${i.id})" title="Remove item">&times;</button>
                        </div>
                        <div class="ci-price">${fmtMoney(i.price)} × ${i.qty} = <b>${fmtMoney(i.price * i.qty)}</b></div>
                        <input class="ci-note" value="${escapeHtml(i.note || '')}" maxlength="120"
                               placeholder="＋ note for kitchen (e.g. no sugar)"
                               onchange="POS.setNote(${i.id}, this.value)">
                    </div>
                    <div class="ci-qty">
                        <button class="qty-btn" onclick="POS.setQty(${i.id},-1)">−</button>
                        <input class="qty-input" type="number" min="0" inputmode="numeric" value="${i.qty}"
                               onfocus="this.select()" onchange="POS.setQtyAbs(${i.id}, this.value)">
                        <button class="qty-btn" onclick="POS.setQty(${i.id},1)">+</button>
                    </div>
                </div>`).join('');
        }
        const t = this.totals();
        document.getElementById('cSubtotal').textContent = fmtMoney(t.sub);
        document.getElementById('cTax').textContent = fmtMoney(t.tax);
        const svcEl = document.getElementById('cSvc');
        if (svcEl) svcEl.textContent = fmtMoney(t.svc);
        document.getElementById('cTotal').textContent = fmtMoney(t.total);
        document.getElementById('chargeAmt').textContent = fmtMoney(t.total);
        
        const redeemLine = document.getElementById('cRedeemLine');
        if (redeemLine) {
            if (t.redeemDisc > 0) {
                redeemLine.classList.remove('d-none');
                document.getElementById('cRedeemVal').textContent = '- ' + fmtMoney(t.redeemDisc);
            } else {
                redeemLine.classList.add('d-none');
            }
        }

        const valLabel = document.getElementById('redeemValLabel');
        if (valLabel) {
            valLabel.textContent = fmtMoney(t.redeemDisc);
        }

        // Toggle Clear Occupied Table buttons visibility
        const currentTable = TABLES.find(x => x.id == this.selectedTableId);
        const isOccupiedOrHasItems = (currentTable && (currentTable.status === 'occupied' || currentTable.status === 'bill_printed')) || (this.cart && this.cart.length > 0);
        
        const topClearBtn = document.getElementById('btnClearOccupiedTable');
        const cartClearBtn = document.getElementById('btnCartClearTable');
        if (topClearBtn) topClearBtn.style.display = isOccupiedOrHasItems ? 'inline-block' : 'none';
        if (cartClearBtn) cartClearBtn.style.display = isOccupiedOrHasItems ? 'block' : 'none';

        // Cart item-count badge in the header
        const itemCount = this.cart.reduce((s, i) => s + i.qty, 0);
        const countBadge = document.getElementById('cartCountBadge');
        if (countBadge) {
            countBadge.textContent = itemCount + (itemCount === 1 ? ' item' : ' items');
            countBadge.style.display = itemCount > 0 ? 'inline-block' : 'none';
        }

        // Guard: disable pay / charge when the cart is empty
        const empty = this.cart.length === 0;
        const checkoutBtn = document.getElementById('checkoutBtn');
        const chargeBtn = document.getElementById('btnChargeAccount');
        if (checkoutBtn) checkoutBtn.disabled = empty;
        if (chargeBtn) chargeBtn.disabled = empty;
    },

    db: null,

    initDB() {
        return new Promise((resolve, reject) => {
            const request = indexedDB.open('POS_Offline_DB', 1);
            request.onupgradeneeded = (e) => {
                const db = e.target.result;
                if (!db.objectStoreNames.contains('orders')) {
                    db.createObjectStore('orders', { keyPath: 'id', autoIncrement: true });
                }
            };
            request.onsuccess = (e) => {
                this.db = e.target.result;
                resolve(this.db);
            };
            request.onerror = (e) => reject(e);
        });
    },

    queueOfflineOrder(order) {
        if (!this.db) {
            alert('Offline database not initialized. Order cannot be saved.');
            return;
        }
        const tx = this.db.transaction('orders', 'readwrite');
        const store = tx.objectStore('orders');
        order.timestamp = new Date().toISOString();
        store.add(order);
        
        tx.oncomplete = () => {
            alert('Connection offline! Order queued locally. It will auto-sync when online.');
            this.clear();
            this.checkOfflineCount();
        };
        tx.onerror = (e) => {
            alert('Failed to save offline order.');
        };
    },

    checkOfflineCount() {
        if (!this.db) return;
        const tx = this.db.transaction('orders', 'readonly');
        const store = tx.objectStore('orders');
        const countReq = store.count();
        countReq.onsuccess = () => {
            const count = countReq.result;
            this.updateOnlineStatus(navigator.onLine, count);
            if (count > 0 && navigator.onLine) {
                this.syncOfflineOrders();
            }
        };
    },

    updateOnlineStatus(online, offlineCount = 0) {
        const badge = document.getElementById('connectionStatus');
        const text = document.getElementById('statusText');
        if (!badge) return;
        
        if (online) {
            if (offlineCount > 0) {
                badge.className = 'badge bg-warning me-2 d-flex align-items-center gap-1';
                text.textContent = `Syncing ${offlineCount} order(s)...`;
            } else {
                badge.className = 'badge bg-success me-2 d-flex align-items-center gap-1';
                text.textContent = 'Online';
            }
        } else {
            badge.className = 'badge bg-danger me-2 d-flex align-items-center gap-1';
            text.textContent = `Offline (${offlineCount} queued)`;
        }
    },

    isSyncing: false,
    syncOfflineOrders() {
        if (this.isSyncing) return;
        this.isSyncing = true;
        const spinner = document.getElementById('syncSpinner');
        if (spinner) spinner.classList.remove('d-none');
        
        const tx = this.db.transaction('orders', 'readonly');
        const store = tx.objectStore('orders');
        const getReq = store.getAll();
        
        getReq.onsuccess = () => {
            const queued = getReq.result;
            if (queued.length === 0) {
                this.isSyncing = false;
                if (spinner) spinner.classList.add('d-none');
                return;
            }
            
            let chain = Promise.resolve();
            queued.forEach(order => {
                chain = chain.then(() => {
                    return postJSON(BASE_URL + '/api/process_sale.php', order)
                        .then(res => {
                            if (res.ok) {
                                return new Promise((resolve) => {
                                    const delTx = this.db.transaction('orders', 'readwrite');
                                    const delStore = delTx.objectStore('orders');
                                    delStore.delete(order.id);
                                    delTx.oncomplete = () => resolve();
                                });
                            } else if (res.error && /security token|sign in|session/i.test(res.error)) {
                                throw new Error('Your session expired. Sign in again, then reopen POS to sync queued orders.');
                            } else {
                                throw new Error(res.error || 'Sync failed');
                            }
                        });
                });
            });
            
            chain.then(() => {
                this.isSyncing = false;
                if (spinner) spinner.classList.add('d-none');
                this.checkOfflineCount();
                alert('All offline orders successfully synced to server!');
                location.reload();
            }).catch(err => {
                console.error('Offline sync interrupted: ', err);
                alert(err.message || 'Offline sync paused. Your queued orders remain safely on this device.');
                this.isSyncing = false;
                if (spinner) spinner.classList.add('d-none');
                this.checkOfflineCount();
            });
        };
    },

    // 💳 PAY & COMPLETE SALE (Paid)
    checkout() {
        if (!this.selectedTableId) {
            toast('Select a table first.', 'warn');
            this.showTablesView();
            return;
        }
        if (!this.cart.length) {
            toast('Cart is empty. Add food items to complete the sale.', 'warn');
            return;
        }

        const waiterSelect = document.getElementById('waiterSelect');
        const waiterId = waiterSelect ? waiterSelect.value : '';
        if (!waiterId) {
            toast('Please select a waiter for this order.', 'warn');
            return;
        }

        const selectedTable = TABLES.find(t => t.id == this.selectedTableId);

        const t = this.totals();
        const btn = document.getElementById('checkoutBtn');
        const restore = () => { btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i> Pay & Complete Sale (<span id="chargeAmt"></span>)'; this.render(); };
        btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Processing Payment…';

        // Cancel any pending debounced sync so it can't re-create the table order after checkout clears it.
        clearTimeout(this._syncTimer);

        const payload = {
            client_order_id: (self.crypto && crypto.randomUUID)
                ? crypto.randomUUID()
                : 'ord-' + Date.now() + '-' + Math.random().toString(16).slice(2),
            items: this.cart.map(i => ({ id: i.id, qty: i.qty })),
            discount: t.disc,
            points_redeemed: t.redeemPoints,
            payment_method: this.payment,
            customer_id: document.getElementById('customerSelect').value,
            waiter_id: waiterId,
            table_id: this.selectedTableId,
            table_name: selectedTable ? selectedTable.table_number : null,
            note: document.getElementById('cNote').value
        };

        if (!navigator.onLine) {
            this.queueOfflineOrder(payload);
            restore();
            return;
        }

        postJSON(BASE_URL + '/api/process_sale.php', payload)
        .then(res => {
            if (res.ok) {
                // Clear table draft order from database & update status to available
                this.clearTableOrderDB(this.selectedTableId);
                
                // Open final tax receipt
                window.open(BASE_URL + '/receipt.php?no=' + encodeURIComponent(res.receipt_no), '_blank');
                
                this.cart = [];
                if (this.selectedTableId) {
                    this.carts[this.selectedTableId] = [];
                }
                alert(`Payment received successfully! Receipt ${res.receipt_no} generated.`);
                location.reload();
            } else {
                alert(res.error || 'Sale failed.');
                restore();
            }
        }).catch(err => {
            console.error('Checkout API error: ', err);
            if (!navigator.onLine || err.name === 'TypeError') {
                this.queueOfflineOrder(payload);
            } else {
                alert('Checkout error: ' + (err.message || 'Server error occurred.'));
            }
            restore();
        });
    },

    // ---- 🧾 CHARGE TO CUSTOMER ACCOUNT (Credit) ----
    chargeModal: null,

    openChargeAccount() {
        if (!this.selectedTableId) { toast('Select a table first.', 'warn'); this.showTablesView(); return; }
        if (!this.cart.length) { toast('Cart is empty. Add food items before charging to an account.', 'warn'); return; }

        const t = this.totals();
        document.getElementById('caTotal').textContent = fmtMoney(t.total);
        this.populateAccountCustomers();

        if (!this.chargeModal) this.chargeModal = new bootstrap.Modal('#chargeAccountModal');
        this.chargeModal.show();
    },

    accountCustomers() {
        // Only weekly / monthly registered account holders can be charged.
        return (CUSTOMERS || []).filter(c => c.account_type === 'weekly' || c.account_type === 'monthly');
    },

    populateAccountCustomers(filter = '') {
        const sel = document.getElementById('caCustomer');
        const empty = document.getElementById('caEmpty');
        const q = filter.trim().toLowerCase();
        const list = this.accountCustomers().filter(c =>
            !q || (c.name || '').toLowerCase().includes(q) || (c.phone || '').toLowerCase().includes(q));

        sel.innerHTML = list.map(c =>
            `<option value="${c.id}">${c.name} — ${c.account_type === 'weekly' ? 'Weekly' : 'Monthly'}${c.phone ? ' · ' + c.phone : ''}</option>`
        ).join('');

        empty.classList.toggle('d-none', list.length > 0);

        // Preselect the customer already chosen in the cart, if they qualify.
        const current = document.getElementById('customerSelect')?.value;
        if (current && list.some(c => c.id == current)) {
            sel.value = current;
        }
    },

    filterAccountCustomers() {
        this.populateAccountCustomers(document.getElementById('caSearch').value);
    },

    confirmChargeAccount() {
        const sel = document.getElementById('caCustomer');
        const customerId = sel ? sel.value : '';
        if (!customerId) { toast('Select a registered weekly/monthly account customer.', 'warn'); return; }
        if (!this.cart.length) { toast('Cart is empty.', 'warn'); return; }

        const waiterId = document.getElementById('waiterSelect')?.value || '';
        const t = this.totals();
        const btn = document.getElementById('caConfirmBtn');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Charging…';

        // Cancel any pending debounced sync so it can't re-create the table order after the charge clears it.
        clearTimeout(this._syncTimer);

        const selectedTable = TABLES.find(x => x.id == this.selectedTableId);
        const payload = {
            client_order_id: (self.crypto && crypto.randomUUID)
                ? crypto.randomUUID()
                : 'crd-' + Date.now() + '-' + Math.random().toString(16).slice(2),
            items: this.cart.map(i => ({ id: i.id, qty: i.qty })),
            discount: t.disc,
            customer_id: customerId,
            waiter_id: waiterId,
            table_id: this.selectedTableId,
            note: document.getElementById('cNote').value
        };

        postJSON(BASE_URL + '/api/charge_account.php', payload)
        .then(res => {
            if (res.ok) {
                if (this.chargeModal) this.chargeModal.hide();
                this.cart = [];
                if (this.selectedTableId) this.carts[this.selectedTableId] = [];
                const tbl = TABLES.find(x => x.id == this.selectedTableId);
                if (tbl) tbl.status = 'available';
                alert(`Order ${res.order_no} charged to ${res.customer}'s account (${fmtMoney(res.total)}). Table cleared.`);
                location.reload();
            } else {
                alert(res.error || 'Could not charge to account.');
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-check me-1"></i> Confirm Account Charge';
            }
        })
        .catch(err => {
            alert('Charge error: ' + (err.message || 'Server error.'));
            btn.disabled = false;
            btn.innerHTML = '<i class="fa-solid fa-check me-1"></i> Confirm Account Charge';
        });
    },

    // ---- Loyalty Operations ----
    customerChanged() {
        const id = document.getElementById('customerSelect').value;
        const cust = CUSTOMERS.find(c => c.id == id);
        const pts = cust ? parseInt(cust.loyalty_points) || 0 : 0;
        
        document.getElementById('loyaltyBalanceText').textContent = `Balance: ${pts} pts`;
        
        const toggleDiv = document.getElementById('redeemToggleDiv');
        const inputDiv = document.getElementById('redeemInputDiv');
        const checkbox = document.getElementById('redeemCheckbox');
        const pointsInput = document.getElementById('redeemedPoints');
        
        if (pts > 0) {
            toggleDiv.classList.remove('d-none');
        } else {
            toggleDiv.classList.add('d-none');
            checkbox.checked = false;
            inputDiv.classList.add('d-none');
            pointsInput.value = 0;
        }
        this.render();
    },

    toggleRedeem() {
        const checkbox = document.getElementById('redeemCheckbox');
        const inputDiv = document.getElementById('redeemInputDiv');
        const pointsInput = document.getElementById('redeemedPoints');
        
        if (checkbox.checked) {
            inputDiv.classList.remove('d-none');
            
            const sub = this.cart.reduce((s, i) => s + i.price * i.qty, 0);
            const disc = Math.min(parseFloat(document.getElementById('cDiscount').value) || 0, sub);
            const maxPointsNeeded = Math.floor(sub - disc);
            
            const id = document.getElementById('customerSelect').value;
            const cust = CUSTOMERS.find(c => c.id == id);
            const pts = cust ? parseInt(cust.loyalty_points) || 0 : 0;
            
            pointsInput.value = Math.min(pts, maxPointsNeeded);
        } else {
            inputDiv.classList.add('d-none');
            pointsInput.value = 0;
        }
        this.render();
    },

    calculateRedemption() {
        this.render();
    },

    // ---- Quick Editing Operations ----
    populateSelectors() {
        const pcat = document.getElementById('pcat');
        const psup = document.getElementById('psup');
        if (pcat) {
            pcat.innerHTML = '<option value="">—</option>' +
                CATEGORIES.map(c => `<option value="${c.id}">${c.name}</option>`).join('');
        }
        if (psup) {
            psup.innerHTML = '<option value="">—</option>' +
                SUPPLIERS.map(s => `<option value="${s.id}">${s.name}</option>`).join('');
        }
    },

    addProduct() {
        document.getElementById('productForm').reset();
        document.getElementById('pmTitle').textContent = 'Add Product';
        document.getElementById('pid').value = '';
        document.getElementById('pexisting').value = '';
        this.prodModal.show();
    },

    editProduct(id) {
        const p = PRODUCTS.find(x => x.id == id);
        if (!p) return;
        document.getElementById('productForm').reset();
        document.getElementById('pmTitle').textContent = 'Edit Product';
        document.getElementById('pid').value = p.id;
        document.getElementById('pname').value = p.name;
        document.getElementById('psku').value = p.sku || '';
        document.getElementById('pbarcode').value = p.barcode || '';
        document.getElementById('pcat').value = p.category_id || '';
        document.getElementById('psup').value = p.supplier_id || '';
        document.getElementById('pbuy').value = p.purchase_price;
        document.getElementById('psell').value = p.selling_price;
        document.getElementById('pstock').value = p.stock_qty;
        document.getElementById('plow').value = p.low_stock || 5;
        document.getElementById('pexp').value = p.expiry_date || '';
        document.getElementById('pexisting').value = p.image || '';
        this.prodModal.show();
    },

    addCat() {
        document.getElementById('catForm').reset();
        document.getElementById('cmTitle').textContent = 'Add Category';
        document.getElementById('cid').value = '';
        document.getElementById('cicon').value = 'fa-mug-hot';
        this.catModal.show();
    },

    editCat(id) {
        const c = CATEGORIES.find(x => x.id == id);
        if (!c) return;
        document.getElementById('catForm').reset();
        document.getElementById('cmTitle').textContent = 'Edit Category';
        document.getElementById('cid').value = c.id;
        document.getElementById('cname').value = c.name;
        document.getElementById('cicon').value = c.icon || 'fa-mug-hot';
        this.catModal.show();
    },

    setupFormListeners() {
        document.getElementById('productForm').addEventListener('submit', e => {
            e.preventDefault();
            const btn = document.getElementById('saveProductBtn');
            const originalText = btn.textContent;
            btn.disabled = true;
            btn.textContent = 'Saving...';

            const formData = new FormData(e.target);
            fetch(BASE_URL + '/api/save_product.php', {
                method: 'POST',
                headers: { 'X-CSRF-Token': window.CSRF || '' },
                body: formData
            })
            .then(r => r.json())
            .then(res => {
                btn.disabled = false;
                btn.textContent = originalText;
                if (res.ok) {
                    const idx = PRODUCTS.findIndex(p => p.id == res.product.id);
                    if (idx !== -1) {
                        PRODUCTS[idx] = res.product;
                    } else {
                        PRODUCTS.push(res.product);
                    }
                    POS.grid();
                    POS.prodModal.hide();
                } else {
                    alert(res.error || 'Failed to save product.');
                }
            })
            .catch(err => {
                btn.disabled = false;
                btn.textContent = originalText;
                alert('Connection error occurred.');
            });
        });

        document.getElementById('catForm').addEventListener('submit', e => {
            e.preventDefault();
            const btn = document.getElementById('saveCatBtn');
            const originalText = btn.textContent;
            btn.disabled = true;
            btn.textContent = 'Saving...';

            const formData = new FormData(e.target);
            fetch(BASE_URL + '/api/save_category.php', {
                method: 'POST',
                headers: { 'X-CSRF-Token': window.CSRF || '' },
                body: formData
            })
            .then(r => r.json())
            .then(res => {
                btn.disabled = false;
                btn.textContent = originalText;
                if (res.ok) {
                    const idx = CATEGORIES.findIndex(c => c.id == res.category.id);
                    if (idx !== -1) {
                        CATEGORIES[idx] = res.category;
                    } else {
                        CATEGORIES.push(res.category);
                    }
                    POS.cats();
                    POS.populateSelectors();
                    POS.catModal.hide();
                } else {
                    alert(res.error || 'Failed to save category.');
                }
            })
            .catch(err => {
                btn.disabled = false;
                btn.textContent = originalText;
                alert('Connection error occurred.');
            });
        });
    }
};

// Wire up events on DOMContentLoaded
document.addEventListener('DOMContentLoaded', () => {
    POS.init();

    document.getElementById('posSearch')?.addEventListener('input', e => { 
        POS.search = e.target.value; 
        POS.grid(); 
    });

    document.querySelectorAll('.pay-opt').forEach(o => o.addEventListener('click', () => {
        document.querySelectorAll('.pay-opt').forEach(x => x.classList.remove('active'));
        o.classList.add('active'); 
        POS.payment = o.dataset.pay;
    }));
});

// ---- Pay Bill (M-Pesa) — show the business Paybill/Till for manual payment ----
function openPayBill() {
    const num = (window.MPESA_PAYBILL || '').trim();
    if (!num) return;
    let acct = (window.MPESA_ACCOUNT || '').trim();
    if (!acct) {
        const t = document.getElementById('selectedTableName');
        const name = t ? t.textContent.trim() : '';
        if (name && name.toLowerCase() !== 'select table') acct = name;
    }
    document.getElementById('pbNumber').textContent = num;
    const wrap = document.getElementById('pbAccountWrap');
    if (acct) { document.getElementById('pbAccount').textContent = acct; wrap.style.display = ''; }
    else { wrap.style.display = 'none'; }
    document.getElementById('pbAmount').textContent = document.getElementById('cTotal').textContent;
    new bootstrap.Modal('#payBillModal').show();
}
</script>

<!-- Pay Bill (M-Pesa) modal -->
<div class="modal fade" id="payBillModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header">
      <h5 class="modal-title"><i class="fa-solid fa-mobile-screen me-1"></i> Pay via M-Pesa</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
    </div>
    <div class="modal-body text-center">
      <p class="text-muted mb-3">Ask the customer to pay on their phone:</p>
      <div class="mb-2">1. <strong>M-Pesa</strong> → <strong>Lipa na M-Pesa</strong> → <strong>Pay Bill</strong></div>
      <div class="p-3 my-2 rounded bg-body-tertiary">
        <div class="text-muted small text-uppercase">Business No. (Paybill / Till)</div>
        <div id="pbNumber" class="display-6 fw-bold text-brand"></div>
      </div>
      <div id="pbAccountWrap" class="mb-2">Account: <strong id="pbAccount"></strong></div>
      <div class="fs-5">Amount: <strong id="pbAmount" class="text-success"></strong></div>
      <hr>
      <small class="text-muted">Once the customer confirms payment, select <strong>M-Pesa</strong> and complete the sale.</small>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button></div>
  </div></div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
