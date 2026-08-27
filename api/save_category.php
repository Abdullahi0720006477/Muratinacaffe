<?php
/**
 * API: Save/Edit category via AJAX.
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
$icon = trim($_POST['icon'] ?? '') ?: 'fa-mug-hot';

if (empty($name)) {
    json_out(['ok' => false, 'error' => 'Category name is required.'], 422);
}

$pdo = db();

try {
    if ($id) {
        $stmt = $pdo->prepare('UPDATE categories SET name=?, icon=? WHERE id=?');
        $stmt->execute([$name, $icon, $id]);
        audit('category_save', "Edited category $name via POS");
    } else {
        $stmt = $pdo->prepare('INSERT INTO categories (name, icon) VALUES (?,?)');
        $stmt->execute([$name, $icon]);
        $id = (int)$pdo->lastInsertId();
        audit('category_save', "Created category $name via POS");
    }

    json_out([
        'ok' => true,
        'category' => [
            'id' => $id,
            'name' => $name,
            'icon' => $icon
        ]
    ]);
} catch (Throwable $e) {
    error_log('Save category failed: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Could not save the category. Please retry.'], 500);
}
