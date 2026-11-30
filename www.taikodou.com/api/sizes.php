<?php
require_once __DIR__ . '/config.php';

$method     = $_SERVER['REQUEST_METHOD'];
$id         = isset($_GET['id'])         ? (int)$_GET['id']         : null;
$productId  = isset($_GET['product_id']) ? (int)$_GET['product_id'] : null;

switch ($method) {
    case 'GET':    getSizes($productId); break;
    case 'POST':   createSize(); break;
    case 'DELETE': deleteSize($id); break;
    default: jsonResponse(['error' => 'Method not allowed'], 405);
}

// サイズ一覧取得
function getSizes($productId) {
    $pdo = getDB();
    if ($productId) {
        $stmt = $pdo->prepare("SELECT * FROM product_sizes WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
        $stmt->execute([$productId]);
    } else {
        $stmt = $pdo->query("SELECT * FROM product_sizes ORDER BY product_id ASC, sort_order ASC");
    }
    jsonResponse($stmt->fetchAll());
}

// サイズ追加
function createSize() {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!$data || empty($data['product_id']) || empty($data['size_name'])) {
        jsonResponse(['error' => 'product_idとsize_nameは必須です'], 400);
    }

    $pdo = getDB();
    $stmt = $pdo->prepare("
        INSERT INTO product_sizes (product_id, item_name, size_name, price, sort_order)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        (int)$data['product_id'],
        $data['item_name'] ?? null,
        $data['size_name'],
        (int)($data['price'] ?? 0),
        (int)($data['sort_order'] ?? 0),
    ]);

    $newId = $pdo->lastInsertId();
    $row = $pdo->prepare("SELECT * FROM product_sizes WHERE id = ?");
    $row->execute([$newId]);
    jsonResponse($row->fetch(), 201);
}

// サイズ削除
function deleteSize($id) {
    if (!$id) jsonResponse(['error' => 'IDが必要です'], 400);
    $pdo = getDB();
    $pdo->prepare("DELETE FROM product_sizes WHERE id = ?")->execute([$id]);
    jsonResponse(['success' => true]);
}
