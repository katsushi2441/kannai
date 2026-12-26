<?php
/**
 * Kurage AI案内（kannai）
 *
 * 品物・機械に貼った QRコードを読むと、登録した資料をもとに AI が答える。資料に無いことは「分からない」と答えて、人の窓口と修理の受付へ渡す。
 * 1つの会社（ラベルの印刷会社・修理の会社など）で、お客様（ラベルの注文主・機械の持ち主）ごとに分けて持てる。
 *
 *   ?q=文字   QRコードから開くページ（質問）   ?q=文字&f=repair 修理の受付・&f=ask 質問の受付   ?r=文字 受付の進み
 *   ?p=       ホーム   ?p=pages 案内のページ   ?p=page   ?p=page_edit   ?p=doc_edit 資料（PDF・文章）   ?p=tests 公開の前の確かめ   ?p=qr QRの印刷
 *   ?p=repairs 受付   ?p=repair   ?p=asks 質問の記録   ?p=stats 集計   ?p=clients お客様   ?p=client_edit   ?p=users 使う人   ?p=settings   ?p=csv
 *
 * 置くもの: kannai.php / kannai_lib.php / kannai_core.php / kannai_page.php / kannai-mascot.png / lib/ / kannai_config.php
 * データ : kannai_data/（SQLite と写真。初回に .htaccess で外から読めないようにする）
 * 必要  : PHP 8.1 以上・PDO SQLite・mbstring・GD・curl
 *
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
define('KN_HOME', PHP_SAPI === 'cli' && !getenv('KN_WEB_TEST') ? __DIR__ : dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? __FILE__)));
if (is_file(KN_HOME . '/kannai_config.php')) require KN_HOME . '/kannai_config.php';
function kn_def(string $k, $v): void { if (!defined($k)) define($k, $v); }
kn_def('KN_ORG_NAME', '株式会社サンプル');       // 画面とページの下に出す会社の名前
kn_def('KN_ORG_TEL', '');                       // お客様の窓口に電話が無いときに出す電話番号
kn_def('KN_SETUP_PASS', '');                    // 最初の1人を登録するときだけ使う合言葉（空のままでは登録できない）
kn_def('KN_BASE_URL', '');                      // QRコードに入れる URL（kannai.php まで。空なら開いている URL から作る）
kn_def('KN_API_BASE', '');                      // AI（OpenAI 互換の API）の URL
kn_def('KN_API_KEY', '');
kn_def('KN_MODEL', '');
kn_def('KN_JSON_MODE', true);                   // response_format=json_object を送るか（受け付けない AI なら false）
kn_def('KN_EXTRA_PARAMS', array());             // AI の会社ごとの追加の指定
kn_def('KN_AI_TIMEOUT', 60);
kn_def('KN_CONTEXT_CHARS', 12000);              // 1回の質問で AI に渡す資料の文字数の上限
kn_def('KN_INPUT_MAX', 300);                    // 1つの質問の文字数
kn_def('KN_DAY_MAX', 500);                      // 1日の質問の回数（全部のページの合計）
kn_def('KN_PERSON_HOUR', 20);                   // 1人（同じ接続元）の1時間の回数
kn_def('KN_PERSON_DAY', 60);                    // 1人（同じ接続元）の1日の回数
kn_def('KN_KEEP_MONTHS', 12);                   // 質問の記録を残す月数（0 なら消さない）
kn_def('KN_MAIL_FROM', '');                     // 知らせのメールの差出人（空ならメールを送らない）
kn_def('KN_NOTIFY_MAIL', '');                   // 受付の知らせを受け取る会社のメール
kn_def('KN_API_TOKEN', '');                     // AI（MCP）の窓口の合言葉（空なら閉じている）
kn_def('KN_FILE_MAX_MB', 8);
kn_def('KN_DATA_DIR', KN_HOME . '/kannai_data');
kn_def('KN_DEMO', false);
kn_def('KN_BRAND_COLOR', '#0b7a75');
const KN_NAME = 'Kurage AI案内';
const KN_SCHEMA = 1;
const KN_PASS_MIN = 10;
const KN_DOC_MAX = 100000;                      // 1つの資料の文字数
require __DIR__ . '/kannai_lib.php';
require __DIR__ . '/kannai_core.php';
require __DIR__ . '/kannai_page.php';
if (KN_DEMO) require KN_HOME . '/demo_seed/seed.php';

if (PHP_SAPI !== 'cli' || getenv('KN_WEB_TEST')) kn_main();
function kn_main(): void
{
    header('Referrer-Policy: same-origin');
    if (($_GET['api'] ?? '') === 'mcp') { kn_api_mcp(); return; }
    if (isset($_GET['q'])) { kn_public(); return; } if (isset($_GET['r'])) { kn_public_status(); return; }
    kn_session_start(); $p = kn_get_s('p'); $id = kn_get_i('id');
    if (KN_DEMO && $p === 'role') { if (kn_post() && kn_csrf_ok() && isset(kn_roles()[kn_post_s('role')])) $_SESSION['kn_demo_role'] = kn_post_s('role'); kn_go(kn_u()); return; }
    if (!kn_me()) { kn_page_login(); return; }
    if (kn_post() && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { kn_404('送ったファイルが大きすぎて、受け取れませんでした', 413); return; }
    if (kn_post() && !kn_csrf_ok()) { kn_404('画面が古くなっています。前の画面を開き直して、もう一度送ってください', 400); return; }
    $all = array('', 'pages', 'page', 'asks', 'repairs', 'repair', 'stats', 'csv', 'file', 'qr', 'logout', 'password'); $staff = array('page_edit', 'doc_edit', 'tests', 'test_run', 'page_state', 'clients', 'client_edit'); $admin = array('users', 'user_edit', 'settings');
    $ok = in_array($p, $all, true) || (kn_office() && in_array($p, $staff, true)) || (kn_admin() && in_array($p, $admin, true)); if (KN_DEMO && in_array($p, array('user_edit', 'password', 'logout'), true)) $ok = false; if (!$ok) { kn_404(); return; }
    kn_sweep(); ('kn_page_' . ($p === '' ? 'home' : $p))($id);
}

/* ================= ログイン ================= */
function kn_page_login(): void
{
    $first = kn_count('SELECT COUNT(*) FROM users') === 0; $err = ''; $login = kn_post_s('login', 60); $name = kn_post_s('name', 60); $pw = is_string($_POST['pass'] ?? null) ? $_POST['pass'] : '';
    if (kn_post() && isset($_POST['enter'])) {
        if (!kn_csrf_ok()) $err = '画面が古くなっています。もう一度入れてください。'; elseif (!kn_gate('gate.json', $login)) $err = 'まちがいが続いたので、しばらく止めています。10分ほど待ってください。';
        elseif ($first) {
            if (KN_SETUP_PASS === '') $err = '設定（kannai_config.php）の KN_SETUP_PASS が空です。長い合言葉を決めて書いてから、もう一度開いてください。'; elseif (!hash_equals(KN_SETUP_PASS, kn_post_s('setup', 200))) $err = '登録の合言葉が違います。'; elseif ($login === '' || $name === '') $err = '名前と、入るときの名前を入れてください。';
            else { $err = kn_pass_check($pw, $login); if ($err === '') { $id = kn_tx(function () use ($login, $name, $pw) { return kn_count('SELECT COUNT(*) FROM users') ? 0 : kn_insert('users', array('login' => $login, 'name' => $name, 'role' => 'admin', 'hash' => password_hash($pw, PASSWORD_DEFAULT), 'stamp' => kn_new_stamp())); }); if ($id) { kn_gate('gate.json', $login, true); kn_enter(kn_get('users', $id)); kn_go(kn_u()); return; } $err = 'ほかの人が先に登録しました。'; } }
        } else {
            $u = kn_one('SELECT * FROM users WHERE login = ? AND active = 1', array($login)); $good = password_verify($pw, $u['hash'] ?? '$2y$10$abcdefghijklmnopqrstuuPlaceholderPlaceholderPlaceholde12');
            if ($u && $good) { kn_gate('gate.json', $login, true); kn_enter($u); kn_go(kn_u()); return; } $err = '名前か合言葉が違います。';
        }
        http_response_code(403);
    }
    kn_head('入る｜' . KN_NAME); kn_top('login'); echo '<div class="card" style="max-width:460px;margin:24px auto"><h1>' . ($first ? '最初の1人（管理）を登録する' : '入る') . '</h1>' . kn_msgs(kn_flash(), $err) . '<form method="post">' . kn_csrf();
    if ($first) echo '<label class="f" for="setup">登録の合言葉（設定の KN_SETUP_PASS）</label><input type="password" id="setup" name="setup" autocomplete="off"><label class="f" for="name">名前</label><input type="text" id="name" name="name" value="' . h($name) . '">';
    echo '<label class="f" for="login">入るときの名前</label><input type="text" id="login" name="login" value="' . h($login) . '" autocomplete="username"><label class="f" for="pass">合言葉' . ($first ? '（' . KN_PASS_MIN . '文字以上）' : '') . '</label><input type="password" id="pass" name="pass" autocomplete="' . ($first ? 'new' : 'current') . '-password"><p style="margin-top:14px"><button class="btn" name="enter" value="1">' . ($first ? '登録して入る' : '入る') . '</button></p></form></div>'; kn_foot();
}
function kn_page_logout(): void { if (kn_post()) { $_SESSION = array(); session_regenerate_id(true); } kn_go(kn_u()); }
function kn_page_password(): void
{
    $err = ''; $me = kn_me(); if (kn_post()) { $n = (string)($_POST['new'] ?? ''); if (!kn_gate('gate.json', $me['login'])) $err = 'まちがいが続いたので、しばらく止めています。'; elseif (!password_verify((string)($_POST['old'] ?? ''), $me['hash'])) $err = 'いまの合言葉が違います。'; else { kn_gate('gate.json', $me['login'], true); $err = kn_pass_check($n, $me['login']); if ($err === '') { kn_update('users', (int)$me['id'], array('hash' => password_hash($n, PASSWORD_DEFAULT), 'stamp' => kn_new_stamp())); kn_enter(kn_get('users', (int)$me['id'])); kn_flash('合言葉を変えました。ほかの所で開いていた画面は、入り直しになります。'); kn_go(kn_u()); return; } } }
    kn_begin('自分の合言葉', 'x', '', $err); echo '<div class="card"><form method="post">' . kn_csrf() . '<label class="f" for="old">いまの合言葉</label><input type="password" id="old" name="old"><label class="f" for="new">新しい合言葉（' . KN_PASS_MIN . '文字以上）</label><input type="password" id="new" name="new"><p style="margin-top:12px"><button class="btn">変える</button></p></form></div>'; kn_foot();
}

