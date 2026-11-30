<?php
require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$category = isset($_GET['category']) ? $_GET['category'] : null;

switch ($method) {
    case 'GET':
        if ($id) {
            getProduct($id);
        } else {
            getProducts($category);
        }
        break;
    case 'POST':
        createProduct();
        break;
    case 'PUT':
        updateProduct($id);
        break;
    case 'DELETE':
        deleteProduct($id);
        break;
    default:
        jsonResponse(['error' => 'Method not allowed'], 405);
}

// 商品一覧取得
function getProducts($category = null) {
    $pdo = getDB();
    $sql = "
        SELECT p.*,
            (SELECT filename FROM product_photos
             WHERE product_id = p.id AND is_main = 1 LIMIT 1) AS main_photo,
            (SELECT COUNT(*) FROM product_photos WHERE product_id = p.id) AS photo_count
        FROM products p
        WHERE p.is_active = 1
    ";
    $params = [];
    if ($category) {
        $sql .= " AND p.category = ?";
        $params[] = $category;
    }
    $sql .= " ORDER BY p.sort_order ASC, p.created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $products = $stmt->fetchAll();

    // 写真URLを整形
    foreach ($products as &$p) {
        $p['main_photo_url'] = $p['main_photo']
            ? UPLOAD_URL . $p['main_photo']
            : null;
    }

    jsonResponse($products);
}

// 商品詳細取得（写真一覧つき）
function getProduct($id) {
    $pdo = getDB();

    // 商品情報
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ? AND is_active = 1");
    $stmt->execute([$id]);
    $product = $stmt->fetch();

    if (!$product) {
        jsonResponse(['error' => '商品が見つかりません'], 404);
    }

    // 写真一覧
    $stmt = $pdo->prepare("SELECT * FROM product_photos WHERE product_id = ? ORDER BY sort_order ASC");
    $stmt->execute([$id]);
    $photos = $stmt->fetchAll();

    foreach ($photos as &$photo) {
        $photo['url'] = UPLOAD_URL . $photo['filename'];
    }

    $product['photos'] = $photos;
    jsonResponse($product);
}

// 商品新規作成
function createProduct() {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!$data || empty($data['name']) || empty($data['category'])) {
        jsonResponse(['error' => '商品名とカテゴリは必須です'], 400);
    }

    $pdo = getDB();
    $stmt = $pdo->prepare("
        INSERT INTO products (name, category, price, description, material, size_info, stock_status, is_featured, is_active, sort_order, published)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $data['name'],
        $data['category'],
        $data['price'] ?? 0,
        $data['description'] ?? '',
        $data['material'] ?? '',
        $data['size_info'] ?? '',
        $data['stock_status'] ?? '在庫あり',
        $data['is_featured'] ?? 0,
        $data['is_active'] ?? 1,
        $data['sort_order'] ?? 0,
        $data['published'] ?? 1,
    ]);

    $newId = $pdo->lastInsertId();
    jsonResponse(['success' => true, 'id' => $newId], 201);
}

// 商品更新
function updateProduct($id) {
    if (!$id) jsonResponse(['error' => 'IDが必要です'], 400);

    $data = json_decode(file_get_contents('php://input'), true);
    $pdo = getDB();

    // publishedのみ更新する場合（公開/非公開切替）
    if (isset($data['published']) && count($data) <= 3) {
        $stmt = $pdo->prepare("UPDATE products SET published=? WHERE id=?");
        $stmt->execute([$data['published'], $id]);
        jsonResponse(['success' => true]);
        return;
    }

    $stmt = $pdo->prepare("
        UPDATE products SET
            name=?, category=?, price=?, description=?,
            material=?, size_info=?, stock_status=?,
            is_featured=?, is_active=?, sort_order=?, published=?
        WHERE id=?
    ");
    $stmt->execute([
        $data['name'],
        $data['category'],
        $data['price'] ?? 0,
        $data['description'] ?? '',
        $data['material'] ?? '',
        $data['size_info'] ?? '',
        $data['stock_status'] ?? '在庫あり',
        $data['is_featured'] ?? 0,
        $data['is_active'] ?? 1,
        $data['sort_order'] ?? 0,
        $data['published'] ?? 1,
        $id,
    ]);

    jsonResponse(['success' => true]);
}

// 商品削除
function deleteProduct($id) {
    if (!$id) jsonResponse(['error' => 'IDが必要です'], 400);

    $pdo = getDB();

    // 関連写真ファイルを削除
    $stmt = $pdo->prepare("SELECT filename FROM product_photos WHERE product_id = ?");
    $stmt->execute([$id]);
    $photos = $stmt->fetchAll();
    foreach ($photos as $photo) {
        $path = UPLOAD_DIR . $photo['filename'];
        if (file_exists($path)) unlink($path);
    }

    // DB削除（CASCADE で product_photos も削除される）
    $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
    $stmt->execute([$id]);

    jsonResponse(['success' => true]);
}
