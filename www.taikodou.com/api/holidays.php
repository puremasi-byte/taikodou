<?php
require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;

switch ($method) {
    case 'GET':
        getHolidays();
        break;
    case 'POST':
        createHoliday();
        break;
    case 'DELETE':
        deleteHoliday($id);
        break;
    default:
        jsonResponse(['error' => 'Method not allowed'], 405);
}

// 臨時休業日一覧取得
function getHolidays() {
    $pdo = getDB();
    $stmt = $pdo->query("SELECT * FROM holidays ORDER BY date ASC");
    $holidays = $stmt->fetchAll();
    jsonResponse($holidays);
}

// 臨時休業日登録
function createHoliday() {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!$data || empty($data['date'])) {
        jsonResponse(['error' => '日付は必須です'], 400);
    }

    $pdo = getDB();

    // 同じ日付が登録済みかチェック
    $stmt = $pdo->prepare("SELECT id FROM holidays WHERE date = ?");
    $stmt->execute([$data['date']]);
    if ($stmt->fetch()) {
        jsonResponse(['error' => 'すでに登録されています'], 409);
    }

    $stmt = $pdo->prepare("
        INSERT INTO holidays (date, msg, start_time, end_time)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([
        $data['date'],
        $data['msg'] ?? '臨時休業',
        $data['start_time'] ?? null,
        $data['end_time'] ?? null,
    ]);

    jsonResponse(['success' => true, 'id' => $pdo->lastInsertId()], 201);
}

// 臨時休業日削除
function deleteHoliday($id) {
    if (!$id) jsonResponse(['error' => 'IDが必要です'], 400);

    $pdo = getDB();
    $stmt = $pdo->prepare("DELETE FROM holidays WHERE id = ?");
    $stmt->execute([$id]);

    jsonResponse(['success' => true]);
}
