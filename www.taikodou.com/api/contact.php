<?php
// メール送信先（太古堂のメールアドレスに変更してください）
define('MAIL_TO',   'info@taikodou.com');
define('MAIL_FROM', 'noreply@taikodou.com');
define('SITE_NAME', '太古堂');

mb_language('Japanese');
mb_internal_encoding('UTF-8');

// CORS・JSONヘッダー
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: https://www.taikodou.com');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200); exit();
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);
if (!$data) {
    http_response_code(400);
    echo json_encode(['error' => 'データが不正です']);
    exit();
}

$name    = trim($data['name']    ?? '');
$email   = trim($data['email']   ?? '');
$tel     = trim($data['tel']     ?? '');
$type    = trim($data['type']    ?? '');
$message = trim($data['message'] ?? '');

$errors = [];
if (!$name)    $errors[] = 'お名前を入力してください';
if (!$email)   $errors[] = 'メールアドレスを入力してください';
if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'メールアドレスの形式が正しくありません';
if (!$type)    $errors[] = 'お問い合わせ種別を選択してください';
if (!$message) $errors[] = 'お問い合わせ内容を入力してください';
if (mb_strlen($message) > 2000) $errors[] = 'お問い合わせ内容は2000文字以内で入力してください';

if ($errors) {
    http_response_code(400);
    echo json_encode(['error' => implode('／', $errors)]);
    exit();
}

if (!empty($data['website'])) {
    echo json_encode(['success' => true]);
    exit();
}

$typeLabel = $type ?: 'その他';
$datetime  = date('Y年m月d日 H:i');

// 太古堂への通知メール
$subject = '【お問い合わせ】' . SITE_NAME . ' - ' . $name . '様';
$body    = "太古堂ウェブサイトよりお問い合わせがありました。\n\n"
         . "■ お名前\n{$name}\n\n"
         . "■ メールアドレス\n{$email}\n\n"
         . "■ 電話番号\n" . ($tel ?: '（未入力）') . "\n\n"
         . "■ お問い合わせ種別\n{$typeLabel}\n\n"
         . "■ お問い合わせ内容\n{$message}\n\n"
         . "---\n送信日時：{$datetime}";

$encodedSiteName = '=?UTF-8?B?' . base64_encode(SITE_NAME) . '?=';
$encodedReplyName = '=?UTF-8?B?' . base64_encode($name) . '?=';
$headers = 'From: ' . $encodedSiteName . ' <' . MAIL_FROM . '>' . "\r\n"
         . 'Reply-To: ' . $encodedReplyName . ' <' . $email . '>';

$result = mb_send_mail(MAIL_TO, $subject, $body, $headers);

// お客様への自動返信メール
$autoSubject = '【自動返信】お問い合わせを受け付けました - ' . SITE_NAME;
$autoBody    = "{$name} 様\n\n"
             . "この度は太古堂へお問い合わせいただきありがとうございます。\n"
             . "以下の内容でお問い合わせを受け付けました。\n\n"
             . "■ お問い合わせ種別\n{$typeLabel}\n\n"
             . "■ お問い合わせ内容\n{$message}\n\n"
             . "---\n"
             . "担当者より順次ご連絡いたします。\n"
             . "しばらくお待ちください。\n\n"
             . "━━━━━━━━━━━━━━━━━━━\n"
             . "有限会社 太古堂\n"
             . "〒510-0094 三重県四日市市新々町1-5\n"
             . "TEL: 059-351-5123\n"
             . "営業時間: 月〜金 8:00〜18:00 / 土 8:00〜17:00\n"
             . "定休日: 日曜・第2土曜・祝日\n"
             . "https://www.taikodou.com/\n"
             . "━━━━━━━━━━━━━━━━━━━";

$autoHeaders = 'From: ' . $encodedSiteName . ' <' . MAIL_FROM . '>';

mb_send_mail($email, $autoSubject, $autoBody, $autoHeaders);

if ($result) {
    echo json_encode(['success' => true]);
} else {
    http_response_code(500);
    echo json_encode(['error' => 'メール送信に失敗しました。お電話でお問い合わせください。']);
}
