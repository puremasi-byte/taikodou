<?php
/**
 * 予約投稿スケジューラー
 * cronで毎時実行: 0 * * * * /usr/bin/php /www.taikodou.com/api/publish_scheduler.php
 */
require_once __DIR__ . '/config.php';

$pdo = getDB();
$now = date('Y-m-d H:i:s');

// ブログの予約投稿を公開
$stmt = $pdo->prepare("
    UPDATE blog_posts
    SET published = 1, publish_at = NULL
    WHERE published = 0
      AND publish_at IS NOT NULL
      AND publish_at <= ?
");
$stmt->execute([$now]);
$blogCount = $stmt->rowCount();

// 印章正伝の予約投稿を公開
$stmt = $pdo->prepare("
    UPDATE tips
    SET published = 1, publish_at = NULL
    WHERE published = 0
      AND publish_at IS NOT NULL
      AND publish_at <= ?
");
$stmt->execute([$now]);
$tipsCount = $stmt->rowCount();

echo date('Y-m-d H:i:s') . " - ブログ:{$blogCount}件, 印章正伝:{$tipsCount}件 を公開しました\n";
