<?php
require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'POST':
        uploadPhoto();
        break;
    case 'DELETE':
        deletePhoto();
        break;
    case 'PUT':
        updatePhotoOrder();
        break;
    default:
        jsonResponse(['error' => 'Method not allowed'], 405);
}

// 写真アップロード
function uploadPhoto() {
    $productId = isset($_POST['product_id']) ? (int)$_POST['product_id'] : null;

    // base64で送られてきた場合
    $input = json_decode(file_get_contents('php://input'), true);
    // 店主写真の場合（owner_photo=1 or 2）
    if ($input && isset($input['owner_photo']) && isset($input['base64'])) {
        $slot = (int)$input['owner_photo']; // 1 or 2
        $base64Data = $input['base64'];

        if (preg_match('/^data:(image\/\w+);base64,(.+)$/', $base64Data, $matches)) {
            $mimeType = $matches[1];
            $imageData = base64_decode($matches[2]);
        } else {
            jsonResponse(['error' => 'base64データの形式が不正です'], 400);
        }

        $mimeToExt = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'];
        if (!isset($mimeToExt[$mimeType])) {
            jsonResponse(['error' => '対応していないファイル形式です'], 400);
        }
        $ext = $mimeToExt[$mimeType];

        if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);

        $filename = 'owner_photo' . $slot . '_' . uniqid() . '.' . $ext;
        $destPath = UPLOAD_DIR . $filename;

        if (file_put_contents($destPath, $imageData) === false) {
            jsonResponse(['error' => 'ファイルの保存に失敗しました'], 500);
        }

        jsonResponse(['success' => true, 'url' => UPLOAD_URL . $filename], 201);
    }

    if ($input && isset($input['product_id']) && isset($input['base64'])) {
        $productId = (int)$input['product_id'];
        $base64Data = $input['base64'];

        // data:image/jpeg;base64,... の形式からデータ部分を抽出
        if (preg_match('/^data:(image\/\w+);base64,(.+)$/', $base64Data, $matches)) {
            $mimeType = $matches[1];
            $imageData = base64_decode($matches[2]);
        } else {
            jsonResponse(['error' => 'base64データの形式が不正です'], 400);
        }

        $mimeToExt = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'];
        if (!isset($mimeToExt[$mimeType])) {
            jsonResponse(['error' => '対応していないファイル形式です: '.$mimeType], 400);
        }
        $ext = $mimeToExt[$mimeType];

        if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);

        $filename = 'product_' . $productId . '_' . uniqid() . '.' . $ext;
        $destPath = UPLOAD_DIR . $filename;

        if (file_put_contents($destPath, $imageData) === false) {
            jsonResponse(['error' => 'ファイルの保存に失敗しました'], 500);
        }

        $pdo = getDB();
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM product_photos WHERE product_id = ?");
        $stmt->execute([$productId]);
        $count = $stmt->fetchColumn();
        $isMain = ($count == 0) ? 1 : 0;

        $stmt = $pdo->prepare("SELECT COALESCE(MAX(sort_order), -1) + 1 FROM product_photos WHERE product_id = ?");
        $stmt->execute([$productId]);
        $sortOrder = $stmt->fetchColumn();

        $stmt = $pdo->prepare("INSERT INTO product_photos (product_id, filename, original_name, sort_order, is_main) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$productId, $filename, 'photo.'.$ext, $sortOrder, $isMain]);

        jsonResponse(['success'=>true, 'id'=>$pdo->lastInsertId(), 'filename'=>$filename, 'url'=>UPLOAD_URL.$filename, 'is_main'=>$isMain], 201);
    }

    // FormDataで送られてきた場合（従来通り）
    if (!$productId) {
        jsonResponse(['error' => 'product_idが必要です'], 400);
    }

    if (empty($_FILES['photo'])) {
        jsonResponse(['error' => 'ファイルが送信されていません。$_FILES=' . json_encode($_FILES) . ' $_POST=' . json_encode($_POST)], 400);
    }

    // アップロードディレクトリ確認・作成
    if (!is_dir(UPLOAD_DIR)) {
        if (!mkdir(UPLOAD_DIR, 0755, true)) {
            jsonResponse(['error' => 'uploadsフォルダの作成に失敗しました: ' . UPLOAD_DIR], 500);
        }
    }

    // uploadsフォルダの書き込み権限チェック
    if (!is_writable(UPLOAD_DIR)) {
        jsonResponse(['error' => 'uploadsフォルダに書き込み権限がありません: ' . UPLOAD_DIR], 500);
    }

    $file = $_FILES['photo'];

    // ファイルタイプを実際のバイナリから判定（MIMEタイプ偽装対策＆信頼性向上）
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $realMime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    // バリデーション
    if ($file['size'] > MAX_FILE_SIZE) {
        jsonResponse(['error' => 'ファイルサイズが5MBを超えています'], 400);
    }
    $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    if (!in_array($realMime, $allowedMimes)) {
        jsonResponse(['error' => '対応していないファイル形式です（JPEG/PNG/GIF/WebP）: ' . $realMime], 400);
    }

    // MIMEタイプから拡張子を決定（元のファイル名に依存しない）
    $mimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
    ];
    $ext = $mimeToExt[$realMime];
    $filename = 'product_' . $productId . '_' . uniqid() . '.' . strtolower($ext);
    $destPath = UPLOAD_DIR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        jsonResponse(['error' => 'ファイルの保存に失敗しました'], 500);
    }

    $pdo = getDB();

    // 最初の1枚はメイン写真に設定
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM product_photos WHERE product_id = ?");
    $stmt->execute([$productId]);
    $count = $stmt->fetchColumn();
    $isMain = ($count == 0) ? 1 : 0;

    // sort_order は現在の最大値+1
    $stmt = $pdo->prepare("SELECT COALESCE(MAX(sort_order), -1) + 1 FROM product_photos WHERE product_id = ?");
    $stmt->execute([$productId]);
    $sortOrder = $stmt->fetchColumn();

    // DB登録
    $stmt = $pdo->prepare("
        INSERT INTO product_photos (product_id, filename, original_name, sort_order, is_main)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([$productId, $filename, $file['name'], $sortOrder, $isMain]);

    jsonResponse([
        'success'  => true,
        'id'       => $pdo->lastInsertId(),
        'filename' => $filename,
        'url'      => UPLOAD_URL . $filename,
        'is_main'  => $isMain,
    ], 201);
}

