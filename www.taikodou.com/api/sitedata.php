<?php
require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];
$table  = isset($_GET['table']) ? $_GET['table'] : '';
$key    = isset($_GET['key'])   ? $_GET['key']   : null;
$id     = isset($_GET['id'])    ? (int)$_GET['id'] : null;

$allowed = ['site_info', 'site_history', 'owner_profile'];
if (!in_array($table, $allowed)) {
    jsonResponse(['error' => '不正なテーブル名です'], 400);
}

switch ($method) {
    case 'GET':    getData($table); break;
    case 'POST':   upsertData($table); break;
    case 'PUT':    updateData($table, $key, $id); break;
    case 'PATCH':  patchData($table); break;
    case 'DELETE': deleteData($table, $id); break;
    default: jsonResponse(['error' => 'Method not allowed'], 405);
}

// データ取得
function getData($table) {
    $pdo = getDB();
    // site_history のみ sort_order で並べる、他は元のまま id ASC
    if ($table === 'site_history') {
        $rows = $pdo->query("SELECT * FROM {$table} ORDER BY sort_order ASC, id ASC")->fetchAll();
    } else {
        $rows = $pdo->query("SELECT * FROM {$table} ORDER BY id ASC")->fetchAll();
    }
    jsonResponse($rows);
}

// upsert（key重複なら更新、なければ挿入）
function upsertData($table) {
    $data = json_decode(file_get_contents('php://input'), true);
    $pdo  = getDB();

    if ($table === 'site_history') {
        $stmt = $pdo->prepare("INSERT INTO site_history (year_label, content_text, sort_order) VALUES (?, ?, ?)");
        $stmt->execute([$data['year_label'], $data['content_text'], $data['sort_order'] ?? 9999]);
        jsonResponse(['success' => true, 'id' => $pdo->lastInsertId()], 201);
    } else {
        $key   = $data['key']   ?? null;
        $value = $data['value'] ?? '';
        if (!$key) jsonResponse(['error' => 'keyが必要です'], 400);

        $stmt = $pdo->prepare("SELECT id FROM {$table} WHERE `key` = ?");
        $stmt->execute([$key]);
        $existing = $stmt->fetch();

        if ($existing) {
            $pdo->prepare("UPDATE {$table} SET `value`=?, updated_at=NOW() WHERE `key`=?")->execute([$value, $key]);
        } else {
            $pdo->prepare("INSERT INTO {$table} (`key`, `value`) VALUES (?, ?)")->execute([$key, $value]);
        }
        jsonResponse(['success' => true]);
    }
}

// 更新
function updateData($table, $key, $id) {
    $data = json_decode(file_get_contents('php://input'), true);
    $pdo  = getDB();

    if ($key) {
        $value = $data['value'] ?? '';
        $pdo->prepare("UPDATE {$table} SET `value`=?, updated_at=NOW() WHERE `key`=?")->execute([$value, $key]);
    } elseif ($id) {
        if ($table === 'site_history') {
            $pdo->prepare("UPDATE site_history SET year_label=?, content_text=?, sort_order=? WHERE id=?")
                ->execute([$data['year_label'], $data['content_text'], $data['sort_order'] ?? 9999, $id]);
        }
    }
    jsonResponse(['success' => true]);
}

// 並び順更新（PATCH）- site_history のみ
function patchData($table) {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!isset($data['order']) || !is_array($data['order'])) {
        jsonResponse(['error' => 'orderが必要です'], 400);
    }
    $pdo = getDB();
    foreach ($data['order'] as $sort => $id) {
        $pdo->prepare("UPDATE {$table} SET sort_order=? WHERE id=?")
            ->execute([$sort, (int)$id]);
    }
    jsonResponse(['success' => true]);
}

// 削除
function deleteData($table, $id) {
    if (!$id) jsonResponse(['error' => 'IDが必要です'], 400);
    $pdo = getDB();
    $pdo->prepare("DELETE FROM {$table} WHERE id=?")->execute([$id]);
    jsonResponse(['success' => true]);
}
