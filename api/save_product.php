<?php
/**
 * API: Save/Edit product via AJAX.
 * Accessible only to roles with 'products' permission.
 */
require_once __DIR__ . '/../includes/auth.php';
require_permission('products');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'Invalid request method.'], 405);
}

// Verify CSRF
require_csrf();

$id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
$name = trim($_POST['name'] ?? '');
$sku = trim($_POST['sku'] ?? '') ?: null;
$barcode = trim($_POST['barcode'] ?? '') ?: null;
$categoryId = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;
$supplierId = !empty($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : null;
$purchasePrice = (float)($_POST['purchase_price'] ?? 0);
$sellingPrice = (float)($_POST['selling_price'] ?? 0);
$stockQty = (int)($_POST['stock_qty'] ?? 0);
$lowStock = (int)($_POST['low_stock'] ?? 5);
$expiryDate = !empty($_POST['expiry_date']) ? $_POST['expiry_date'] : null;

if (empty($name)) {
    json_out(['ok' => false, 'error' => 'Product name is required.'], 422);
}
if ($purchasePrice < 0 || $sellingPrice < 0 || $stockQty < 0 || $lowStock < 0) {
    json_out(['ok' => false, 'error' => 'Prices and stock quantities cannot be negative.'], 422);
}

$pdo = db();

// Optional image upload
$image = $_POST['existing_image'] ?? null;
if (!empty($_FILES['image']['name']) && is_uploaded_file($_FILES['image']['tmp_name'])) {
    if (($_FILES['image']['size'] ?? 0) > 5 * 1024 * 1024) {
        json_out(['ok' => false, 'error' => 'Product image must be 5 MB or smaller.'], 422);
    }
    $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['image']['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if (isset($allowed[$mime]) && in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
        // Ensure products uploads directory exists
        if (!is_dir(UPLOAD_DIR . '/products')) {
            mkdir(UPLOAD_DIR . '/products', 0755, true);
        }
        $fn = 'p_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $allowed[$mime];
        if (move_uploaded_file($_FILES['image']['tmp_name'], UPLOAD_DIR . '/products/' . $fn)) {
            $image = 'uploads/products/' . $fn;
        }
    } else {
        json_out(['ok' => false, 'error' => 'Upload a valid JPG, PNG, WebP, or GIF image.'], 422);
    }
}

try {
    $fields = [
        $name, $sku, $barcode, $categoryId, $supplierId,
        $purchasePrice, $sellingPrice, $stockQty, $lowStock,
        $image, $expiryDate
    ];

    if ($id) {
        $fields[] = $id;
        $stmt = $pdo->prepare(
            'UPDATE products SET name=?, sku=?, barcode=?, category_id=?, supplier_id=?, purchase_price=?,
             selling_price=?, stock_qty=?, low_stock=?, image=?, expiry_date=? WHERE id=?'
        );
        $stmt->execute($fields);
        audit('product_save', "Edited product $name via POS");
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO products (name, sku, barcode, category_id, supplier_id, purchase_price,
             selling_price, stock_qty, low_stock, image, expiry_date) VALUES (?,?,?,?,?,?,?,?,?,?,?)'
        );
        $stmt->execute($fields);
        $id = (int)$pdo->lastInsertId();
        audit('product_save', "Created product $name via POS");
    }

    // Fetch the saved product with category icon to return
    $stmt = $pdo->prepare(
        'SELECT p.id, p.name, p.selling_price, p.stock_qty, p.category_id, p.image, c.icon AS cat_icon 
         FROM products p 
         LEFT JOIN categories c ON c.id = p.category_id 
         WHERE p.id = ?'
    );
    $stmt->execute([$id]);
    $product = $stmt->fetch();

    json_out(['ok' => true, 'product' => $product]);
} catch (Throwable $e) {
    error_log('Save product failed: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Could not save the product. Please retry.'], 500);
}
