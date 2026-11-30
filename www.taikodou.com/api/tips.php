<?php
require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;

switch ($method) {
    case 'GET':    getTips(); break;
    case 'POST':   createTip(); break;
    case 'PUT':    updateTip($id); break;
    case 'PATCH':  reorderTips(); break;
    case 'DELETE': deleteTip($id); break;
    default: jsonResponse(['error' => 'Method not allowed'], 405);
}

// 予約投稿の自動公開（アクセス時に判定）
function autoPublishScheduled($pdo) {
    $stmt = $pdo->prepare("
        UPDATE tips SET published=1, publish_at=NULL
        WHERE published=0 AND publish_at IS NOT NULL AND publish_at <= NOW()
    ");
    $stmt->execute();
}

function getTips() {
    $pdo = getDB();
    autoPublishScheduled($pdo);
    $pub = isset($_GET['published']) ? (int)$_GET['published'] : null;
    if ($pub !== null) {
        $stmt = $pdo->prepare("SELECT * FROM tips WHERE published=? ORDER BY sort_order ASC, created_at DESC, id DESC");
        $stmt->execute([$pub]);
    } else {
        $stmt = $pdo->query("SELECT * FROM tips ORDER BY sort_order ASC, created_at DESC, id DESC");
    }
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) {
        $r['id']        = (int)$r['id'];
        $r['title']     = (string)($r['title']    ?? '');
        $r['content']   = (string)($r['content']   ?? '');
        $r['thumbnail'] = (string)($r['thumbnail'] ?? '');
        $r['published'] = (bool)$r['published'];
        $r['publish_at'] = $r['publish_at'] ?? null;
    }
    jsonResponse($rows);
}

function createTip() {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!$data || empty($data['title'])) jsonResponse(['error' => 'タイトルは必須です'], 400);
    $pdo = getDB();
    $title   = is_array($data['title'])   ? implode('', $data['title'])   : (string)($data['title']   ?? '');
    $content = is_array($data['content']) ? implode('', $data['content']) : (string)($data['content'] ?? '');
    // サムネイル処理
    $thumbnailPath = null;
    if (!empty($data['thumbnail']) && strpos($data['thumbnail'], 'data:image') === 0) {
        $thumbnailPath = saveTipImage($data['thumbnail']);
    } elseif (!empty($data['thumbnail'])) {
        $thumbnailPath = $data['thumbnail'];
    }
    $publishAt = !empty($data['publish_at']) ? $data['publish_at'] : null;
    $published = $publishAt ? 0 : (isset($data['published']) ? (int)$data['published'] : 0);
    // sort_orderを現在の最小値-1に設定（新着が常に上に来る）
    $minStmt = $pdo->query("SELECT MIN(sort_order) as min_order FROM tips");
    $minRow = $minStmt->fetch();
    $sortOrder = ($minRow && $minRow['min_order'] !== null) ? (int)$minRow['min_order'] - 1 : 0;

    $stmt = $pdo->prepare("INSERT INTO tips (title, content, thumbnail, published, publish_at, sort_order) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([$title, $content, $thumbnailPath, $published, $publishAt, $sortOrder]);
    jsonResponse(['success' => true, 'id' => $pdo->lastInsertId()], 201);
}

function updateTip($id) {
    if (!$id) jsonResponse(['error' => 'IDが必要です'], 400);
    $data = json_decode(file_get_contents('php://input'), true);
    $pdo  = getDB();
    $title   = is_array($data['title'])   ? implode('', $data['title'])   : (string)($data['title']   ?? '');
    $content = is_array($data['content']) ? implode('', $data['content']) : (string)($data['content'] ?? '');
    $thumbnailPath = isset($data['thumbnail']) ? $data['thumbnail'] : null;
    if (!empty($data['thumbnail']) && strpos($data['thumbnail'], 'data:image') === 0) {
        $thumbnailPath = saveTipImage($data['thumbnail']);
    }
    $publishAt = !empty($data['publish_at']) ? $data['publish_at'] : null;
    $published = $publishAt ? 0 : (isset($data['published']) ? (int)$data['published'] : 0);
    $stmt = $pdo->prepare("UPDATE tips SET title=?, content=?, thumbnail=?, published=?, publish_at=?, updated_at=NOW() WHERE id=?");
    $stmt->execute([$title, $content, $thumbnailPath, $published, $publishAt, $id]);
    jsonResponse(['success' => true]);
}

function reorderTips() {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!isset($data['order']) || !is_array($data['order'])) {
        jsonResponse(['error' => '並び順データが不正です'], 400);
    }
    $pdo = getDB();
    $stmt = $pdo->prepare("UPDATE tips SET sort_order=? WHERE id=?");
    foreach ($data['order'] as $i => $id) {
        $stmt->execute([$i + 1, (int)$id]);
    }
    jsonResponse(['success' => true]);
}

function deleteTip($id) {
    if (!$id) jsonResponse(['error' => 'IDが必要です'], 400);
    $pdo = getDB();
    $pdo->prepare("DELETE FROM tips WHERE id=?")->execute([$id]);
    jsonResponse(['success' => true]);
}

function saveTipImage($base64Data) {
    if (preg_match('/^data:(image\/\w+);base64,(.+)$/', $base64Data, $matches)) {
        $mimeType  = $matches[1];
        $imageData = base64_decode($matches[2]);
        $mimeToExt = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'];
        $ext = isset($mimeToExt[$mimeType]) ? $mimeToExt[$mimeType] : 'jpg';
        if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
        $filename = 'tip_' . uniqid() . '.' . $ext;
        file_put_contents(UPLOAD_DIR . $filename, $imageData);
        return UPLOAD_URL . $filename;
    }
    return null;
}