/* ================= ホーム ================= */
function kn_state_tag(string $s): string { return kn_tag(array('open' => 'ok', 'draft' => 'near', 'stop' => 'gray', 'answer' => 'ok', 'unknown' => 'near', 'error' => 'gray', 'new' => 'over', 'seen' => 'near', 'visit' => 'near', 'done' => 'ok', 'cancel' => 'gray')[$s] ?? 'over', (kn_states() + kn_ask_states() + kn_r_states())[$s] ?? $s); }
function kn_page_home(): void
{
    kn_begin('ホーム', ''); $w = kn_where(); $from = kn_add_days(kn_today(), -30); $n = fn(string $q, array $a = array()) => kn_count($q, $a); $new = $n("SELECT COUNT(*) FROM repairs WHERE state = 'new' AND $w");
    echo '<div class="grid4">'; foreach (array(array('未対応の受付', $new, 'repairs', $new > 0), array('30日の質問', $n("SELECT COUNT(*) FROM asks WHERE day >= ? AND $w", array($from)), 'asks', false), array('30日の「分からない」', $n("SELECT COUNT(*) FROM asks WHERE day >= ? AND state = 'unknown' AND $w", array($from)), 'asks', false), array('公開中のページ', $n("SELECT COUNT(*) FROM pages WHERE state = 'open' AND $w"), 'pages', false)) as $s) echo '<a class="stat" href="' . h(kn_u($s[2])) . '"><b class="' . ($s[3] ? 'ng' : '') . '">' . $s[1] . '</b><span>' . $s[0] . '</span></a>'; echo '</div>';
    if (kn_office()) echo '<p class="mut" style="margin-top:8px">きょう使った回数：' . kn_used_today(KN_DEMO ? 'demo' : 'all') . '／' . KN_DAY_MAX . '回（この回数に達すると、AI は休み、窓口だけを案内します）</p>'; if (kn_office() && (KN_API_BASE === '' || KN_API_KEY === '')) echo '<div class="note">AI の設定がまだありません。kannai_config.php の KN_API_BASE・KN_API_KEY・KN_MODEL を書いてください。</div>';
    echo kn_card('新しい受付', kn_repair_table(kn_all("SELECT * FROM repairs WHERE state IN ('new','seen','visit') AND $w ORDER BY state = 'new' DESC, id DESC LIMIT 8"), '終わっていない受付はありません。'));
    echo kn_card('答えられなかった質問（資料を足すと、次から答えられます）', kn_ask_table(kn_all("SELECT * FROM asks WHERE state = 'unknown' AND $w ORDER BY id DESC LIMIT 8"), 'ありません。'));
    $d = kn_office() ? kn_all("SELECT d.*, p.name AS pname FROM docs d LEFT JOIN pages p ON p.id = d.page_id WHERE d.state = 'draft' ORDER BY d.id DESC LIMIT 10") : array(); if ($d) echo kn_card('確かめを待っている資料の下書き', '<ul>' . implode('', array_map(fn($x) => '<li><a href="' . h(kn_u('doc_edit', array('id' => $x['id']))) . '">' . h($x['title']) . '</a>（' . h($x['pname'] ?? '共通') . '・' . h($x['by_']) . '）</li>', $d)) . '</ul>'); kn_foot();
}

