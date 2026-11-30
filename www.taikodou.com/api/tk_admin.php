<?php
/**
 * 太古堂 アクセス解析 管理画面（フォーム認証版）
 */

$ADMIN_USER = getenv('TAIKODOU_ADMIN_USER');
$ADMIN_PASS = getenv('TAIKODOU_ADMIN_PASS');

if (!$ADMIN_USER || !$ADMIN_PASS) {
    http_response_code(503);
    exit;
}

session_start();

if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_user'])) {
    if ($_POST['login_user'] === $ADMIN_USER && $_POST['login_pass'] === $ADMIN_PASS) {
        $_SESSION['tk_auth'] = true;
    } else {
        $login_error = 'IDまたはパスワードが違います';
    }
}

if (empty($_SESSION['tk_auth'])) {
?><!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>太古堂 アクセス解析 ログイン</title>
<style>
body{background:#0e0b07;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;font-family:'Hiragino Mincho ProN','Yu Mincho',serif;}
.box{background:#1a1510;border:1px solid #2e2518;border-radius:10px;padding:40px 36px;width:320px;}
.title{color:#c8a96e;font-size:1rem;letter-spacing:.2em;margin-bottom:28px;text-align:center;}
label{display:block;font-size:.72rem;color:#7a6a50;letter-spacing:.1em;margin-bottom:6px;font-family:sans-serif;}
input{width:100%;padding:10px 12px;background:#0e0b07;border:1px solid #2e2518;border-radius:5px;color:#f0e8d8;font-size:.9rem;margin-bottom:16px;font-family:sans-serif;box-sizing:border-box;}
input:focus{outline:none;border-color:#c8a96e;}
button{width:100%;padding:11px;background:#c8a96e;color:#111;border:none;border-radius:5px;font-size:.9rem;cursor:pointer;letter-spacing:.1em;font-family:sans-serif;}
button:hover{background:#d4b97e;}
.err{color:#c0392b;font-size:.78rem;text-align:center;margin-bottom:14px;font-family:sans-serif;}
</style>
</head>
<body>
<div class="box">
  <div class="title">太古堂 アクセス解析</div>
  <?php if (!empty($login_error)): ?>
    <div class="err"><?= htmlspecialchars($login_error) ?></div>
  <?php endif; ?>
  <form method="POST">
    <label>ID</label>
    <input type="text" name="login_user" autofocus>
    <label>パスワード</label>
    <input type="password" name="login_pass">
    <button type="submit">ログイン</button>
  </form>
</div>
</body>
</html>
<?php
    exit;
}
$host   = getenv('TAIKODOU_DB_HOST');
$dbname = getenv('TAIKODOU_DB_NAME');
$user   = getenv('TAIKODOU_DB_USER');
$pass   = getenv('TAIKODOU_DB_PASS');

try {
    $pdo = new PDO("mysql:host=$host;port=15681;dbname=$dbname;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die('<p style="color:red">DB接続エラー: ' . htmlspecialchars($e->getMessage()) . '</p>');
}

$range_input = $_GET['range'] ?? '7';
$range = in_array($range_input, ['7','30','90']) ? (int)$range_input : 7;
$date_from = date('Y-m-d', strtotime("-{$range} days"));

// ── 基本集計 ──────────────────────────────────────────────
$t = $pdo->prepare("
    SELECT COUNT(*) AS total_pv,
           COUNT(DISTINCT ip_hash) AS total_uu,
           COUNT(DISTINCT DATE(visited_at)) AS active_days,
           SUM(is_cv) AS total_cv,
           ROUND(AVG(CASE WHEN stay_seconds > 0 THEN stay_seconds END)) AS avg_stay,
           ROUND(AVG(CASE WHEN scroll_depth > 0 THEN scroll_depth END), 1) AS avg_scroll
    FROM access_logs WHERE visited_at >= :from
");
$t->execute([':from' => $date_from]);
$totals = $t->fetch(PDO::FETCH_ASSOC);

// 直帰率
$b = $pdo->prepare("
    SELECT COUNT(*) AS total,
           SUM(CASE WHEN page_count=1 THEN 1 ELSE 0 END) AS bounce
    FROM (SELECT session_id, COUNT(*) AS page_count FROM access_logs WHERE visited_at >= :from GROUP BY session_id) s
");
$b->execute([':from' => $date_from]);
$bdata = $b->fetch(PDO::FETCH_ASSOC);
$bounce_rate = $bdata['total'] > 0 ? round($bdata['bounce'] / $bdata['total'] * 100, 1) : 0;

// リピーター率
$repeat_total = $pdo->prepare("SELECT COUNT(DISTINCT session_id) FROM access_logs WHERE visited_at >= :from");
$repeat_total->execute([':from' => $date_from]);
$rt = (int)$repeat_total->fetchColumn();

$repeat_count = $pdo->prepare("SELECT COUNT(DISTINCT session_id) FROM access_logs WHERE visited_at >= :from AND is_repeat = 1");
$repeat_count->execute([':from' => $date_from]);
$rc = (int)$repeat_count->fetchColumn();
$repeat_rate = $rt > 0 ? round($rc / $rt * 100, 1) : 0;

// 今日・昨日・今月
$today_pv  = $pdo->query("SELECT COUNT(*) FROM access_logs WHERE DATE(visited_at)=CURDATE()")->fetchColumn();
$yest_pv   = $pdo->query("SELECT COUNT(*) FROM access_logs WHERE DATE(visited_at)=CURDATE()-INTERVAL 1 DAY")->fetchColumn();
$month_pv  = $pdo->query("SELECT COUNT(*) FROM access_logs WHERE visited_at>=DATE_FORMAT(CURDATE(),'%Y-%m-01')")->fetchColumn();
$today_cv  = $pdo->query("SELECT SUM(is_cv) FROM access_logs WHERE DATE(visited_at)=CURDATE()")->fetchColumn();

// ── 日別推移 ──────────────────────────────────────────────
$daily = $pdo->prepare("
    SELECT DATE(visited_at) AS day, COUNT(*) AS pv, COUNT(DISTINCT ip_hash) AS uu
    FROM access_logs WHERE visited_at >= :from GROUP BY day ORDER BY day
");
$daily->execute([':from' => $date_from]);
$daily_rows = $daily->fetchAll(PDO::FETCH_ASSOC);

// ── 曜日別PV ─────────────────────────────────────────────
$weekday = $pdo->prepare("
    SELECT DAYOFWEEK(visited_at) AS dow, COUNT(*) AS cnt
    FROM access_logs WHERE visited_at >= :from GROUP BY dow ORDER BY dow
");
$weekday->execute([':from' => $date_from]);
$dow_raw  = $weekday->fetchAll(PDO::FETCH_KEY_PAIR);
$dow_labels = ['日','月','火','水','木','金','土'];
$dow_data   = [];
for ($i = 1; $i <= 7; $i++) $dow_data[] = (int)($dow_raw[$i] ?? 0);

// ── 時間帯別PV ────────────────────────────────────────────
$hourly = $pdo->prepare("SELECT HOUR(visited_at) AS h, COUNT(*) AS cnt FROM access_logs WHERE visited_at >= :from GROUP BY h ORDER BY h");
$hourly->execute([':from' => $date_from]);
$hourly_raw  = $hourly->fetchAll(PDO::FETCH_KEY_PAIR);
$hourly_data = [];
for ($i = 0; $i < 24; $i++) $hourly_data[] = (int)($hourly_raw[$i] ?? 0);

// ── ページ別 ─────────────────────────────────────────────
$pages = $pdo->prepare("
    SELECT page_path, page_title, COUNT(*) AS pv, COUNT(DISTINCT ip_hash) AS uu,
           ROUND(AVG(CASE WHEN stay_seconds>0 THEN stay_seconds END)) AS avg_stay,
           ROUND(AVG(CASE WHEN scroll_depth>0 THEN scroll_depth END),1) AS avg_scroll
    FROM access_logs WHERE visited_at >= :from
    GROUP BY page_path, page_title ORDER BY pv DESC LIMIT 20
");
$pages->execute([':from' => $date_from]);
$page_rows = $pages->fetchAll(PDO::FETCH_ASSOC);

// ── リファラー詳細 ────────────────────────────────────────
$refs = $pdo->prepare("
    SELECT referrer_type, COUNT(*) AS cnt
    FROM access_logs WHERE visited_at >= :from
    GROUP BY referrer_type ORDER BY cnt DESC
");
$refs->execute([':from' => $date_from]);
$ref_rows  = $refs->fetchAll(PDO::FETCH_ASSOC);
$ref_total = array_sum(array_column($ref_rows, 'cnt')) ?: 1;

// ── 流入元カテゴリ（グラフ用） ────────────────────────────
$ref_labels = [
    'direct'   => '直接アクセス',
    'google'   => 'Google',
    'yahoo'    => 'Yahoo!',
    'bing'     => 'Bing',
    'instagram'=> 'Instagram',
    'facebook' => 'Facebook',
    'twitter'  => 'Twitter/X',
    'internal' => '内部リンク',
    'other'    => 'その他',
];
$ref_colors = [
    'direct'=>'#94a3b8','google'=>'#4285f4','yahoo'=>'#ff0033',
    'bing'=>'#00809d','instagram'=>'#e1306c','facebook'=>'#1877f2',
    'twitter'=>'#1da1f2','internal'=>'#c8a96e','other'=>'#64748b'
];
$chart_ref_labels = [];
$chart_ref_data   = [];
$chart_ref_colors = [];
foreach ($ref_rows as $r) {
    $chart_ref_labels[] = $ref_labels[$r['referrer_type']] ?? $r['referrer_type'];
    $chart_ref_data[]   = (int)$r['cnt'];
    $chart_ref_colors[] = $ref_colors[$r['referrer_type']] ?? '#64748b';
}

// ── デバイス ─────────────────────────────────────────────
$devices = $pdo->prepare("SELECT device, COUNT(*) AS cnt FROM access_logs WHERE visited_at >= :from GROUP BY device ORDER BY cnt DESC");
$devices->execute([':from' => $date_from]);
$device_rows  = $devices->fetchAll(PDO::FETCH_ASSOC);
$device_total = array_sum(array_column($device_rows, 'cnt')) ?: 1;

// ── スクロール深度分布 ────────────────────────────────────
$scroll_dist = $pdo->prepare("
    SELECT
        SUM(CASE WHEN scroll_depth >= 25 AND scroll_depth < 50  THEN 1 ELSE 0 END) AS s25,
        SUM(CASE WHEN scroll_depth >= 50 AND scroll_depth < 75  THEN 1 ELSE 0 END) AS s50,
        SUM(CASE WHEN scroll_depth >= 75 AND scroll_depth < 100 THEN 1 ELSE 0 END) AS s75,
        SUM(CASE WHEN scroll_depth = 100 THEN 1 ELSE 0 END) AS s100
    FROM access_logs WHERE visited_at >= :from AND scroll_depth IS NOT NULL
");
$scroll_dist->execute([':from' => $date_from]);
$sd = $scroll_dist->fetch(PDO::FETCH_ASSOC);

// ── ページ遷移TOP ────────────────────────────────────────
$transitions = $pdo->prepare("
    SELECT prev_page, page_path, COUNT(*) AS cnt
    FROM access_logs
    WHERE visited_at >= :from AND prev_page != '' AND prev_page != page_path
    GROUP BY prev_page, page_path ORDER BY cnt DESC LIMIT 8
");
$transitions->execute([':from' => $date_from]);
$trans_rows = $transitions->fetchAll(PDO::FETCH_ASSOC);

// ── クリック計測TOP ──────────────────────────────────────
$click_map = [];
$click_rows = $pdo->prepare("SELECT clicked_elements FROM access_logs WHERE visited_at >= :from AND clicked_elements IS NOT NULL AND clicked_elements != ''");
$click_rows->execute([':from' => $date_from]);
foreach ($click_rows->fetchAll(PDO::FETCH_COLUMN) as $json) {
    $arr = json_decode($json, true) ?: [];
    foreach ($arr as $el) {
        $click_map[$el] = ($click_map[$el] ?? 0) + 1;
    }
}
arsort($click_map);
$click_top = array_slice($click_map, 0, 10, true);

// ── Chart.js データ ───────────────────────────────────────
$chart_daily_labels = json_encode(array_column($daily_rows, 'day'));
$chart_daily_pv     = json_encode(array_map('intval', array_column($daily_rows, 'pv')));
$chart_daily_uu     = json_encode(array_map('intval', array_column($daily_rows, 'uu')));
$chart_hourly       = json_encode($hourly_data);
$chart_dow_labels   = json_encode($dow_labels);
$chart_dow_data     = json_encode($dow_data);
$chart_ref_labels_j = json_encode($chart_ref_labels);
$chart_ref_data_j   = json_encode($chart_ref_data);
$chart_ref_colors_j = json_encode($chart_ref_colors);

function fmt_stay($sec) {
    if (!$sec) return '—';
    if ($sec < 60) return $sec . '秒';
    return floor($sec/60) . '分' . ($sec%60 ? ($sec%60).'秒' : '');
}

function short_path($path) {
    $map = ['/' => 'トップ', '/index.html' => 'トップ', '/contact' => 'お問い合わせ'];
    return $map[$path] ?? basename($path) ?: 'トップ';
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>太古堂 アクセス解析</title>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<style>
:root {
  --bg:     #0e0b07;
  --card:   #1a1510;
  --card2:  #221c14;
  --border: #2e2518;
  --ink:    #f0e8d8;
  --muted:  #7a6a50;
  --warm:   #c8a96e;
  --red:    #c0392b;
  --green:  #27ae60;
  --blue:   #2980b9;
  --orange: #e67e22;
  --purple: #8e44ad;
}
* { box-sizing:border-box; margin:0; padding:0; }
body { font-family:'Hiragino Mincho ProN','Yu Mincho',serif; background:var(--bg); color:var(--ink); min-height:100vh; }

header {
  background:var(--card);
  border-bottom:2px solid var(--warm);
  padding:14px 32px;
  display:flex; align-items:center; gap:14px;
}
.mon { font-size:1.4rem; color:var(--warm); }
header h1 { font-size:1rem; font-weight:400; letter-spacing:.2em; }
header .sub { font-size:.68rem; color:var(--muted); margin-left:auto; font-family:sans-serif; }

.container { max-width:1280px; margin:0 auto; padding:24px 20px; }

.filter-bar { display:flex; gap:8px; margin-bottom:22px; align-items:center; }
.filter-bar span { font-size:.78rem; color:var(--muted); font-family:sans-serif; }
.filter-bar a {
  padding:4px 14px; border:1px solid var(--border); border-radius:20px;
  text-decoration:none; font-size:.78rem; color:var(--muted); background:var(--card);
  font-family:sans-serif; transition:all .15s;
}
.filter-bar a.active { background:var(--warm); color:#111; border-color:var(--warm); }

/* カード */
.grid4 { display:grid; grid-template-columns:repeat(4,1fr); gap:12px; margin-bottom:14px; }
.grid3 { display:grid; grid-template-columns:repeat(3,1fr); gap:12px; margin-bottom:14px; }
@media(max-width:900px){ .grid4,.grid3 { grid-template-columns:repeat(2,1fr); } }

.card {
  background:var(--card); border:1px solid var(--border); border-radius:8px; padding:16px 18px;
  position:relative; overflow:hidden;
}
.card::before { content:''; position:absolute; top:0; left:0; width:3px; height:100%; background:var(--warm); }
.card.c-red::before    { background:var(--red); }
.card.c-green::before  { background:var(--green); }
.card.c-blue::before   { background:var(--blue); }
.card.c-orange::before { background:var(--orange); }
.card.c-purple::before { background:var(--purple); }

.card .label { font-size:.65rem; color:var(--muted); letter-spacing:.1em; margin-bottom:6px; font-family:sans-serif; text-transform:uppercase; }
.card .value { font-size:1.9rem; font-weight:700; line-height:1; color:var(--warm); font-family:'Georgia',serif; }
.card.c-red    .value { color:var(--red); }
.card.c-green  .value { color:var(--green); }
.card.c-blue   .value { color:var(--blue); }
.card.c-orange .value { color:var(--orange); }
.card.c-purple .value { color:var(--purple); }
.card .sub { font-size:.68rem; color:var(--muted); margin-top:4px; font-family:sans-serif; }

/* チャート */
.chart-wrap { background:var(--card); border:1px solid var(--border); border-radius:8px; padding:18px 22px; margin-bottom:14px; }
.sec-title {
  font-size:.65rem; letter-spacing:.15em; color:var(--muted); text-transform:uppercase;
  margin-bottom:14px; display:flex; align-items:center; gap:8px; font-family:sans-serif;
}
.sec-title::after { content:''; flex:1; height:1px; background:var(--border); }
canvas { max-height:180px; }

/* レイアウト */
.two-col   { display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-bottom:14px; }
.three-col { display:grid; grid-template-columns:2fr 1fr; gap:14px; margin-bottom:14px; }
@media(max-width:800px){ .two-col,.three-col { grid-template-columns:1fr; } }

.table-wrap { background:var(--card); border:1px solid var(--border); border-radius:8px; padding:18px 22px; }
table { width:100%; border-collapse:collapse; font-size:.78rem; }
th { text-align:left; font-size:.62rem; letter-spacing:.1em; color:var(--muted); padding:0 0 8px; border-bottom:1px solid var(--border); font-weight:400; font-family:sans-serif; text-transform:uppercase; }
td { padding:7px 0; border-bottom:1px solid var(--border); }
tr:last-child td { border-bottom:none; }
td.num  { text-align:right; color:var(--warm); font-weight:700; width:50px; font-family:'Georgia',serif; }
td.num2 { text-align:right; color:var(--muted); font-size:.72rem; width:45px; font-family:sans-serif; }
td.stay { text-align:right; color:var(--green); font-size:.72rem; width:65px; font-family:sans-serif; }
td.scr  { text-align:right; color:var(--blue); font-size:.72rem; width:50px; font-family:sans-serif; }
td .path { font-family:monospace; font-size:.65rem; color:var(--muted); }
.bar-bg   { height:2px; background:var(--border); border-radius:2px; margin-top:3px; overflow:hidden; }
.bar-fill { height:100%; border-radius:2px; }

/* デバイス */
.dev-list { list-style:none; }
.dev-list li { display:flex; align-items:center; gap:10px; padding:8px 0; border-bottom:1px solid var(--border); font-size:.8rem; }
.dev-list li:last-child { border-bottom:none; }
.dev-icon { font-size:1.1rem; width:22px; text-align:center; }
.dev-name { flex:1; }
.dev-pct  { color:var(--warm); font-weight:700; min-width:40px; text-align:right; font-family:'Georgia',serif; }
.dev-cnt  { color:var(--muted); font-size:.68rem; min-width:30px; text-align:right; font-family:sans-serif; }

/* スクロール深度 */
.scroll-bars { display:flex; flex-direction:column; gap:10px; }
.scroll-row  { display:flex; align-items:center; gap:10px; font-size:.78rem; font-family:sans-serif; }
.scroll-row .lbl { width:50px; color:var(--muted); font-size:.68rem; }
.scroll-bg  { flex:1; height:16px; background:var(--border); border-radius:3px; overflow:hidden; }
.scroll-bar { height:100%; border-radius:3px; }
.scroll-row .cnt { width:40px; text-align:right; color:var(--warm); font-weight:700; font-family:'Georgia',serif; }

/* 遷移 */
.trans-row { display:flex; align-items:center; gap:8px; padding:7px 0; border-bottom:1px solid var(--border); font-size:.75rem; }
.trans-row:last-child { border-bottom:none; }
.trans-page { background:var(--card2); border:1px solid var(--border); border-radius:3px; padding:2px 8px; font-family:monospace; font-size:.7rem; color:var(--warm); }
.trans-arrow { color:var(--muted); }
.trans-cnt  { margin-left:auto; color:var(--warm); font-weight:700; font-family:'Georgia',serif; }

footer { text-align:center; padding:18px; font-size:.62rem; color:var(--muted); border-top:1px solid var(--border); margin-top:8px; font-family:sans-serif; }
</style>
</head>
<body>

<header>
  <div class="mon">太</div>
  <h1>太古堂 — アクセス解析</h1>
  <span class="sub"><a href="?logout=1" style="color:var(--muted);text-decoration:none;margin-right:16px;font-family:sans-serif;font-size:.7rem;">ログアウト</a>更新: <?= date('Y/m/d H:i') ?></span>
</header>

<div class="container">

  <div class="filter-bar">
    <span>期間：</span>
    <a href="?range=7"  class="<?= $range==7 ?'active':'' ?>">直近7日</a>
    <a href="?range=30" class="<?= $range==30?'active':'' ?>">30日</a>
    <a href="?range=90" class="<?= $range==90?'active':'' ?>">90日</a>
  </div>

  <!-- 基本指標 -->
  <div class="grid4">
    <div class="card"><div class="label">Today PV</div><div class="value"><?= number_format($today_pv) ?></div></div>
    <div class="card"><div class="label">昨日 PV</div><div class="value"><?= number_format($yest_pv) ?></div></div>
    <div class="card"><div class="label">今月累計 PV</div><div class="value"><?= number_format($month_pv) ?></div></div>
    <div class="card"><div class="label">ユニーク訪問者</div><div class="value"><?= number_format($totals['total_uu']) ?></div><div class="sub"><?= $range ?>日間</div></div>
  </div>

  <!-- 行動指標 -->
  <div class="grid4" style="margin-bottom:20px">
    <div class="card c-orange"><div class="label">平均滞在時間</div><div class="value" style="font-size:1.3rem"><?= fmt_stay($totals['avg_stay']) ?></div></div>
    <div class="card c-red"><div class="label">直帰率</div><div class="value"><?= $bounce_rate ?>%</div></div>
    <div class="card c-green"><div class="label">CV数（お問い合わせ）</div><div class="value"><?= number_format($totals['total_cv']??0) ?></div><div class="sub">今日: <?= (int)$today_cv ?>件</div></div>
    <div class="card c-purple"><div class="label">リピーター率</div><div class="value"><?= $repeat_rate ?>%</div><div class="sub">初回 <?= 100-$repeat_rate ?>% / リピ <?= $repeat_rate ?>%</div></div>
  </div>

  <!-- 日別グラフ -->
  <div class="chart-wrap">
    <div class="sec-title">日別アクセス推移</div>
    <canvas id="dailyChart"></canvas>
  </div>

  <div class="two-col">
    <!-- 時間帯別 -->
    <div class="chart-wrap" style="margin-bottom:0">
      <div class="sec-title">時間帯別PV</div>
      <canvas id="hourlyChart"></canvas>
    </div>
    <!-- 曜日別 -->
    <div class="chart-wrap" style="margin-bottom:0">
      <div class="sec-title">曜日別PV</div>
      <canvas id="dowChart"></canvas>
    </div>
  </div>
  <div style="margin-bottom:14px"></div>

  <div class="two-col">
    <!-- 流入元円グラフ -->
    <div class="chart-wrap" style="margin-bottom:0">
      <div class="sec-title">流入元カテゴリ</div>
      <canvas id="refChart" style="max-height:200px"></canvas>
    </div>
    <!-- デバイス -->
    <div class="table-wrap" style="margin-bottom:0">
      <div class="sec-title">デバイス別</div>
      <ul class="dev-list">
      <?php
        $dicons = ['smartphone'=>'📱','tablet'=>'🖥','pc'=>'💻'];
        $dlabels = ['smartphone'=>'スマートフォン','tablet'=>'タブレット','pc'=>'PC'];
        foreach ($device_rows as $d):
      ?>
        <li>
          <span class="dev-icon"><?= $dicons[$d['device']]??'🌐' ?></span>
          <span class="dev-name"><?= $dlabels[$d['device']]??$d['device'] ?></span>
          <div class="bar-bg" style="flex:1;margin:0"><div class="bar-fill" style="width:<?= round($d['cnt']/$device_total*100) ?>%;background:var(--warm)"></div></div>
          <span class="dev-pct"><?= round($d['cnt']/$device_total*100) ?>%</span>
          <span class="dev-cnt"><?= number_format($d['cnt']) ?>件</span>
        </li>
      <?php endforeach; ?>
      </ul>
    </div>
  </div>
  <div style="margin-bottom:14px"></div>

  <!-- ページ別 -->
  <div class="table-wrap" style="margin-bottom:14px">
    <div class="sec-title">ページ別アクセス数</div>
    <?php $max_pv = $page_rows ? max(array_column($page_rows,'pv')) : 1; ?>
    <table>
      <thead><tr><th>ページ</th><th style="text-align:right">PV</th><th style="text-align:right">UU</th><th style="text-align:right">滞在</th><th style="text-align:right">スクロール</th></tr></thead>
      <tbody>
      <?php foreach ($page_rows as $r): ?>
        <tr>
          <td>
            <?= htmlspecialchars($r['page_title'] ?: short_path($r['page_path'])) ?>
            <div class="path"><?= htmlspecialchars($r['page_path']) ?></div>
            <div class="bar-bg"><div class="bar-fill" style="width:<?= round($r['pv']/$max_pv*100) ?>%;background:var(--warm)"></div></div>
          </td>
          <td class="num"><?= number_format($r['pv']) ?></td>
          <td class="num2"><?= number_format($r['uu']) ?></td>
          <td class="stay"><?= fmt_stay($r['avg_stay']) ?></td>
          <td class="scr"><?= $r['avg_scroll'] ? $r['avg_scroll'].'%' : '—' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="two-col">
    <!-- スクロール深度 -->
    <div class="table-wrap">
      <div class="sec-title">スクロール深度分布</div>
      <div class="scroll-bars">
        <?php
          $sdtotal = max(1, ($sd['s25']??0)+($sd['s50']??0)+($sd['s75']??0)+($sd['s100']??0));
          $sbars = [
            ['25%〜50%', $sd['s25']??0, '#e67e22'],
            ['50%〜75%', $sd['s50']??0, '#f39c12'],
            ['75%〜99%', $sd['s75']??0, '#27ae60'],
            ['100%完読', $sd['s100']??0,'#c8a96e'],
          ];
          foreach ($sbars as [$lbl,$val,$col]):
        ?>
          <div class="scroll-row">
            <div class="lbl"><?= $lbl ?></div>
            <div class="scroll-bg"><div class="scroll-bar" style="width:<?= round($val/$sdtotal*100) ?>%;background:<?= $col ?>"></div></div>
            <div class="cnt"><?= number_format($val) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- クリック計測 -->
    <div class="table-wrap">
      <div class="sec-title">クリック計測 TOP10</div>
      <?php if ($click_top): ?>
        <?php $max_c = max($click_top); ?>
        <table>
          <thead><tr><th>ボタン・リンク</th><th style="text-align:right">回数</th></tr></thead>
          <tbody>
          <?php foreach ($click_top as $el => $cnt): ?>
            <tr>
              <td>
                <?= htmlspecialchars($el) ?>
                <div class="bar-bg"><div class="bar-fill" style="width:<?= round($cnt/$max_c*100) ?>%;background:var(--blue)"></div></div>
              </td>
              <td class="num"><?= number_format($cnt) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php else: ?>
        <p style="color:var(--muted);font-size:.78rem;font-family:sans-serif;margin-top:8px">データが蓄積されると表示されます</p>
      <?php endif; ?>
    </div>
  </div>

  <!-- ページ遷移 -->
  <div class="table-wrap" style="margin-top:14px">
    <div class="sec-title">ページ遷移 TOP8</div>
    <?php if ($trans_rows): ?>
      <?php foreach ($trans_rows as $tr): ?>
        <div class="trans-row">
          <span class="trans-page"><?= htmlspecialchars(short_path($tr['prev_page'])) ?></span>
          <span class="trans-arrow">→</span>
          <span class="trans-page"><?= htmlspecialchars(short_path($tr['page_path'])) ?></span>
          <span class="trans-cnt"><?= number_format($tr['cnt']) ?>回</span>
        </div>
      <?php endforeach; ?>
    <?php else: ?>
      <p style="color:var(--muted);font-size:.78rem;font-family:sans-serif;margin-top:8px">データが蓄積されると表示されます</p>
    <?php endif; ?>
  </div>

</div>

<footer>太古堂 アクセス解析システム &copy; <?= date('Y') ?></footer>

<script>
Chart.defaults.color = '#7a6a50';
Chart.defaults.font.family = 'sans-serif';

// 日別
new Chart(document.getElementById('dailyChart'),{
  type:'bar',
  data:{
    labels:<?= $chart_daily_labels ?>,
    datasets:[
      {label:'PV',data:<?= $chart_daily_pv ?>,backgroundColor:'rgba(200,169,110,.5)',borderColor:'rgba(200,169,110,.9)',borderWidth:1,borderRadius:3,order:2},
      {label:'UU',data:<?= $chart_daily_uu ?>,type:'line',borderColor:'#c0392b',backgroundColor:'rgba(192,57,43,.1)',borderWidth:2,pointRadius:3,tension:.3,fill:false,order:1}
    ]
  },
  options:{responsive:true,interaction:{mode:'index',intersect:false},plugins:{legend:{labels:{font:{size:11},color:'#7a6a50'}}},scales:{x:{ticks:{font:{size:10}},grid:{color:'#2e2518'}},y:{beginAtZero:true,ticks:{font:{size:10}},grid:{color:'#2e2518'}}}}
});

// 時間帯別
new Chart(document.getElementById('hourlyChart'),{
  type:'bar',
  data:{
    labels:Array.from({length:24},(_,i)=>i+'時'),
    datasets:[{label:'PV',data:<?= $chart_hourly ?>,backgroundColor:Array.from({length:24},(_,i)=>i>=9&&i<=18?'rgba(200,169,110,.7)':i>=19||i<=6?'rgba(142,68,173,.5)':'rgba(41,128,185,.5)'),borderRadius:2}]
  },
  options:{responsive:true,plugins:{legend:{display:false}},scales:{x:{ticks:{font:{size:9}},grid:{color:'#2e2518'}},y:{beginAtZero:true,ticks:{font:{size:10}},grid:{color:'#2e2518'}}}}
});

// 曜日別
new Chart(document.getElementById('dowChart'),{
  type:'bar',
  data:{
    labels:<?= $chart_dow_labels ?>,
    datasets:[{label:'PV',data:<?= $chart_dow_data ?>,backgroundColor:['rgba(192,57,43,.6)','rgba(200,169,110,.6)','rgba(200,169,110,.6)','rgba(200,169,110,.6)','rgba(200,169,110,.6)','rgba(200,169,110,.6)','rgba(41,128,185,.6)'],borderRadius:3}]
  },
  options:{responsive:true,plugins:{legend:{display:false}},scales:{x:{ticks:{font:{size:11}},grid:{color:'#2e2518'}},y:{beginAtZero:true,ticks:{font:{size:10}},grid:{color:'#2e2518'}}}}
});

// 流入元円グラフ
new Chart(document.getElementById('refChart'),{
  type:'doughnut',
  data:{
    labels:<?= $chart_ref_labels_j ?>,
    datasets:[{data:<?= $chart_ref_data_j ?>,backgroundColor:<?= $chart_ref_colors_j ?>,borderWidth:1,borderColor:'#1a1510'}]
  },
  options:{responsive:true,plugins:{legend:{position:'right',labels:{font:{size:11},color:'#f0e8d8',padding:12}}}}
});
</script>
</body>
</html>
