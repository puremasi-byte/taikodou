<?php
// データベース接続設定
define('DB_HOST', getenv('TAIKODOU_DB_HOST'));
define('DB_PORT', getenv('TAIKODOU_DB_PORT'));
define('DB_NAME', getenv('TAIKODOU_DB_NAME'));
define('DB_USER', getenv('TAIKODOU_DB_USER'));
define('DB_PASS', getenv('TAIKODOU_DB_PASS'));
define('DB_CHARSET', 'utf8mb4');

// アップロード設定
define('UPLOAD_DIR', __DIR__ . '/../uploads/');

// サーバー環境に応じてUPLOAD_URLを動的に決定
function getUploadUrl() {
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
    $uri  = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
    // プレビューサーバー
    if (strpos($host, 'preview.blue') !== false || strpos($uri, '/www.taikodou.com/') !== false) {
        return '/www.taikodou.com/taikodou/uploads/';
    }
    // ★ 本番ルート運用（/taikodou/サブフォルダではない）
    return '/uploads/';  // ← /uploads/ から戻す
}
define('UPLOAD_URL', getUploadUrl());
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5MB
define('ALLOWED_TYPES', ['image/jpeg', 'image/png', 'image/gif', 'image/webp']);

// CORS・エラー設定
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// DB接続関数
function getDB() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            echo json_encode(['error' => 'DB接続エラー: ' . $e->getMessage()]);
            exit();
        }
    }
    return $pdo;
}

// JSONレスポンス関数
function jsonResponse($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit();
}
