<?php
/**
 * 太古堂 アクセストラッキング API
 * index.html の JS から fetch/Beacon で呼ばれるエンドポイント
 */

header('Access-Control-Allow-Origin: https://www.taikodou.com');
header('Content-Type: text/plain; charset=utf-8');

$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
if (preg_match('/bot|crawl|spider|slurp|mediapartners|google|bing|yahoo|baidu|yandex/i', $ua)) exit;

$host   = getenv('TAIKODOU_DB_HOST');
$dbname = getenv('TAIKODOU_DB_NAME');
$user   = getenv('TAIKODOU_DB_USER');
$pass   = getenv('TAIKODOU_DB_PASS');

try {
    $pdo = new PDO("mysql:host=$host;port=15681;dbname=$dbname;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $mode = $_POST['mode'] ?? $_GET['mode'] ?? 'pageview';

    // ── 滞在時間 & スクロール深度の更新 ──────────────────
    if ($mode === 'update') {
        $sid          = substr($_POST['sid'] ?? '', 0, 64);
        $stay         = (int)($_POST['stay'] ?? 0);
        $scroll_depth = (int)($_POST['scroll'] ?? 0);
        $page         = substr($_POST['page'] ?? '', 0, 500);

        if ($sid && $stay > 0 && $stay < 7200) {
            $pdo->prepare("
                UPDATE access_logs
                SET stay_seconds = :stay,
                    scroll_depth = :scroll
                WHERE session_id = :sid
                  AND page_path  = :page
                ORDER BY id DESC LIMIT 1
            ")->execute([
                ':stay'   => $stay,
                ':scroll' => min(100, $scroll_depth),
                ':sid'    => $sid,
                ':page'   => $page,
            ]);
        }
        exit('ok');
    }

    // ── クリックイベント記録 ──────────────────────────────
    if ($mode === 'click') {
        $sid     = substr($_POST['sid'] ?? '', 0, 64);
        $page    = substr($_POST['page'] ?? '', 0, 500);
        $element = substr($_POST['element'] ?? '', 0, 200);

        if ($sid && $element) {
            // clicked_elements にJSON追記
            $row = $pdo->prepare("
                SELECT id, clicked_elements FROM access_logs
                WHERE session_id = :sid AND page_path = :page
                ORDER BY id DESC LIMIT 1
            ");
            $row->execute([':sid' => $sid, ':page' => $page]);
            $r = $row->fetch(PDO::FETCH_ASSOC);
            if ($r) {
                $clicks   = json_decode($r['clicked_elements'] ?? '[]', true) ?: [];
                $clicks[] = $element;
                $pdo->prepare("UPDATE access_logs SET clicked_elements = :c WHERE id = :id")
                    ->execute([':c' => json_encode($clicks, JSON_UNESCAPED_UNICODE), ':id' => $r['id']]);
            }
        }
        exit('ok');
    }

    // ── ページビュー記録 ──────────────────────────────────
    $page      = rtrim(substr($_POST['page'] ?? '/', 0, 500), '/') ?: '/';
    $title     = substr($_POST['title']    ?? '', 0, 500);
    $referrer  = substr($_POST['referrer'] ?? '', 0, 1000);
    $prev_page = substr($_POST['prev']     ?? '', 0, 500);

    // セッションID
    if (!isset($_COOKIE['tk_sid'])) {
        $sid = bin2hex(random_bytes(16));
        setcookie('tk_sid', $sid, time() + 86400 * 30, '/', '', false, true);
        $is_new = 1;
    } else {
        $sid    = $_COOKIE['tk_sid'];
        $is_new = 0;
    }

    // リピーター判定（過去30日以内にアクセスがあるIPハッシュ）
    $ip_hash  = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '0') . date('Y-m-d'));
    $is_repeat = 0;
    if (!$is_new) {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM access_logs WHERE ip_hash = :h AND visited_at < NOW() - INTERVAL 1 HOUR AND visited_at > NOW() - INTERVAL 30 DAY");
        $chk->execute([':h' => $ip_hash]);
        $is_repeat = $chk->fetchColumn() > 0 ? 1 : 0;
    }

    // リファラー分類
    $ref_type = 'direct';
    if ($referrer) {
        if (preg_match('/google/i', $referrer))           $ref_type = 'google';
        elseif (preg_match('/yahoo/i', $referrer))        $ref_type = 'yahoo';
        elseif (preg_match('/bing/i', $referrer))         $ref_type = 'bing';
        elseif (preg_match('/instagram/i', $referrer))    $ref_type = 'instagram';
        elseif (preg_match('/facebook/i', $referrer))     $ref_type = 'facebook';
        elseif (preg_match('/twitter|t\.co/i', $referrer)) $ref_type = 'twitter';
        elseif (preg_match('/taikodou/i', $referrer))     $ref_type = 'internal';
        else                                               $ref_type = 'other';
    }

    // デバイス判定
    $device = 'pc';
    if (preg_match('/iPhone|Android.*Mobile|Windows Phone/i', $ua))  $device = 'smartphone';
    elseif (preg_match('/iPad|Android(?!.*Mobile)/i', $ua))           $device = 'tablet';

    // CV判定
    $is_cv = (strpos($page, 'contact') !== false) ? 1 : 0;

    $pdo->prepare("
        INSERT INTO access_logs
            (page_path, page_title, referrer, referrer_type, user_agent,
             ip_hash, session_id, device, is_cv, is_new_session, is_repeat, prev_page)
        VALUES
            (:path, :title, :ref, :ref_type, :ua,
             :ip_hash, :sid, :device, :is_cv, :is_new, :is_repeat, :prev)
    ")->execute([
        ':path'     => $page,
        ':title'    => $title,
        ':ref'      => $referrer,
        ':ref_type' => $ref_type,
        ':ua'       => substr($ua, 0, 500),
        ':ip_hash'  => $ip_hash,
        ':sid'      => $sid,
        ':device'   => $device,
        ':is_cv'    => $is_cv,
        ':is_new'   => $is_new,
        ':is_repeat'=> $is_repeat,
        ':prev'     => $prev_page,
    ]);

    // 日次集計
    $pdo->prepare("
        INSERT INTO access_daily (date, page_path, pv, uu)
        VALUES (CURDATE(), :path, 1, 1)
        ON DUPLICATE KEY UPDATE pv = pv + 1
    ")->execute([':path' => $page]);

    echo 'ok';

} catch (PDOException $e) {
    error_log('tk_track error: ' . $e->getMessage());
    echo 'error';
}
?>