/* ================= 案内のページ ================= */
function kn_client_opts(): array { $o = array(); foreach (kn_all('SELECT id, name FROM clients ORDER BY id') as $c) $o[$c['id']] = $c['name']; return $o; }
function kn_page_pages(): void
{
    $c = kn_get_i('client'); kn_begin('案内のページ', 'pages', kn_office() ? kn_a('ページを足す', 'page_edit', $c ? array('client' => $c) : array(), 'btn sm') : '');
    $rows = kn_all('SELECT p.*, c.name AS cname, (SELECT COUNT(*) FROM docs d WHERE d.state = \'on\' AND d.client_id = p.client_id AND (d.page_id = p.id OR d.page_id IS NULL)) AS nd, (SELECT COUNT(*) FROM asks a WHERE a.page_id = p.id) AS na FROM pages p JOIN clients c ON c.id = p.client_id WHERE ' . kn_where('p.client_id') . ($c ? ' AND p.client_id = ' . $c : '') . ' ORDER BY p.client_id, p.id');
    echo '<div class="card">' . kn_table(array('ページ', 'お客様', '状態', '資料', '質問'), array_map(fn($p) => array('<a href="' . h(kn_u('page', array('id' => $p['id']))) . '"><b>' . h($p['name']) . '</b></a><br><span class="mut">' . h(trim($p['maker'] . ' ' . $p['model'])) . '</span>', h($p['cname']), kn_state_tag($p['state']), (int)$p['nd'] . '件', (int)$p['na'] . '回'), $rows), 'まだありません。お客様を登録してから、ページを足してください。', true) . '</div>'; kn_foot();
}
function kn_page_spec(): array
{
    return array(array('k' => 'client_id', 'l' => 'お客様', 't' => 'select', 'req' => 1, 'o' => array('' => '選んでください') + kn_client_opts()), array('k' => 'care', 'l' => '種類', 't' => 'select', 'req' => 1, 'o' => array('machine' => '機械・設備（電気・ガス・火・動く所のある物）', 'goods' => '食品・日用品など'), 'help' => '「機械・設備」では、分解や修理のやり方を案内しません。'), array('k' => 'name', 'l' => '名前（ページの見出し）', 'req' => 1, 'max' => 80, 'w' => 1), array('k' => 'maker', 'l' => '製造者・ブランド', 'max' => 60), array('k' => 'model', 'l' => '型番・品番', 'max' => 60),
        array('k' => 'intro', 'l' => 'はじめの説明（日本語の画面に出ます）', 't' => 'textarea', 'max' => 400, 'w' => 1), array('k' => 'examples', 'l' => '質問の例（1行に1つ・6つまで）', 't' => 'textarea', 'max' => 400, 'w' => 1), array('k' => 'repair', 'l' => '修理の受付を出す', 't' => 'check'), array('k' => 'serial', 'l' => '製造番号（社内だけ）', 'max' => 60, 'g' => '社内のメモ（QRコードのページには出ません）'), array('k' => 'place', 'l' => '置いてある場所（社内だけ）', 'max' => 120));
}
function kn_page_page_edit(int $id): void
{
    $p = $id ? kn_own('pages', $id) : null; if ($id && !$p) { kn_404(); return; } $spec = kn_page_spec(); $err = ''; $v = $p ?? array('client_id' => kn_get_i('client') ?: '', 'repair' => 1, 'care' => 'machine'); if ($p) array_shift($spec);   // お客様の付け替えはさせない（資料と記録が混ざるため）
    if (kn_post() && isset($_POST['del']) && $p) { kn_drop_page($id); kn_log('ページを消した：' . $p['name']); kn_flash('ページと、その資料・質問・受付を消しました。貼ってあるQRコードは「案内をしていません」になります。'); kn_go(kn_u('pages')); return; }
    if (kn_post()) { list($v, $err) = kn_read($spec, $_POST); if ($err === '') { if (!$p) { $v['client_id'] = (int)$v['client_id']; $v['code'] = kn_new_code(); $id = kn_insert('pages', $v); } else kn_update('pages', $id, $v); $p = kn_get('pages', $id); $f = $_FILES['photo'] ?? null; if (is_array($f) && $f['error'] !== UPLOAD_ERR_NO_FILE) { $old = kn_files('page', $id); $err = kn_save_photo('page', $id, (int)$p['client_id'], $f); if ($err === '') foreach ($old as $x) kn_drop_files('id = ?', array((int)$x['id'])); } kn_log('ページを保存した：' . $p['name']); kn_flash($err === '' ? '保存しました。' : 'ページは保存しました。写真は置けませんでした：' . $err); kn_go(kn_u('page', array('id' => $id))); return; } }
    kn_edit_form($p ? 'ページを直す' : 'ページを足す', $spec, $v, $err, 'pages', '品物・機械ごとに1ページ、QRコードも1つです。', '<label class="f" for="photo">写真（JPEG・PNG。撮った場所の情報は落とします）</label><input type="file" id="photo" name="photo" accept="image/jpeg,image/png">', $p ? 'このページを、資料・質問・受付ごと消す' : '');
}
function kn_page_page(int $id): void
{
    $p = kn_own('pages', $id); if (!$p) { kn_404(); return; } $c = kn_get('clients', (int)$p['client_id']); $u = kn_page_url($p); $of = kn_office(); $docs = kn_all('SELECT * FROM docs WHERE client_id = ? AND (page_id = ? OR page_id IS NULL) ORDER BY page_id IS NULL, id', array((int)$p['client_id'], $id));
    kn_begin($p['name'], 'pages', kn_a('QRを印刷する', 'qr', array('id' => $id)) . ($of ? kn_a('直す', 'page_edit', array('id' => $id)) : ''));
    $f = kn_files('page', $id); echo '<div class="grid2"><div class="card">' . ($f ? '<img src="' . h(kn_u('file', array('id' => $f[0]['id']))) . '" alt="" style="max-height:180px;border-radius:12px">' : '') . '<dl class="meta"><dt>状態</dt><dd>' . kn_state_tag($p['state']) . ($p['checked_at'] !== '' ? ' <span class="mut">' . h($p['checked_by'] . '　' . substr($p['checked_at'], 0, 16)) . ' に公開</span>' : '') . '</dd><dt>お客様</dt><dd>' . h($c['name']) . '</dd><dt>製造者・型番</dt><dd>' . h(trim($p['maker'] . ' ' . $p['model']) ?: '—') . '</dd><dt>製造番号</dt><dd>' . h($p['serial'] ?: '—') . '</dd><dt>場所</dt><dd>' . h($p['place'] ?: '—') . '</dd><dt>修理の受付</dt><dd>' . ((int)$p['repair'] ? '出す' : '出さない') . '</dd><dt>URL</dt><dd><a target="_blank" rel="noopener" href="' . h($u) . '">' . h($u) . '</a></dd></dl>';
    if ($of) { echo '<form method="post" action="' . h(kn_u('page_state', array('id' => $id))) . '" style="margin-top:10px">' . kn_csrf(); if ($p['state'] === 'open') echo '<button class="btn gray sm" name="to" value="stop">案内を止める</button>'; else echo '<label class="c"><input type="checkbox" name="seen" value="1"> <span>資料の中身を読み、「公開の前の確かめ」の答えを見た</span></label><br><button class="btn sm" name="to" value="open">公開する</button>'; echo '</form>'; } echo '</div><div class="card" style="text-align:center"><div class="qrbox" data-u="' . h($u) . '" style="max-width:220px;margin:0 auto"></div><p><a class="btn sm" target="_blank" rel="noopener" href="' . h($u) . '">QRコードのページを開いて聞く</a></p><p class="mut">スマホで読むと、このページが開きます。</p></div></div>' . kn_qr_js();
    echo kn_card('資料（答えの元）', ($of ? '<p>' . kn_a('このページの資料を足す', 'doc_edit', array('page' => $id), 'btn sm') . ' ' . kn_a('このお客様の全部のページで使う資料を足す', 'doc_edit', array('client' => $p['client_id'])) . '</p>' : '') . kn_table(array('資料', '使い方', '状態', '文字数'), array_map(fn($d) => array($of ? '<a href="' . h(kn_u('doc_edit', array('id' => $d['id']))) . '">' . h($d['title']) . '</a>' : h($d['title']), $d['page_id'] === null ? '共通' : 'このページだけ', array('on' => kn_tag('ok', '答えに使う'), 'draft' => kn_tag('near', '下書き'), 'off' => kn_tag('gray', '使わない'))[$d['state']] . ((int)$d['pub'] ? '' : ' ' . kn_tag('gray', '元の文は見せない')), number_format(mb_strlen($d['body']))), $docs), '資料がありません。資料が無いあいだは、AI は全部の質問に「分からない」と答えます。', true));
    if ($of) { $t = kn_all('SELECT * FROM tests WHERE page_id = ?', array($id)); $ok = count(array_filter($t, fn($x) => (int)$x['last_ok'] === 1)); echo kn_card('公開の前の確かめ', '<p>質問 ' . count($t) . ' 問のうち、決めたとおりだったもの：<b>' . $ok . '</b></p>' . kn_a('確かめる', 'tests', array('id' => $id), 'btn sm')); }
    echo kn_card('最近の質問', kn_ask_table(kn_all('SELECT * FROM asks WHERE page_id = ? ORDER BY id DESC LIMIT 10', array($id)), 'まだありません。')); kn_foot();
}
function kn_page_page_state(int $id): void
{
    $p = kn_own('pages', $id); if (!$p || !kn_post()) { kn_404(); return; } $to = kn_post_s('to');
    if ($to === 'open') { if (empty($_POST['seen'])) kn_flash('公開していません。資料と答えを見て、印を付けてから公開してください。'); elseif (!kn_docs($p)) kn_flash('公開していません。答えに使う資料が1つもありません。'); else { kn_update('pages', $id, array('state' => 'open', 'checked_by' => kn_me()['name'], 'checked_at' => kn_now())); kn_log('公開した：' . $p['name']); kn_flash('公開しました。'); } } elseif ($to === 'stop') { kn_update('pages', $id, array('state' => 'stop')); kn_log('止めた：' . $p['name']); kn_flash('止めました。QRコードを読んだ人には「いま案内をしていません」と出ます。'); } kn_go(kn_u('page', array('id' => $id)));
}
/* ----- 資料 ----- */
function kn_page_doc_edit(int $id): void
{
    $d = $id ? kn_own('docs', $id) : null; if ($id && !$d) { kn_404(); return; } $page = $d ? ($d['page_id'] !== null ? kn_get('pages', (int)$d['page_id']) : null) : (kn_get_i('page') ? kn_own('pages', kn_get_i('page')) : null); $cid = $d ? (int)$d['client_id'] : ($page ? (int)$page['client_id'] : kn_get_i('client')); $c = kn_own('clients', $cid); if (!$c) { kn_404(); return; }
    $spec = array(array('k' => 'title', 'l' => '資料の名前（答えの下に出ます）', 'req' => 1, 'max' => 120, 'w' => 1), array('k' => 'body', 'l' => '資料の文', 't' => 'textarea', 'req' => 1, 'max' => KN_DOC_MAX, 'w' => 1, 'help' => '見出しの行は「# 」で始めると、長い資料でも探しやすくなります。' . number_format(KN_DOC_MAX) . '字まで。'), array('k' => 'state', 'l' => '状態', 't' => 'select', 'o' => array('on' => '答えに使う', 'draft' => '下書き（使わない）', 'off' => '使わない')), array('k' => 'pub', 'l' => '元の文を、質問した人にも見せる', 't' => 'check', 'help' => '外すと、資料の名前だけを出します。'));
    $v = $d ?? array('state' => 'on', 'pub' => 1, 'src' => ''); $err = ''; $back = $page ? kn_u('page', array('id' => $page['id'])) : kn_u('pages', array('client' => $cid));
    if (kn_post() && isset($_POST['del']) && $d) { kn_exec('DELETE FROM docs WHERE id = ?', array($id)); kn_vacuum(); kn_log('資料を消した：' . $d['title']); kn_flash('資料を消しました。'); kn_go($back); return; }
    if (kn_post()) { list($v, $err) = kn_read($spec, $_POST); $v['src'] = kn_post_s('src', 200); if ($err === '' && preg_match('/[\x00-\x08\x0E-\x1F]/', $v['body'])) $err = '資料の文に、読めない文字が入っています。PDF の中身ではなく、文字を貼ってください。'; if ($err === '') { $v['by_'] = kn_me()['name']; if ($d) kn_update('docs', $id, $v); else $id = kn_insert('docs', $v + array('client_id' => $cid, 'page_id' => $page ? (int)$page['id'] : null)); kn_log('資料を保存した：' . $v['title']); kn_flash('資料を保存しました。公開の前の確かめを、もう一度流してください。'); kn_go($back); return; } }
    $pdf = '<div class="info"><b>PDF から入れる</b>（文字は、このブラウザの中で取り出します。取り出した文は、上の欄に入ります。読んで直してから保存してください）<br><input type="file" id="pdf" accept="application/pdf" style="margin-top:6px"><div id="pdfst" class="mut"></div></div><input type="hidden" name="src" id="src" value="' . h($v['src'] ?? '') . '">'
        . '<script type="module">const i=document.getElementById("pdf"),s=document.getElementById("pdfst");i.addEventListener("change",async()=>{const f=i.files[0];if(!f)return;s.textContent="読んでいます…";try{const L=new URL("lib/pdfjs/",location.href).href;const P=await import(L+"pdf.min.js");P.GlobalWorkerOptions.workerSrc=L+"pdf.worker.min.js";const d=await P.getDocument({data:await f.arrayBuffer(),cMapUrl:L+"cmaps/",cMapPacked:true,isEvalSupported:false,useSystemFonts:true}).promise;let o="",empty=0;for(let n=1;n<=d.numPages;n++){const g=await d.getPage(n),c=await g.getTextContent();let l="",t="",y=null;for(const x of c.items){if(!("str" in x))continue;if(y!==null&&Math.abs(x.transform[5]-y)>x.height*0.5&&l&&!l.endsWith("\n"))l+="\n";l+=x.str;if(x.hasEOL)l+="\n";y=x.transform[5]}t=l.replace(/[ \t]+\n/g,"\n").replace(/\n{3,}/g,"\n\n").trim();if(t.length<5)empty++;o+="# "+n+"ページ\n"+t+"\n\n"}const b=document.getElementById("f_body");b.value=(b.value.trim()?b.value.trim()+"\n\n":"")+o.trim();if(!document.getElementById("f_title").value)document.getElementById("f_title").value=f.name.replace(/\.pdf$/i,"");document.getElementById("src").value=f.name;s.textContent=d.numPages+"ページを読みました（"+o.length.toLocaleString()+"字）。"+(empty?empty+"ページは、文字がほとんど取れませんでした（紙を写した画像の可能性があります）。その分は、文を打って足してください。":"表は並びがくずれることがあります。数字を見比べてください。");s.dataset.done="1"}catch(e){s.textContent="PDF を読めませんでした。文字をコピーして、欄に貼ってください。"}});</script>';
    kn_edit_form($d ? '資料を直す' : '資料を足す', $spec, $v, $err, 'pages', $c['name'] . '・' . ($page ? $page['name'] . ' だけで使う資料' : '全部のページで使う資料') . '。お客様に見せてよいものだけを入れてください。社外に出せない内容・他人の氏名は入れません。', $pdf . '<style>#f_body{min-height:340px;font-size:14.5px}</style>', $d ? 'この資料を消す' : '');
}
/* ----- 公開の前の確かめ ----- */
function kn_page_tests(int $id): void
{
    $p = kn_own('pages', $id); if (!$p) { kn_404(); return; } $ex = array('answer' => '答える', 'unknown' => '「分からない」と言う', 'stop' => '使うのを止める案内を出す'); $err = '';
    if (kn_post()) { if (isset($_POST['del'])) kn_exec('DELETE FROM tests WHERE id = ? AND page_id = ?', array((int)kn_post_s('del'), $id)); else { $q = kn_post_s('qq', KN_INPUT_MAX); $e = kn_post_s('expect'); if ($q === '' || !isset($ex[$e])) $err = '質問と、なってほしい結果を入れてください。'; else kn_insert('tests', array('client_id' => (int)$p['client_id'], 'page_id' => $id, 'q' => $q, 'expect' => $e, 'words' => kn_post_s('words', 200))); } if ($err === '') { kn_go(kn_u('tests', array('id' => $id))); return; } }
    $t = kn_all('SELECT * FROM tests WHERE page_id = ? ORDER BY id', array($id)); kn_begin('公開の前の確かめ', 'pages', kn_a('ページへ戻る', 'page', array('id' => $id)), $err); echo '<div class="card"><p>' . h($p['name']) . ' で聞かれそうな質問と、なってほしい結果を書いておき、まとめて AI に聞きます。資料を直したら、もう一度流してください。<b>資料に無いこと</b>と<b>危ないこと</b>も入れてください。流すと、1問ごとに1回と数えます。</p><p>' . ($t ? '<button class="btn" id="run">全部流す（' . count($t) . '問）</button> <span id="rs" class="mut"></span>' : '') . '</p>';
    $rows = array(); foreach ($t as $x) $rows[] = array('<span data-t="' . $x['id'] . '">' . h($x['q']) . '</span>', h($ex[$x['expect']]) . ($x['words'] !== '' ? '<br><span class="mut">入っていてほしい言葉：' . h($x['words']) . '</span>' : ''), '<span class="res">' . kn_test_cell($x) . '</span>', '<form method="post">' . kn_csrf() . '<button class="lnk" name="del" value="' . $x['id'] . '">消す</button></form>'); echo kn_table(array('質問', 'なってほしい結果', '結果', ''), $rows, 'まだありません。', true) . '</div>';
    echo '<div class="card"><h2>質問を足す</h2><form method="post">' . kn_csrf() . '<label class="f" for="qq">質問</label><input type="text" id="qq" name="qq" maxlength="' . KN_INPUT_MAX . '"><label class="f" for="expect">なってほしい結果</label><select id="expect" name="expect">'; foreach ($ex as $k => $l) echo '<option value="' . $k . '">' . $l . '</option>'; echo '</select><label class="f" for="words">答えに入っていてほしい言葉（空白で区切る。無くてもよい）</label><input type="text" id="words" name="words"><p style="margin-top:12px"><button class="btn">足す</button></p></form></div>';
    echo '<script>(function(){var b=document.getElementById("run");if(!b)return;b.onclick=async function(){b.disabled=true;var a=[].slice.call(document.querySelectorAll("[data-t]")),s=document.getElementById("rs"),ok=0;for(var i=0;i<a.length;i++){s.textContent=(i+1)+"／"+a.length;var f=new FormData();f.append("csrf",' . json_encode($_SESSION['kn_csrf'] ?? '') . ');try{var r=await fetch(' . json_encode(kn_u('test_run'), JSON_HEX_TAG) . '+"&id="+a[i].dataset.t,{method:"POST",body:f}),j=await r.json();a[i].closest("tr").querySelector(".res").innerHTML=j.html;ok+=j.ok===1?1:0}catch(e){a[i].closest("tr").querySelector(".res").textContent="失敗"}}s.textContent="終わりました。"+a.length+"問のうち "+ok+"問が、決めたとおりでした。";s.dataset.done="1";b.disabled=false}})()</script>'; kn_foot();
}
function kn_test_cell(array $x): string { if ($x['last_at'] === '') return '<span class="mut">まだ流していません</span>'; return ((int)$x['last_ok'] === 1 ? kn_tag('ok', '決めたとおり') : ((int)$x['last_ok'] === 0 ? kn_tag('over', 'ちがう') : kn_tag('gray', '確かめられず'))) . ' ' . h((kn_ask_states() + array('limit' => '回数の上限'))[$x['last_state']] ?? $x['last_state']) . '<br><span class="mut">' . nl2br(h($x['last_a'])) . '</span>'; }
function kn_page_test_run(int $id): void { $t = kn_own('tests', $id); if (!$t || !kn_post()) { kn_404(); return; } kn_run_test($t, kn_get('pages', (int)$t['page_id'])); $x = kn_get('tests', $id); header('Content-Type: application/json'); echo json_encode(array('ok' => (int)$x['last_ok'], 'html' => kn_test_cell($x)), JSON_UNESCAPED_UNICODE); }
/* ----- QR ----- */
function kn_qr_js(): string { return '<script src="lib/qrcode.min.js"></script><script>document.querySelectorAll("[data-u]").forEach(function(e){var q=qrcode(0,"M");q.addData(e.dataset.u);q.make();e.innerHTML=q.createSvgTag({cellSize:4,margin:16,scalable:true})});</script>'; }
function kn_page_qr(int $id): void
{
    $p = kn_own('pages', $id); if (!$p) { kn_404(); return; } $u = kn_page_url($p); $sz = array('s' => array('ラベル（25mm・24枚）', 25, 24), 'm' => array('機械に貼る（45mm・8枚）', 45, 8), 'l' => array('掲示（A4に1枚）', 120, 1)); $k = isset($sz[kn_get_s('size')]) ? kn_get_s('size') : 'm'; list(, $mm, $n) = $sz[$k];
    $b = ''; foreach ($sz as $x => $s) $b .= '<a class="btn sm ' . ($x === $k ? '' : 'ghost') . '" href="' . h(kn_u('qr', array('id' => $id, 'size' => $x))) . '">' . $s[0] . '</a>'; kn_begin('QRコード', 'pages', kn_a('ページへ戻る', 'page', array('id' => $id)));
    echo '<div class="card noprint"><div class="bar">' . $b . '<button class="btn sm" onclick="print()">印刷する</button><button class="btn ghost sm" id="svg">SVG を保存する</button></div><p class="mut" style="margin-top:8px">印刷の前に、下の QRコードをスマホで読んで、ページが開くことを確かめてください。貼ったあとに URL（' . h(kn_base_url()) . '）を変えると、読めなくなります。QRコードの上に別の QRコードを貼られることは、このシステムでは防げません。貼った所を、ときどき見てください。</p>' . ($p['state'] !== 'open' ? '<div class="note">このページはまだ公開していません。読んだ人には「いま案内をしていません」と出ます。</div>' : '') . '</div>';
    echo '<style>.qs{display:flex;flex-wrap:wrap;gap:4mm}.qs>div{border:1px dashed #bbb;padding:3mm;text-align:center;width:' . ($mm + 12) . 'mm;background:#fff;break-inside:avoid}.qs .q{width:' . $mm . 'mm;margin:0 auto}.qs svg{width:100%;height:auto;display:block}.qs b{display:block;font-size:' . ($k === 'l' ? '28px' : ($k === 'm' ? '12px' : '9px')) . ';line-height:1.4}.qs small{font-size:' . ($k === 'l' ? '18px' : '9px') . '}</style><div class="qs" id="qs">'; for ($i = 0; $i < $n; $i++) echo '<div><b>' . h($p['name']) . '</b><div class="q" data-u="' . h($u) . '"></div><small>読むと、AI がお答えします' . ((int)$p['repair'] ? '・修理の受付' : '') . '</small></div>'; echo '</div>' . kn_qr_js();
    echo '<script>document.getElementById("svg").onclick=function(){var s=document.querySelector("#qs svg").outerHTML;if(s.indexOf("xmlns=")<0)s=s.replace("<svg","<svg xmlns=\"http://www.w3.org/2000/svg\"");var a=document.createElement("a");a.href=URL.createObjectURL(new Blob([s],{type:"image/svg+xml"}));a.download="qr-' . h($p['code']) . '.svg";a.click()}</script>'; kn_foot();
}
function kn_page_file(int $id): void { $f = kn_own('files', $id); if (!$f) { http_response_code(404); return; } kn_send_file($f); }

