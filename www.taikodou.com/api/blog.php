<?php
require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;

switch ($method) {
    case 'GET':
        getPosts();
        break;
    case 'POST':
        createPost();
        break;
    case 'PUT':
        updatePost($id);
        break;
    case 'PATCH':
        reorderPosts();
        break;
    case 'DELETE':
        deletePost($id);
        break;
    default:
        jsonResponse(['error' => 'Method not allowed'], 405);
}

// 予約投稿の自動公開（アクセス時に判定）
function autoPublishScheduled($pdo) {
    $stmt = $pdo->prepare("
        UPDATE blog_posts SET published=1, publish_at=NULL
        WHERE published=0 AND publish_at IS NOT NULL AND publish_at <= NOW()
    ");
    $stmt->execute();
}

// ブログ一覧取得
function getPosts() {
    $pdo = getDB();
    autoPublishScheduled($pdo);
    $stmt = $pdo->query("SELECT * FROM blog_posts ORDER BY sort_order ASC, created_at DESC");
    $posts = $stmt->fetchAll();
    foreach ($posts as &$p) {
        $p['id']         = (int)$p['id'];
        $p['title']      = is_array($p['title'])   ? implode('', $p['title'])   : (string)($p['title']   ?? '');
        $p['content']    = is_array($p['content'])  ? implode('', $p['content'])  : (string)($p['content']  ?? '');
        $p['thumbnail']  = is_array($p['thumbnail']) ? implode('', $p['thumbnail']) : (string)($p['thumbnail'] ?? '');
        $p['published']  = (bool)$p['published'];
        $p['publish_at'] = $p['publish_at'] ?? null;
    }
    jsonResponse($posts);
}

// ブログ投稿
function createPost() {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!$data || empty($data['title'])) {
        jsonResponse(['error' => 'タイトルは必須です'], 400);
    }

    $pdo = getDB();

    // サムネイル（base64）の処理
    $thumbnailPath = null;
    if (!empty($data['thumbnail']) && strpos($data['thumbnail'], 'data:image') === 0) {
        $thumbnailPath = saveThumbnail($data['thumbnail'], $pdo);
    }

    $title   = is_array($data['title'])   ? implode('', $data['title'])   : (string)($data['title']   ?? '');
    $content = is_array($data['content']) ? implode('', $data['content']) : (string)($data['content'] ?? '');
    $publishAt = !empty($data['publish_at']) ? $data['publish_at'] : null;
    // 予約日時がある場合は未公開で保存
    $published = $publishAt ? 0 : (isset($data['published']) ? (int)$data['published'] : 0);

    $stmt = $pdo->prepare("
        INSERT INTO blog_posts (title, content, published, publish_at, thumbnail, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, NOW(), NOW())
    ");
    $stmt->execute([
        $title,
        $content,
        $published,
        $publishAt,
        $thumbnailPath,
    ]);

    jsonResponse(['success' => true, 'id' => $pdo->lastInsertId()], 201);
}

// ブログ更新
function updatePost($id) {
    if (!$id) jsonResponse(['error' => 'IDが必要です'], 400);

    $data = json_decode(file_get_contents('php://input'), true);
    $pdo = getDB();

    // サムネイル処理
    $thumbnailPath = isset($data['thumbnail']) ? $data['thumbnail'] : null;
    if (!empty($data['thumbnail']) && strpos($data['thumbnail'], 'data:image') === 0) {
        $thumbnailPath = saveThumbnail($data['thumbnail'], $pdo);
    }

    $title   = is_array($data['title'])   ? implode('', $data['title'])   : (string)($data['title']   ?? '');
    $content = is_array($data['content']) ? implode('', $data['content']) : (string)($data['content'] ?? '');
    $publishAt = !empty($data['publish_at']) ? $data['publish_at'] : null;
    $published = $publishAt ? 0 : (isset($data['published']) ? (int)$data['published'] : 0);

    $stmt = $pdo->prepare("
        UPDATE blog_posts SET
            title=?, content=?, published=?, publish_at=?, thumbnail=?, updated_at=NOW()
        WHERE id=?
    ");
    $stmt->execute([
        $title,
        $content,
        $published,
        $publishAt,
        $thumbnailPath,
        $id,
    ]);

    jsonResponse(['success' => true]);
}

// ブログ削除
function deletePost($id) {
    if (!$id) jsonResponse(['error' => 'IDが必要です'], 400);

    $pdo = getDB();

    // サムネイル画像ファイルを削除
    $stmt = $pdo->prepare("SELECT thumbnail FROM blog_posts WHERE id = ?");
    $stmt->execute([$id]);
    $post = $stmt->fetch();
    if ($post && $post['thumbnail']) {
        $file = UPLOAD_DIR . basename($post['thumbnail']);
        if (file_exists($file)) unlink($file);
    }

    $stmt = $pdo->prepare("DELETE FROM blog_posts WHERE id = ?");
    $stmt->execute([$id]);

    jsonResponse(['success' => true]);
}

// 並び順一括更新
function reorderPosts() {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!isset($data['order']) || !is_array($data['order'])) {
        jsonResponse(['error' => '並び順データが不正です'], 400);
    }
    $pdo = getDB();
    $stmt = $pdo->prepare("UPDATE blog_posts SET sort_order=? WHERE id=?");
    foreach ($data['order'] as $i => $id) {
        $stmt->execute([$i + 1, (int)$id]);
    }
    jsonResponse(['success' => true]);
}

// サムネイル保存（base64 → ファイル）
function saveThumbnail($base64Data, $pdo) {
    if (preg_match('/^data:(image\/\w+);base64,(.+)$/', $base64Data, $matches)) {
        $mimeType  = $matches[1];
        $imageData = base64_decode($matches[2]);
        $mimeToExt = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'];
        $ext = isset($mimeToExt[$mimeType]) ? $mimeToExt[$mimeType] : 'jpg';

        if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);

        $filename = 'blog_' . uniqid() . '.' . $ext;
        $destPath = UPLOAD_DIR . $filename;
        file_put_contents($destPath, $imageData);
        return UPLOAD_URL . $filename;
    }
    return null;
}