// 写真削除
function deletePhoto() {
    $data = json_decode(file_get_contents('php://input'), true);
    $photoId = isset($data['id']) ? (int)$data['id'] : null;
    if (!$photoId) jsonResponse(['error' => 'IDが必要です'], 400);

    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT * FROM product_photos WHERE id = ?");
    $stmt->execute([$photoId]);
    $photo = $stmt->fetch();

    if (!$photo) jsonResponse(['error' => '写真が見つかりません'], 404);

    // ファイル削除
    $path = UPLOAD_DIR . $photo['filename'];
    if (file_exists($path)) unlink($path);

    // DB削除
    $stmt = $pdo->prepare("DELETE FROM product_photos WHERE id = ?");
    $stmt->execute([$photoId]);

    // メイン写真だった場合、次の写真をメインに設定
    if ($photo['is_main']) {
        $stmt = $pdo->prepare("
            UPDATE product_photos SET is_main = 1
            WHERE product_id = ? ORDER BY sort_order ASC LIMIT 1
        ");
        $stmt->execute([$photo['product_id']]);
    }

    jsonResponse(['success' => true]);
}

// 写真順番・メイン変更
function updatePhotoOrder() {
    $data = json_decode(file_get_contents('php://input'), true);
    $pdo = getDB();

    // メイン写真変更
    if (isset($data['set_main'])) {
        $photoId = (int)$data['set_main'];
        $stmt = $pdo->prepare("SELECT product_id FROM product_photos WHERE id = ?");
        $stmt->execute([$photoId]);
        $photo = $stmt->fetch();

        if ($photo) {
            $pdo->prepare("UPDATE product_photos SET is_main = 0 WHERE product_id = ?")->execute([$photo['product_id']]);
            $pdo->prepare("UPDATE product_photos SET is_main = 1 WHERE id = ?")->execute([$photoId]);
        }
        jsonResponse(['success' => true]);
    }

    // 並び順変更（配列で受け取り）
    if (isset($data['orders']) && is_array($data['orders'])) {
        $stmt = $pdo->prepare("UPDATE product_photos SET sort_order = ? WHERE id = ?");
        foreach ($data['orders'] as $order) {
            $stmt->execute([(int)$order['sort_order'], (int)$order['id']]);
        }
        jsonResponse(['success' => true]);
    }

    jsonResponse(['error' => '不正なリクエスト'], 400);
}