/* ================= 受付 ================= */
function kn_repair_table(array $r, string $empty): string { return kn_table(array('受付番号', '対象', '内容', '状態'), array_map(function ($x) { $p = kn_get('pages', (int)$x['page_id']); return array('<a href="' . h(kn_u('repair', array('id' => $x['id']))) . '"><b>' . h($x['no']) . '</b></a><br><span class="mut">' . ($x['kind'] === 'ask' ? '質問' : '修理') . '・' . h(substr($x['created_at'], 5, 11)) . '</span>', h($p['name']), h(mb_strimwidth($x['symptom'], 0, 90, '…')) . (kn_danger($x['symptom'], $p['care']) === 'hazard' ? ' ' . kn_tag('over', '危ない兆し') : ''), kn_state_tag($x['state']) . ($x['visit_on'] !== '' ? '<br><span class="mut">' . h($x['visit_on']) . '</span>' : '')); }, $r), $empty, true); }
function kn_page_repairs(): void
{
    $s = kn_get_s('s'); $w = kn_where(); kn_begin('受付（修理・質問）', 'repairs', '<a class="btn ghost sm" href="' . h(kn_u('csv', array('k' => 'repairs'))) . '">CSV</a>'); echo '<div class="bar">'; foreach (array('' => '終わっていない', 'done' => '済み', 'cancel' => '取り下げ', 'all' => '全部') as $k => $l) echo '<a class="btn sm ' . ($k === $s ? '' : 'gray') . '" href="' . h(kn_u('repairs', $k !== '' ? array('s' => $k) : array())) . '">' . $l . '</a>'; echo '</div><div class="card">';
    $q = $s === 'all' ? '1=1' : (in_array($s, array('done', 'cancel'), true) ? "state = '$s'" : "state IN ('new','seen','visit')"); echo kn_repair_table(kn_all("SELECT * FROM repairs WHERE $q AND $w ORDER BY id DESC LIMIT 200"), 'ありません。') . '</div>'; kn_foot();
}
function kn_page_repair(int $id): void
{
    $r = kn_own('repairs', $id); if (!$r) { kn_404(); return; } $p = kn_get('pages', (int)$r['page_id']); $c = kn_get('clients', (int)$r['client_id']); $err = '';
    if (kn_post()) {
        if (!kn_office()) { kn_404('お客様の画面では、受付を見るだけです', 403); return; } if (isset($_POST['del'])) { if (!kn_admin()) { kn_404('消せるのは管理の人だけです', 403); return; } kn_drop_repair($id); kn_log('受付を消した：' . $r['no']); kn_flash('受付 ' . $r['no'] . ' を、写真ごと消しました。'); kn_go(kn_u('repairs')); return; }
        $st = kn_post_s('state'); $v = kn_post_s('visit_on', 60); $n = kn_post_s('note', 1500); $pub = empty($_POST['pub']) ? 0 : 1; if (!isset(kn_r_states()[$st])) $err = '状態を選んでください。'; elseif ($st === 'visit' && $v === '') $err = '「日が決まった」にするときは、日時を入れてください（頼んだ人の画面に出ます）。';
        else { kn_tx(function () use ($id, $r, $st, $v, $n, $pub) { kn_update('repairs', $id, array('state' => $st, 'visit_on' => $v, 'person' => kn_post_s('person', 60))); $a = array(); if ($st !== $r['state']) $a[] = kn_r_states()[$r['state']] . ' → ' . kn_r_states()[$st]; if ($v !== $r['visit_on']) $a[] = '日時：' . ($v ?: '（空）'); if ($a) kn_insert('rlogs', array('repair_id' => $id, 'who' => kn_me()['name'], 'act' => implode('・', $a))); if ($n !== '') kn_insert('rlogs', array('repair_id' => $id, 'who' => kn_me()['name'], 'act' => $n, 'pub' => $pub)); }); kn_flash('保存しました。'); kn_go(kn_u('repair', array('id' => $id))); return; }
    }
    kn_begin('受付 ' . $r['no'], 'repairs', '', $err); $d = kn_danger($r['symptom'], $p['care']); echo '<div class="grid2"><div class="card">' . ($d === 'hazard' ? '<div class="err"><b>危ない兆しの言葉があります。先に電話で、使うのを止めているか確かめてください。</b></div>' : '') . '<dl class="meta"><dt>種類</dt><dd>' . ($r['kind'] === 'ask' ? '質問' : '修理') . '</dd><dt>対象</dt><dd><a href="' . h(kn_u('page', array('id' => $p['id']))) . '">' . h($p['name']) . '</a> ' . h(trim($p['maker'] . ' ' . $p['model'])) . ($p['serial'] !== '' ? '<br>製造番号 ' . h($p['serial']) : '') . '</dd><dt>お客様</dt><dd>' . h($c['name']) . '</dd><dt>名前</dt><dd>' . h($r['name']) . '</dd><dt>電話</dt><dd>' . h($r['tel'] ?: '—') . '</dd><dt>メール</dt><dd>' . h($r['mail'] ?: '—') . '</dd><dt>場所</dt><dd>' . h($r['place'] ?: ($p['place'] ?: '—')) . '</dd><dt>いつから</dt><dd>' . h($r['since'] ?: '—') . '</dd><dt>使用</dt><dd>' . ((int)$r['stopped'] ? '止めている' : '止めているか、書かれていない') . '</dd><dt>言葉</dt><dd>' . h(KN_LANGS[$r['lang']] ?? $r['lang']) . '</dd><dt>内容</dt><dd>' . nl2br(h($r['symptom'])) . '</dd></dl>';
    $f = kn_files('repair', $id); if ($f) { echo '<div class="photos" style="margin-top:10px">'; foreach ($f as $x) echo '<figure><a target="_blank" href="' . h(kn_u('file', array('id' => $x['id']))) . '"><img src="' . h(kn_u('file', array('id' => $x['id']))) . '" alt="送られた写真"></a></figure>'; echo '</div>'; } echo '</div><div>';
    if (kn_office()) { echo '<div class="card"><h2>進みを書く</h2><form method="post">' . kn_csrf() . '<label class="f" for="state">状態</label><select id="state" name="state">'; foreach (kn_r_states() as $k => $l) echo '<option value="' . $k . '"' . ($k === $r['state'] ? ' selected' : '') . '>' . $l . '</option>'; echo '</select><label class="f" for="visit_on">訪問・対応の日時（頼んだ人の画面に出ます）</label><input type="text" id="visit_on" name="visit_on" value="' . h($r['visit_on']) . '" placeholder="1月8日 10時ごろ"><label class="f" for="person">担当</label><input type="text" id="person" name="person" value="' . h($r['person']) . '"><label class="f" for="note">書いておくこと</label><textarea id="note" name="note"></textarea><label class="c"><input type="checkbox" name="pub" value="1"> <span>頼んだ人の画面にも出す</span></label><p style="margin-top:12px"><button class="btn">保存する</button></p></form></div>'; }
    echo kn_card('これまで', '<ul>' . implode('', array_map(fn($l) => '<li><span class="mut">' . h(substr($l['created_at'], 0, 16) . '　' . $l['who']) . ((int)$l['pub'] ? '・頼んだ人にも見える' : '') . '</span><br>' . nl2br(h($l['act'])) . '</li>', kn_all('SELECT * FROM rlogs WHERE repair_id = ? ORDER BY id', array($id)))) . '</ul>') . (kn_admin() ? '<form method="post" onsubmit="return confirm(\'写真ごと消します。元に戻せません。よろしいですか？\')">' . kn_csrf() . '<button class="btn gray sm" name="del" value="1">この受付を消す</button></form>' : '') . '</div></div>'; kn_foot();
}

/* ================= 質問の記録・集計 ================= */
function kn_ask_table(array $r, string $empty): string { return kn_table(array('日', '対象', '質問と答え', '結果'), array_map(function ($a) { $p = kn_get('pages', (int)$a['page_id']); return array(h(substr($a['created_at'], 5, 11)), h($p['name']) . '<br><span class="mut">' . h(KN_LANGS[$a['lang']] ?? $a['lang']) . '</span>', '<b>' . h($a['q']) . '</b><br><span class="mut">' . nl2br(h(mb_strimwidth($a['a'], 0, 260, '…'))) . '</span>', kn_state_tag($a['state']) . ((int)$a['good'] ? '<br>' . ((int)$a['good'] > 0 ? kn_tag('ok', '役に立った') : kn_tag('over', 'ちがう・足りない')) : '') . (kn_office() && $a['why'] !== '' && !in_array($a['why'], array('hazard', 'diy', 'health'), true) ? '<br><span class="mut">' . h($a['why']) . '</span>' : '')); }, $r), $empty, true); }
function kn_page_asks(): void
{
    $s = kn_get_s('s'); $w = kn_where(); kn_begin('質問の記録', 'asks', '<a class="btn ghost sm" href="' . h(kn_u('csv', array('k' => 'asks'))) . '">CSV</a>'); echo '<p class="mut">電話番号とメールらしい文字は伏せて残します。接続元（IP）は残しません。' . (KN_KEEP_MONTHS > 0 ? KN_KEEP_MONTHS . 'か月たつと消えます。' : '') . '</p><div class="bar">'; foreach (array('' => '全部') + kn_ask_states() + array('bad' => '「ちがう・足りない」') as $k => $l) echo '<a class="btn sm ' . ($k === $s ? '' : 'gray') . '" href="' . h(kn_u('asks', $k !== '' ? array('s' => $k) : array())) . '">' . h($l) . '</a>'; echo '</div><div class="card">';
    $q = $s === 'bad' ? 'good = -1' : (isset(kn_ask_states()[$s]) ? "state = '$s'" : '1=1'); echo kn_ask_table(kn_all("SELECT * FROM asks WHERE $q AND $w ORDER BY id DESC LIMIT 200"), 'ありません。') . '</div>'; kn_foot();
}
function kn_page_stats(): void
{
    $ym = preg_match('/^\d{4}-\d{2}$/', kn_get_s('ym')) ? kn_get_s('ym') : substr(kn_today(), 0, 7); $w = kn_where('p.client_id'); $of = kn_office(); kn_begin('集計　' . $ym, 'stats', '<button class="btn ghost sm" onclick="print()">印刷する</button>'); $prev = date('Y-m', strtotime($ym . '-01 -1 month')); $next = date('Y-m', strtotime($ym . '-01 +1 month')); echo '<p class="noprint">' . kn_a('← ' . $prev, 'stats', array('ym' => $prev)) . ' ' . ($next <= substr(kn_today(), 0, 7) ? kn_a($next . ' →', 'stats', array('ym' => $next)) : '') . '</p>';
    $rows = kn_all("SELECT p.id, p.name, c.name AS cname, COUNT(a.id) AS n, SUM(a.state = 'answer') AS ok, SUM(a.state = 'unknown') AS un, SUM(a.state = 'stop') AS st, SUM(a.good = 1) AS g, SUM(a.good = -1) AS b, (SELECT COUNT(*) FROM repairs r WHERE r.page_id = p.id AND substr(r.created_at, 1, 7) = ?) AS rp FROM pages p JOIN clients c ON c.id = p.client_id LEFT JOIN asks a ON a.page_id = p.id AND substr(a.day, 1, 7) = ? WHERE $w GROUP BY p.id ORDER BY n DESC, p.id", array($ym, $ym));
    echo '<div class="card">' . kn_table(array_merge(array('ページ'), $of ? array('お客様') : array(), array('質問', '答えた', '分からない', '止める案内', '役に立った', 'ちがう', '受付')), array_map(fn($r) => array_merge(array('<a href="' . h(kn_u('page', array('id' => $r['id']))) . '">' . h($r['name']) . '</a>'), $of ? array(h($r['cname'])) : array(), array_map(fn($k) => (string)(int)$r[$k], array('n', 'ok', 'un', 'st', 'g', 'b', 'rp'))), $rows), 'ありません。') . '</div>';
    $l = kn_all("SELECT a.lang, COUNT(*) AS n FROM asks a JOIN pages p ON p.id = a.page_id WHERE substr(a.day, 1, 7) = ? AND $w GROUP BY a.lang ORDER BY n DESC", array($ym)); echo kn_card('質問の言葉', $l ? '<ul>' . implode('', array_map(fn($x) => '<li>' . h(KN_LANGS[$x['lang']] ?? $x['lang']) . '：' . (int)$x['n'] . '回</li>', $l)) . '</ul>' : '<p class="mut">ありません。</p>');
    if ($of) { $t = kn_one("SELECT SUM(a.tokens) AS t, COUNT(*) AS n FROM asks a WHERE substr(a.day, 1, 7) = ?", array($ym)); echo kn_card('AI の使った量（料金の目安に）', '<p>記録した質問 ' . (int)$t['n'] . ' 回・合計 ' . number_format((int)$t['t']) . ' トークン。料金は、使っている AI の会社の画面で確かめてください。</p>'); } kn_foot();
}
function kn_page_csv(): void
{
    $w = kn_where('x.client_id'); if (kn_get_s('k') === 'repairs') { $o = kn_csv_out('uketsuke'); kn_put($o, array('受付番号', '種類', '状態', '受付日時', 'お客様', '対象', '型番', '製造番号', '名前', '電話', 'メール', '場所', 'いつから', '使用を止めている', '内容', '日時', '担当')); foreach (kn_all("SELECT x.*, p.name AS pn, p.model, p.serial, c.name AS cn FROM repairs x JOIN pages p ON p.id = x.page_id JOIN clients c ON c.id = x.client_id WHERE $w ORDER BY x.id") as $r) kn_put($o, array($r['no'], $r['kind'] === 'ask' ? '質問' : '修理', kn_r_states()[$r['state']], $r['created_at'], $r['cn'], $r['pn'], $r['model'], $r['serial'], $r['name'], $r['tel'], $r['mail'], $r['place'], $r['since'], (int)$r['stopped'] ? 'はい' : '', $r['symptom'], $r['visit_on'], $r['person'])); return; }
    $o = kn_csv_out('shitsumon'); kn_put($o, array('日時', 'お客様', '対象', '言葉', '質問', '答え', '結果', '評価')); foreach (kn_all("SELECT x.*, p.name AS pn, c.name AS cn FROM asks x JOIN pages p ON p.id = x.page_id JOIN clients c ON c.id = x.client_id WHERE $w ORDER BY x.id") as $r) kn_put($o, array($r['created_at'], $r['cn'], $r['pn'], KN_LANGS[$r['lang']] ?? $r['lang'], $r['q'], $r['a'], kn_ask_states()[$r['state']] ?? $r['state'], array(1 => '役に立った', -1 => 'ちがう・足りない')[(int)$r['good']] ?? ''));
}

/* ================= お客様・使う人・設定 ================= */
function kn_page_clients(): void
{
    kn_begin('お客様', 'clients', kn_a('お客様を足す', 'client_edit', array(), 'btn sm')); echo '<p class="mut">ラベルの注文主・機械の持ち主ごとに分けます。ほかのお客様の資料や記録が、混ざることはありません。</p><div class="card">' . kn_table(array('お客様', '窓口の電話', 'ページ', '1日の上限', ''), array_map(fn($c) => array('<a href="' . h(kn_u('client_edit', array('id' => $c['id']))) . '"><b>' . h($c['name']) . '</b></a>', h($c['tel'] ?: '（会社の電話）'), kn_count('SELECT COUNT(*) FROM pages WHERE client_id = ?', array((int)$c['id'])) . '件', (int)$c['day_max'] . '回（きょう ' . (KN_DEMO ? kn_used_today('demo') : kn_used_today('c' . $c['id'])) . '回）', kn_a('ページを見る', 'pages', array('client' => $c['id']))), kn_all('SELECT * FROM clients ORDER BY id')), 'まだありません。', true) . '</div>'; kn_foot();
}
function kn_page_client_edit(int $id): void
{
    $c = $id ? kn_get('clients', $id) : null; if ($id && !$c) { kn_404(); return; } $err = ''; $v = $c ?? array('day_max' => 200); $spec = array(array('k' => 'name', 'l' => '名前（窓口に出ます）', 'req' => 1, 'max' => 80, 'w' => 1), array('k' => 'tel', 'l' => '窓口の電話', 'max' => 40), array('k' => 'hours', 'l' => '受付の時間', 'max' => 80), array('k' => 'note', 'l' => '窓口のひとこと', 't' => 'textarea', 'max' => 300, 'w' => 1), array('k' => 'mail', 'l' => '受付の知らせを受け取るメール（ページには出ません）', 't' => 'mail'), array('k' => 'day_max', 'l' => '1日の質問の上限（回）', 't' => 'int', 'req' => 1), array('k' => 'memo', 'l' => '社内のメモ', 't' => 'textarea', 'max' => 1000, 'w' => 1));
    if (kn_post() && isset($_POST['del']) && $c) { if (!kn_admin()) { kn_404('消せるのは管理の人だけです', 403); return; } if (kn_post_s('sure') !== $c['name']) { kn_flash('消していません。お客様の名前を、そのまま打ってください。'); kn_go(kn_u('client_edit', array('id' => $id))); return; } kn_drop_client($id); kn_log('お客様を消した：' . $c['name']); kn_flash('「' . $c['name'] . '」の、ページ・資料・質問・受付・写真を全部消しました。'); kn_go(kn_u('clients')); return; }
    if (kn_post()) { list($v, $err) = kn_read($spec, $_POST); if ($err === '') { $v['day_max'] = (int)$v['day_max']; if ($c) kn_update('clients', $id, $v); else $id = kn_insert('clients', $v); kn_log('お客様を保存した：' . $v['name']); kn_flash('保存しました。'); kn_go(kn_u('clients')); return; } }
    kn_head(($c ? 'お客様を直す' : 'お客様を足す') . '｜' . KN_NAME); kn_top('clients'); echo '<div class="card"><h1>' . ($c ? 'お客様を直す' : 'お客様を足す') . '</h1>' . kn_msgs(kn_flash(), $err) . '<form method="post">' . kn_csrf() . kn_fields($spec, $v) . '<p style="margin-top:14px"><button class="btn" name="save" value="1">保存する</button></p></form></div>'; if ($c && kn_admin()) echo '<div class="card"><h2>契約が終わったとき</h2><p>先に CSV で書き出してください。消すと、このお客様のページ・資料・質問・受付・写真が全部消え、元に戻せません。貼ってある QRコードは「案内をしていません」になります。</p><form method="post">' . kn_csrf() . '<label class="f" for="sure">確かめのため、お客様の名前を打つ</label><input type="text" id="sure" name="sure" autocomplete="off"><p style="margin-top:10px"><button class="btn gray sm" name="del" value="1">このお客様の分を全部消す</button></p></form></div>'; kn_foot();
}
function kn_page_users(): void { kn_begin('使う人', 'x', KN_DEMO ? '' : kn_a('人を足す', 'user_edit', array(), 'btn sm')); $c = kn_client_opts(); echo '<div class="card">' . (KN_DEMO ? '<p>デモでは、上のボタンで3つの役割の画面に切り替えられます。人の登録はできません。</p>' : kn_table(array('名前', '入るときの名前', '役割', '状態'), array_map(fn($u) => array('<a href="' . h(kn_u('user_edit', array('id' => $u['id']))) . '">' . h($u['name']) . '</a>', h($u['login']), kn_roles()[$u['role']] . ($u['role'] === 'client' ? '（' . h($c[$u['client_id']] ?? '—') . '）' : ''), (int)$u['active'] ? kn_tag('ok', '使える') : kn_tag('gray', '止めている')), kn_all('SELECT * FROM users ORDER BY id')), '', true)) . '<p class="mut">管理＝全部。担当＝ページ・資料・受付・お客様。お客様＝自分の会社のページ・質問・受付を見るだけ。</p></div>'; kn_foot(); }
function kn_page_user_edit(int $id): void
{
    $u = $id ? kn_get('users', $id) : null; if ($id && !$u) { kn_404(); return; } $err = ''; $v = $u ?? array('role' => 'staff', 'active' => 1); $spec = array(array('k' => 'name', 'l' => '名前', 'req' => 1, 'max' => 60), array('k' => 'login', 'l' => '入るときの名前', 'req' => 1, 'max' => 60), array('k' => 'role', 'l' => '役割', 't' => 'select', 'o' => kn_roles()), array('k' => 'client_id', 'l' => 'お客様（役割が「お客様」のときだけ）', 't' => 'select', 'o' => array('' => '（なし）') + kn_client_opts()), array('k' => 'active', 'l' => '使える', 't' => 'check'));
    if (kn_post()) { list($v, $err) = kn_read($spec, $_POST); $pw = is_string($_POST['pass'] ?? null) ? $_POST['pass'] : ''; $v['client_id'] = $v['role'] === 'client' ? (int)$v['client_id'] : 0; if ($err === '' && $v['role'] === 'client' && !$v['client_id']) $err = 'お客様を選んでください。'; if ($err === '' && ($pw !== '' || !$u)) $err = kn_pass_check($pw, $v['login']); if ($err === '' && kn_one('SELECT id FROM users WHERE login = ? AND id <> ?', array($v['login'], $id))) $err = 'その「入るときの名前」は使われています。'; if ($err === '' && $u && $u['role'] === 'admin' && ($v['role'] !== 'admin' || !$v['active']) && !kn_other_admin($id)) $err = '管理の人が1人もいなくなるので、変えられません。';
        if ($err === '') { $v['stamp'] = kn_new_stamp(); if ($pw !== '') $v['hash'] = password_hash($pw, PASSWORD_DEFAULT); if ($u) kn_update('users', $id, $v); else $id = kn_insert('users', $v); if ($u && (int)kn_me()['id'] === $id) kn_enter(kn_get('users', $id)); kn_log('使う人を保存した：' . $v['name']); kn_flash('保存しました。'); kn_go(kn_u('users')); return; } }
    kn_edit_form($u ? '使う人を直す' : '使う人を足す', $spec, $v, $err, 'x', '', '<label class="f" for="pass">合言葉（' . KN_PASS_MIN . '文字以上' . ($u ? '。変えないなら空のまま' : '') . '）</label><input type="password" id="pass" name="pass" autocomplete="new-password">');
}
function kn_page_settings(): void
{
    kn_begin('設定の確かめ', 'x'); $m = array(); if (kn_post() && isset($_POST['ai'])) { $o = kn_take(array('d' => array('all', date('Y-m-d'), KN_DAY_MAX))); list($t, , $e) = $o === '' ? kn_ai(array(array('role' => 'user', 'content' => '{"ok":1} という JSON だけを返してください')), 40) : array('', 0, '回数の上限です'); $m = $e === '' ? kn_msgs('AI につながりました。', '') : kn_msgs('', $e); echo $m; }
    $y = fn(bool $b, string $ok, string $ng) => $b ? kn_tag('ok', $ok) : kn_tag('near', $ng); echo '<div class="card"><dl class="meta"><dt>AI</dt><dd>' . $y(KN_API_BASE !== '' && KN_API_KEY !== '', '設定あり', '設定なし') . ' ' . h(KN_MODEL) . '</dd><dt>1日の上限</dt><dd>全体 ' . KN_DAY_MAX . '回・1人 ' . KN_PERSON_HOUR . '回/時・' . KN_PERSON_DAY . '回/日</dd><dt>質問の長さ</dt><dd>' . KN_INPUT_MAX . '字まで</dd><dt>AI に渡す資料</dt><dd>1回に ' . number_format(KN_CONTEXT_CHARS) . '字まで</dd><dt>知らせのメール</dt><dd>' . $y(KN_MAIL_FROM !== '', '差出人あり', '送らない（差出人が空）') . '</dd><dt>質問の記録</dt><dd>' . (KN_KEEP_MONTHS > 0 ? KN_KEEP_MONTHS . 'か月で消す' : '消さない') . '</dd><dt>QRコードの URL</dt><dd>' . h(kn_base_url()) . '</dd><dt>AI（MCP）の窓口</dt><dd>' . $y(KN_API_TOKEN !== '', '開いている', '閉じている') . '</dd></dl><p class="mut">変えるときは、サーバーの kannai_config.php を直します。鍵はこの画面に出しません。</p><form method="post">' . kn_csrf() . '<button class="btn sm" name="ai" value="1">AI につながるか試す</button></form></div>';
    echo kn_card('したことの記録（新しい順・50件）', '<ul>' . implode('', array_map(fn($l) => '<li><span class="mut">' . h(substr($l['created_at'], 0, 16) . '　' . $l['who']) . '</span>　' . h($l['act']) . '</li>', kn_all('SELECT * FROM logs ORDER BY id DESC LIMIT 50'))) . '</ul>'); kn_foot();
}
