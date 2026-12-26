<?php
/** Kurage AI案内 — 共通の部品（日付・入力欄・データの置き場・ログイン・画面の枠・写真・CSV）。MIT License / (c) 株式会社エクスブリッジ */
declare(strict_types=1);
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function kn_self(): string { return (string)strtok((string)($_SERVER['REQUEST_URI'] ?? '/kannai.php'), '?'); }
function kn_u(string $p = '', array $q = array()): string { $q = ($p !== '' ? array('p' => $p) : array()) + $q; return kn_self() . ($q ? '?' . http_build_query($q) : ''); }
function kn_https(): bool { return (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' && $_SERVER['HTTPS'] !== '') || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'; }
function kn_path(): string { return rtrim(str_replace('\\', '/', dirname(kn_self())), '/') . '/'; }
function kn_now(): string { return defined('KN_TODAY') ? KN_TODAY . date(' H:i:s') : date('Y-m-d H:i:s'); }
function kn_today(): string { return defined('KN_TODAY') ? KN_TODAY : date('Y-m-d'); }
function kn_days(string $from, string $to): int { return (int)round((strtotime($to . ' 12:00') - strtotime($from . ' 12:00')) / 86400); }
function kn_add_days(string $ymd, int $n): string { return $ymd === '' ? '' : date('Y-m-d', strtotime($ymd . ' 12:00 ' . ($n >= 0 ? '+' : '') . $n . ' days')); }
function kn_rmtree(string $d): void
{
    foreach (array_diff(@scandir($d) ?: array(), array('.', '..')) as $f) { $f = $d . '/' . $f; is_dir($f) && !is_link($f) ? kn_rmtree($f) : @unlink($f); }
    @rmdir($d);
}
function kn_sandbox(): string
{
    static $id = null;
    if ($id !== null) return $id;
    $id = '';
    if (!KN_DEMO) return $id;
    $c = (string)($_COOKIE['kn_d'] ?? '');
    if (preg_match('/^[a-f0-9]{16}$/', $c) && is_dir(KN_DATA_DIR . '/demo/' . $c)) $id = $c;
    elseif (preg_match('/bot|crawl|spider|slurp|preview|fetch|curl|python|http|monitor/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot'))) return $id = '0000000000000000';
    else $id = bin2hex(random_bytes(8));
    if ($id !== $c && PHP_SAPI !== 'cli') setcookie('kn_d', $id, array('expires' => time() + 86400 * 2, 'path' => rtrim(str_replace('\\', '/', dirname(kn_self())), '/') . '/', 'secure' => kn_https(), 'httponly' => true, 'samesite' => 'Lax'));
    return $id;
}
function kn_dir(): string
{
    $d = KN_DATA_DIR . (KN_DEMO ? '/demo/' . kn_sandbox() : '');
    if (!is_dir($d)) {
        @mkdir($d, 0700, true);
        if (KN_DEMO) kn_demo_sweep();
    }
    if (!is_file(KN_DATA_DIR . '/.htaccess')) @file_put_contents(KN_DATA_DIR . '/.htaccess', "Require all denied\n");
    return $d;
}
function kn_demo_sweep(): void { foreach (glob(KN_DATA_DIR . '/demo/*', GLOB_ONLYDIR) ?: array() as $d) if (filemtime($d) < time() - 86400 * 2) kn_rmtree($d); }
/** まとめて書く。途中で失敗したら、全部を元に戻す。 */
function kn_tx(callable $f) { $db = kn_db(); if ($db->inTransaction()) return $f(); $db->exec('BEGIN IMMEDIATE'); try { $r = $f(); $db->exec('COMMIT'); return $r; } catch (Throwable $e) { try { $db->exec('ROLLBACK'); } catch (Throwable $x) { } throw $e; } }
/** 数は数のまま渡す（文字として渡すと、式と比べたときに一致しない）。 */
function kn_stmt(string $sql, array $a): PDOStatement { $s = kn_db()->prepare($sql); foreach (array_values($a) as $i => $v) $s->bindValue($i + 1, $v, is_int($v) || is_bool($v) ? PDO::PARAM_INT : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR)); $s->execute(); return $s; }
function kn_one(string $sql, array $a = array()): ?array { return kn_stmt($sql, $a)->fetch() ?: null; }
function kn_all(string $sql, array $a = array()): array { return kn_stmt($sql, $a)->fetchAll(); }
function kn_exec(string $sql, array $a = array()): void { kn_stmt($sql, $a); }
function kn_count(string $sql, array $a = array()): int { return (int)array_values(kn_one($sql, $a) ?? array(0))[0]; }
function kn_set(string $k, ?string $v = null): string
{
    if ($v !== null) { kn_exec('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', array($k, $v)); return $v; }
    return (string)(kn_one('SELECT v FROM settings WHERE k = ?', array($k))['v'] ?? '');
}
function kn_insert(string $table, array $v): int
{
    $v += array('created_at' => kn_now(), 'updated_at' => kn_now());
    kn_exec('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($v)) . ') VALUES (' . implode(', ', array_fill(0, count($v), '?')) . ')', array_values($v));
    return (int)kn_db()->lastInsertId();
}
function kn_update(string $table, int $id, array $v): void
{
    $v['updated_at'] = kn_now();
    kn_exec('UPDATE ' . $table . ' SET ' . implode(', ', array_map(fn($k) => $k . ' = ?', array_keys($v))) . ' WHERE id = ?', array_merge(array_values($v), array($id)));
}
function kn_get(string $table, int $id): ?array { return $id ? kn_one('SELECT * FROM ' . $table . ' WHERE id = ?', array($id)) : null; }
function kn_new_stamp(): string { return bin2hex(random_bytes(12)); }
function kn_session_start(): void
{
    session_name('kannai_' . substr(hash('sha256', KN_HOME . "\0" . KN_DATA_DIR), 0, 12));
    ini_set('session.use_strict_mode', '1'); ini_set('session.use_only_cookies', '1'); ini_set('session.gc_maxlifetime', '28800');
    session_set_cookie_params(array('lifetime' => 0, 'path' => kn_path(), 'secure' => kn_https(), 'httponly' => true, 'samesite' => 'Lax'));
    session_start();
}
function kn_in(): bool { return kn_me() !== null; }
function kn_enter(array $u): void { session_regenerate_id(true); $_SESSION = array('kn_in' => array('id' => (int)$u['id'], 'fp' => kn_fp($u))); }
/** 合言葉の決まり。戻り値はエラーの言葉。 */
function kn_pass_check(string $p, string $login): string
{
    if (mb_strlen($p) < KN_PASS_MIN) return '合言葉は ' . KN_PASS_MIN . ' 文字以上にしてください。'; if (strlen($p) > 72) return '合言葉が長すぎます（72バイトまで）。';
    return $login !== '' && mb_stripos($p, $login) !== false ? '合言葉に、入るときの名前を入れないでください。' : (count(array_unique(mb_str_split($p))) < 4 ? '同じ文字の繰り返しの合言葉は使えません。' : '');
}
function kn_csrf(): string { if (empty($_SESSION['kn_csrf'])) $_SESSION['kn_csrf'] = bin2hex(random_bytes(16)); return '<input type="hidden" name="csrf" value="' . h($_SESSION['kn_csrf']) . '">'; }
function kn_csrf_ok(): bool { return isset($_SESSION['kn_csrf'], $_POST['csrf']) && is_string($_POST['csrf']) && hash_equals((string)$_SESSION['kn_csrf'], $_POST['csrf']); }
function kn_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function kn_go(string $url): void { header('Location: ' . $url); }
function kn_gate(string $file, string $login = '', bool $undo = false): bool
{
    $h = @fopen(kn_dir() . '/' . $file, 'c+'); if (!$h) return false;
    flock($h, LOCK_EX); $now = time(); $keys = array('ip:' . (string)($_SERVER['REMOTE_ADDR'] ?? '') => 10); if ($login !== '') $keys['login:' . hash('sha256', mb_strtolower($login))] = 20;
    $a = json_decode((string)stream_get_contents($h), true) ?: array();
    foreach ($a as $k => $ts) { $a[$k] = array_values(array_filter((array)$ts, fn($t) => $t > $now - 600)); if (!$a[$k]) unset($a[$k]); }
    $ok = true; foreach ($keys as $k => $max) if (count($a[$k] ?? array()) >= $max) $ok = false;
    if ($undo) { foreach ($keys as $k => $_) if (!empty($a[$k])) { array_pop($a[$k]); if (!$a[$k]) unset($a[$k]); } } elseif ($ok) foreach ($keys as $k => $_) $a[$k][] = $now;
    ftruncate($h, 0); rewind($h); fwrite($h, (string)json_encode($a)); fflush($h); flock($h, LOCK_UN); fclose($h);
    return $ok;
}
function kn_msgs(string $msg, string $err): string { return ($msg !== '' ? '<div class="ok-msg">' . h($msg) . '</div>' : '') . ($err !== '' ? '<div class="err">' . nl2br(h($err)) . '</div>' : ''); }
function kn_tag(string $cls, string $text): string { return '<span class="lv ' . h($cls) . '">' . h($text) . '</span>'; }
function kn_flash(?string $s = null): string { if ($s !== null) { $_SESSION['kn_flash'] = $s; return ''; } $m = (string)($_SESSION['kn_flash'] ?? ''); unset($_SESSION['kn_flash']); return $m; }
function kn_get_i(string $k): int { return is_scalar($_GET[$k] ?? 0) ? (int)($_GET[$k] ?? 0) : 0; }
function kn_get_s(string $k): string { return is_string($_GET[$k] ?? '') ? ($_GET[$k] ?? '') : ''; }
function kn_post_s(string $k, int $n = 300): string { return is_string($_POST[$k] ?? '') ? mb_substr(trim(mb_scrub($_POST[$k] ?? '', 'UTF-8')), 0, $n) : ''; }
function kn_json(string $s): array { $a = json_decode($s, true); return is_array($a) ? $a : array(); }
function kn_h1(string $t, string $btn = ''): string { return '<div class="bar" style="justify-content:space-between"><h1>' . h($t) . '</h1><div class="bar noprint">' . $btn . '</div></div>'; }
function kn_a(string $label, string $p, array $q = array(), string $cls = 'btn ghost sm'): string { return '<a class="' . $cls . '" href="' . h(kn_u($p, $q)) . '">' . h($label) . '</a>'; }
/** $stack=true は、スマホで1行ずつ縦に並べる（押す所が画面の外に出ないように）。 */
function kn_table(array $head, array $rows, string $empty, bool $stack = false): string
{
    if (!$rows) return '<p class="mut">' . h($empty) . '</p>';
    $o = '<div class="scroll-x"><table' . ($stack ? ' class="stack"' : '') . '><tr>'; foreach ($head as $x) $o .= '<th>' . h($x) . '</th>'; $o .= '</tr>';
    foreach ($rows as $r) { $o .= '<tr>'; foreach ($r as $c) $o .= '<td>' . $c . '</td>'; $o .= '</tr>'; }
    return $o . '</table></div>';
}
function kn_card(string $h, string $body): string { return '<div class="card"><h2>' . h($h) . '</h2>' . $body . '</div>'; }
/** 写真を読み直して書き出す。スマホの写真に入っている撮影の場所（GPS）などの情報は、ここで落ちる。長い辺は 1600px まで。戻り値はエラーの言葉。 */
function kn_photo_write(string $src, string $mime, string $dst): string
{
    $s = @getimagesize($src); if (!$s || $s[0] < 1 || $s[1] < 1) return '写真を読めませんでした。';
    if ($s[0] * $s[1] > 50000000) return '写真の画素数が大きすぎます（5,000万画素まで）。';
    @ini_set('memory_limit', '512M'); $im = $mime === 'image/png' ? @imagecreatefrompng($src) : @imagecreatefromjpeg($src); if (!$im) return '写真を読めませんでした。';
    $o = 1; if ($mime === 'image/jpeg' && function_exists('exif_read_data')) $o = (int)((@exif_read_data($src) ?: array())['Orientation'] ?? 1);
    $k = min(1, 1600 / max($s[0], $s[1])); $w = max(1, (int)round($s[0] * $k)); $h = max(1, (int)round($s[1] * $k));
    $n = imagecreatetruecolor($w, $h); imagefill($n, 0, 0, imagecolorallocate($n, 255, 255, 255)); imagecopyresampled($n, $im, 0, 0, 0, 0, $w, $h, $s[0], $s[1]);
    $deg = array(3 => 180, 6 => -90, 8 => 90)[$o] ?? 0; if ($deg) { $r = imagerotate($n, $deg, 0); if ($r) $n = $r; }
    return imagejpeg($n, $dst, 82) ? '' : '写真を置けませんでした。';
}
function kn_csv_out(string $name) { header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name . '_' . date('Ymd') . '.csv')); $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); return $o; }
/** 表計算で式として動く頭の文字（前に空白や改行があっても、全角でも）には ' を付ける。数だけの値はそのまま。 */
function kn_csv_cell($x): string { $x = (string)$x; return preg_match('/^[\s\x{3000}\x00-\x1F]*[=+\-@＝＋－＠|%]/u', $x) && !preg_match('/^-?\d+(\.\d+)?$/D', $x) || preg_match('/^[\t\r\n]/', $x) ? "'" . $x : $x; }
function kn_put($o, array $row): void { fputcsv($o, array_map('kn_csv_cell', $row), ',', '"', ''); }
function kn_fields(array $spec, array $v): string
{
    $o = '<div class="fg">';
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text'; $val = (string)($v[$k] ?? ''); $w = 'w' . ($f['w'] ?? 2);
        if (!empty($f['g'])) $o .= '<h3 class="g" data-g="' . h($k) . '">' . h($f['g']) . '</h3>';
        $lab = h($f['l']) . (!empty($f['req']) ? ' <span class="req">*</span>' : ''); $help = !empty($f['help']) ? '<p class="mut" style="margin:2px 0 0">' . h($f['help']) . '</p>' : '';
        if ($t === 'check') { $o .= '<div class="' . $w . '" data-f="' . h($k) . '"><label class="c"><input type="checkbox" id="f_' . h($k) . '" name="' . h($k) . '" value="1"' . ((int)$val ? ' checked' : '') . '> <span>' . $lab . '</span></label>' . $help . '</div>'; continue; }
        $o .= '<div class="' . $w . '" data-f="' . h($k) . '"><label class="f" for="f_' . h($k) . '">' . $lab . '</label>';
        if ($t === 'select' || $t === 'ref') { $o .= '<select id="f_' . h($k) . '" name="' . h($k) . '">'; foreach ($f['o'] ?? array('' => '（なし）') as $ok => $ot) $o .= '<option value="' . h($ok) . '"' . ((string)$ok === $val ? ' selected' : '') . '>' . h($ot) . '</option>'; $o .= '</select>'; }
        elseif ($t === 'textarea') $o .= '<textarea id="f_' . h($k) . '" name="' . h($k) . '">' . h($val) . '</textarea>';
        else $o .= '<input type="text" id="f_' . h($k) . '" name="' . h($k) . '" value="' . h($val) . '" placeholder="' . h($f['ph'] ?? ($t === 'date' ? '2026-04-01' : '')) . '"' . ($t === 'num' ? ' inputmode="decimal"' : '') . ($t === 'date' ? ' autocomplete="off"' : '') . '>';
        $o .= $help . '</div>';
    }
    return $o . '</div>';
}

function kn_db(): PDO
{
    static $db = null, $at = ''; $path = kn_dir() . '/kannai.sqlite'; if ($db !== null && $at === $path) return $db;
    $at = $path; $db = new PDO('sqlite:' . $path, null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));
    $db->exec('PRAGMA busy_timeout=15000'); $db->exec('PRAGMA foreign_keys=ON'); $db->exec('PRAGMA secure_delete=ON');
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() < KN_SCHEMA) {   // 表を作るのは、鍵を取った1人だけ（同時に開かれてもぶつからない）
        $h = fopen(kn_dir() . '/schema.lock', 'c'); if (!$h || !flock($h, LOCK_EX)) throw new RuntimeException('データの置き場に書けません');
        try { if ((int)$db->query('PRAGMA user_version')->fetchColumn() < KN_SCHEMA) kn_make_tables($db); } finally { flock($h, LOCK_UN); fclose($h); }
    }
    if (KN_DEMO) @touch(kn_dir());
    return $db;
}
function kn_make_tables(PDO $db): void
{
    $db->query('PRAGMA journal_mode=' . (KN_DEMO ? 'DELETE' : 'WAL'))->fetchAll();
    $new = !$db->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'users'")->fetchColumn();
    $t = 'created_at TEXT, updated_at TEXT)'; $id = '(id INTEGER PRIMARY KEY AUTOINCREMENT, ';
    $c = 'client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE, '; $s = fn(string $k) => $k . " TEXT NOT NULL DEFAULT '', "; $n = fn(string $k, int $d = 0) => $k . ' INTEGER NOT NULL DEFAULT ' . $d . ', ';
    $db->exec("CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)");
    // お客様（ラベルの注文主・機械の持ち主）。tel・hours・note は、QRコードから開いたページに出す窓口。mail は受付の知らせの宛先（ページには出さない）
    $db->exec("CREATE TABLE IF NOT EXISTS clients $id name TEXT NOT NULL, " . $s('tel') . $s('hours') . $s('note') . $s('mail') . $n('day_max', 200) . $s('memo') . $t);
    // 使う人。client_id は「お客様」の人だけに入る（自分の会社の分だけが見える）。stamp は合言葉・役割・停止を変えるたびに作り直す印
    $db->exec("CREATE TABLE IF NOT EXISTS users $id login TEXT NOT NULL UNIQUE, name TEXT NOT NULL, role TEXT NOT NULL, client_id INTEGER NOT NULL DEFAULT 0, hash TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1, stamp TEXT NOT NULL, " . $t);
    // 案内のページ（品物・機械ごとに1つ）。code が QRコードの中の文字。care は machine（機械・設備）か goods（食品・日用品など）
    $db->exec("CREATE TABLE IF NOT EXISTS pages $id $c code TEXT NOT NULL UNIQUE, name TEXT NOT NULL, care TEXT NOT NULL DEFAULT 'machine', " . $s('maker') . $s('model') . $s('serial') . $s('place') . $s('intro') . $s('examples') . $n('repair', 1) . "state TEXT NOT NULL DEFAULT 'draft', " . $s('checked_by') . $s('checked_at') . $t);
    // 資料。page_id が NULL なら、そのお客様の全部のページで使う。state は on（答えに使う）・draft（下書き）・off（使わない）。pub は元の文をページで見せるか
    $db->exec("CREATE TABLE IF NOT EXISTS docs $id $c page_id INTEGER REFERENCES pages(id) ON DELETE CASCADE, title TEXT NOT NULL, body TEXT NOT NULL, " . $s('src') . "state TEXT NOT NULL DEFAULT 'on', " . $n('pub', 1) . $s('by_') . $t);
    // 質問の記録。電話番号・メールらしい文字は伏せて残す。接続元（IP）は残さない
    $db->exec("CREATE TABLE IF NOT EXISTS asks $id $c page_id INTEGER NOT NULL REFERENCES pages(id) ON DELETE CASCADE, day TEXT NOT NULL, sid TEXT NOT NULL, lang TEXT NOT NULL, q TEXT NOT NULL, a TEXT NOT NULL, state TEXT NOT NULL, why TEXT NOT NULL DEFAULT '', src TEXT NOT NULL DEFAULT '[]', tokens INTEGER NOT NULL DEFAULT 0, ms INTEGER NOT NULL DEFAULT 0, good INTEGER NOT NULL DEFAULT 0, " . $t);
    // 公開の前の確かめ（質問と、こうなってほしい結果）
    $db->exec("CREATE TABLE IF NOT EXISTS tests $id $c page_id INTEGER NOT NULL REFERENCES pages(id) ON DELETE CASCADE, q TEXT NOT NULL, expect TEXT NOT NULL, " . $s('words') . $s('last_state') . $s('last_a') . $n('last_ok', -1) . $s('last_at') . $t);
    // 修理の受付・質問の受付。token は頼んだ人が進みを見る URL の文字
    $db->exec("CREATE TABLE IF NOT EXISTS repairs $id $c page_id INTEGER NOT NULL REFERENCES pages(id) ON DELETE CASCADE, no TEXT NOT NULL UNIQUE, token TEXT NOT NULL UNIQUE, kind TEXT NOT NULL, name TEXT NOT NULL, " . $s('tel') . $s('mail') . $s('place') . "symptom TEXT NOT NULL, " . $s('since') . $n('stopped') . "state TEXT NOT NULL DEFAULT 'new', " . $s('visit_on') . $s('person') . "lang TEXT NOT NULL DEFAULT 'ja', once TEXT UNIQUE, " . $t);
    $db->exec("CREATE TABLE IF NOT EXISTS rlogs $id repair_id INTEGER NOT NULL REFERENCES repairs(id) ON DELETE CASCADE, who TEXT NOT NULL, act TEXT NOT NULL, pub INTEGER NOT NULL DEFAULT 0, " . $t);
    $db->exec("CREATE TABLE IF NOT EXISTS files $id $c owner TEXT NOT NULL, owner_id INTEGER NOT NULL, path TEXT NOT NULL, " . $t);
    $db->exec("CREATE TABLE IF NOT EXISTS logs $id who TEXT NOT NULL, act TEXT NOT NULL, " . $t);
    $db->exec('CREATE INDEX IF NOT EXISTS a_p ON asks(page_id, day); CREATE INDEX IF NOT EXISTS a_c ON asks(client_id, day); CREATE INDEX IF NOT EXISTS d_c ON docs(client_id, page_id); CREATE INDEX IF NOT EXISTS r_c ON repairs(client_id, state); CREATE INDEX IF NOT EXISTS f_o ON files(owner, owner_id)');
    if ($new && KN_DEMO) kn_demo_seed();
    $db->exec('PRAGMA user_version=' . KN_SCHEMA);
}
function kn_log(string $act): void { kn_insert('logs', array('who' => (string)(kn_me()['name'] ?? '設定'), 'act' => mb_substr($act, 0, 300))); }

/* ================= ログイン（1人ずつ） ================= */
function kn_roles(): array { return array('admin' => '管理', 'staff' => '担当', 'client' => 'お客様'); }
/** 入った印。置いたフォルダ・人・役割・合言葉のハッシュ・stamp から作り、開くたびに確かめる（同じホストに複数置いても混ざらない・停止や変更ですぐ止まる）。 */
function kn_fp(array $u): string { return hash('sha256', implode("\0", array(KN_HOME, realpath(KN_DATA_DIR) ?: KN_DATA_DIR, $u['id'], $u['role'], $u['client_id'], $u['hash'], $u['stamp']))); }
function kn_me(): ?array
{
    static $me = false, $key = ''; $k = serialize(array($_SESSION['kn_in'] ?? null, $_SESSION['kn_demo_role'] ?? null)); if ($me !== false && $k === $key) return $me; $key = $k;
    if (KN_DEMO) { $r = (string)($_SESSION['kn_demo_role'] ?? 'admin'); if (!isset(kn_roles()[$r])) $r = 'admin'; return $me = array('id' => 0, 'name' => array('admin' => '見本 一子', 'staff' => '見本 二郎', 'client' => '見本 三枝')[$r], 'login' => 'demo', 'role' => $r, 'client_id' => $r === 'client' ? 1 : 0); }
    $s = $_SESSION['kn_in'] ?? null; if (!is_array($s)) return $me = null; $u = kn_get('users', (int)($s['id'] ?? 0));
    if (!$u || (int)$u['active'] !== 1 || !hash_equals(kn_fp($u), (string)($s['fp'] ?? ''))) return $me = null;
    return $me = $u;
}
function kn_role(): string { return (string)(kn_me()['role'] ?? ''); }
function kn_admin(): bool { return kn_role() === 'admin'; }
/** 会社の人（管理・担当）か。 */
function kn_office(): bool { return in_array(kn_role(), array('admin', 'staff'), true); }
/** お客様の人なら自分の会社の番号。会社の人は 0（全部）。入っていない人は -1（何も見えない）。 */
function kn_scope(): int { $m = kn_me(); return $m === null ? (PHP_SAPI === 'cli' || defined('KN_MCP') ? 0 : -1) : ($m['role'] === 'client' ? (int)$m['client_id'] : 0); }
/** 見てよい行だけを返す（ほかのお客様の番号を打たれても出さない）。 */
function kn_own(string $table, int $id): ?array { $r = kn_get($table, $id); $s = kn_scope(); if (!$r || $s < 0) return null; return $s === 0 || (int)$r[$table === 'clients' ? 'id' : 'client_id'] === $s ? $r : null; }
/** SQL に足す、見てよい範囲。 */
function kn_where(string $col = 'client_id'): string { $s = kn_scope(); return $s === 0 ? '1=1' : $col . ' = ' . $s; }
function kn_other_admin(int $id): bool { return kn_count("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1 AND id <> ?", array($id)) > 0; }

/* ================= 画面 ================= */
function kn_head(string $title, string $lang = 'ja', bool $private = true): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin'); header('X-Frame-Options: SAMEORIGIN');
    $robots = !KN_DEMO || !$private;   // 会社の画面と、QRコードから開くページは検索に出さない。デモの入口だけは載せる
    if ($robots) header('X-Robots-Tag: noindex');
    $c = h(KN_BRAND_COLOR);
    echo '<!doctype html><html lang="' . h($lang) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
       . ($robots ? '<meta name="robots" content="noindex">' : '') . '<meta name="color-scheme" content="light only"><meta name="theme-color" content="' . $c . '"><title>' . h($title) . '</title><style>'
       . ':root{--b:' . $c . ';--bd:#0a5a57;--ink:#1b2329;--mut:#55626c;--line:#d3e3e1;--paper:#f3f9f8;--soft:#e0f0ee}'
       . '*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}'
       . 'body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.7;-webkit-text-size-adjust:100%}'
       . 'img{max-width:100%}.wrap{max-width:1140px;margin:0 auto;padding:14px}a{color:var(--bd)}'
       . 'header.top{background:#fff;border-bottom:3px solid var(--b)}header.top .wrap{display:flex;align-items:center;gap:10px;padding:9px 14px;flex-wrap:wrap}'
       . 'a.brand{display:flex;align-items:center;gap:8px;color:var(--ink);text-decoration:none;font-weight:900;font-size:16.5px;min-width:0}a.brand img{width:32px;height:36px;object-fit:contain;flex:0 0 auto}a.brand small{display:block;font-size:11px;font-weight:400;color:var(--mut);line-height:1.2}'
       . 'nav.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-left:auto;align-items:center}nav.tabs a{font-size:13px;padding:5px 11px;border:1px solid var(--line);border-radius:99px;text-decoration:none;color:var(--mut);background:#fff;white-space:nowrap}nav.tabs a.on{border-color:var(--b);color:var(--bd);font-weight:800}'
       . '.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px;margin:12px 0;min-width:0}'
       . 'h1{font-size:21px;margin:2px 0 8px;line-height:1.4;word-break:break-word}h2{font-size:16.5px;margin:0 0 8px}h3{font-size:15px;margin:12px 0 6px}p{margin:0 0 8px}.mut{color:var(--mut);font-size:13.5px}'
       . '.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;background:var(--b);color:#fff;border:0;border-radius:12px;padding:11px 18px;font-size:15px;font-weight:800;cursor:pointer;text-decoration:none;font-family:inherit;-webkit-appearance:none}'
       . '.btn.ghost{background:#fff;color:var(--bd);border:2px solid var(--b)}.btn.gray{background:#fff;color:var(--mut);border:2px solid #ccd7de}.btn.sm{font-size:13px;padding:6px 12px;border-radius:9px;white-space:nowrap}'
       . '.lv{display:inline-block;border-radius:7px;padding:1px 9px;font-size:12.5px;font-weight:900;max-width:100%}.lv.over,.lv.leak,.lv.trouble,.lv.notfixed,.lv.ng{background:#fdeaea;color:#a11d1d;border:1px solid #eab6b6}.lv.near,.lv.draft,.lv.unknown,.lv.hold{background:#fff4d6;color:#7a5200;border:1px solid #ecd08a}.lv.ok,.lv.fixed{background:#e7f5ea;color:#1c5e2c;border:1px solid #addcb7}.lv.gray,.lv.na{background:#eef0f2;color:#4b5563;border:1px solid #d1d5db}'
       . 'input[type=text],input[type=password],input[type=search],input[type=file],select,textarea{width:100%;font-size:16px;font-family:inherit;border:2px solid var(--line);border-radius:11px;padding:9px 12px;background:#fff;color:var(--ink)}textarea{min-height:80px;line-height:1.7}'
       . 'label.f{display:block;font-size:13px;font-weight:800;margin:10px 0 4px}label.c{display:inline-flex;gap:6px;align-items:flex-start;margin:10px 12px 2px 0;font-size:14.5px;font-weight:700}label.c input{margin-top:6px}.req{color:#b42318}'
       . '.fg{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:0 12px}.fg>*{min-width:0}.w1{grid-column:span 6}.w2{grid-column:span 3}.w3{grid-column:span 2}.fg h3.g{grid-column:span 6;border-top:1px dashed var(--line);padding-top:10px;margin:14px 0 0;color:var(--bd)}'
       . '.grid2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px}.grid2>*{min-width:0}.grid4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.grid4>*{min-width:0}'
       . '.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%}table{border-collapse:collapse;width:100%;font-size:13.5px}th,td{border-bottom:1px solid var(--line);padding:7px 9px;text-align:left;vertical-align:top;word-break:break-word}th{background:#e0f0ee;white-space:nowrap;font-size:12.5px}td.n,th.n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}td.d{white-space:nowrap}'
       . 'dl.meta{display:grid;grid-template-columns:max-content minmax(0,1fr);gap:3px 14px;margin:0;font-size:13.5px}dl.meta dt{color:var(--mut)}dl.meta dd{margin:0;word-break:break-word}'
       . '.stat{background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 14px;min-width:0;display:block}.stat b{display:block;font-size:24px;line-height:1.2}.stat span{font-size:12.5px;color:var(--mut)}a.stat{text-decoration:none;color:var(--ink)}.stat b.ng{color:#a11d1d}'
       . '.note{background:#fff8e6;border:1px solid #e9c46a;color:#5e4500;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.info{background:#e6f4f2;border:1px solid #add5d0;color:#0a5a57;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}'
       . '.demo{background:#fff8e6;border:1px solid #e3b440;color:#6b4d00;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.err{background:#fdeaea;border:1px solid #eab6b6;color:#8a2f2f;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}.ok-msg{background:#e7f5ea;border:1px solid #addcb7;color:#1c5e2c;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}'
       . '.bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.bar select{width:auto;max-width:100%}.bar input[type=search]{max-width:320px}li{overflow-wrap:anywhere}'
       . '.photos{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px}.photos figure{margin:0;background:#f3f9f8;border:1px solid var(--line);border-radius:10px;padding:6px}.photos img{width:100%;height:130px;object-fit:cover;border-radius:6px;display:block}.photos figcaption{font-size:12.5px;color:var(--mut);margin-top:4px;word-break:break-all}.photos .pdf{display:flex;align-items:center;justify-content:center;height:130px;background:#fff;border:1px dashed var(--line);border-radius:6px;font-weight:900;color:var(--bd);text-decoration:none}'
       . 'details.box{background:#f8fcfb;border:1px solid var(--line);border-radius:12px;padding:10px 14px;margin:8px 0}'
       . '.nw{white-space:nowrap}.lnk{border:0;background:none;color:var(--mut);text-decoration:underline;font:inherit;cursor:pointer;padding:0}h3.g{color:var(--bd)}'
       . '[hidden]{display:none!important}footer{text-align:center;font-size:12px;color:var(--mut);padding:14px 0 calc(26px + env(safe-area-inset-bottom))}footer a{color:var(--mut)}'
       . '@media(max-width:760px){.grid2{grid-template-columns:minmax(0,1fr)}.grid4{grid-template-columns:repeat(2,minmax(0,1fr))}.w2,.w3{grid-column:span 6}nav.tabs{margin-left:0;width:100%}.scroll-x>table{min-width:680px}.scroll-x>table.stack{min-width:0}.stack,.stack tbody,.stack tr,.stack td{display:block}.stack tr:first-child{display:none}.stack tr{border-bottom:1px solid var(--line);padding:8px 0}.stack td{border:0;padding:3px 0}}'
       . '@media print{header.top,.noprint,footer,.demo,.owner-bar{display:none!important}body{background:#fff;font-size:10.5pt}.card{border:0;padding:0;margin:0 0 10px}.wrap{max-width:none;padding:0}th{background:#eee!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}.scroll-x{overflow:visible}}'
       . '</style></head><body>';
}

function kn_top(string $on = ''): void
{
    $me = $on !== 'login' ? kn_me() : null;
    $tabs = array('' => 'ホーム', 'pages' => '案内のページ', 'repairs' => '受付', 'asks' => '質問の記録', 'stats' => '集計') + (kn_office() ? array('clients' => 'お客様') : array());
    echo '<header class="top"><div class="wrap"><a class="brand" href="' . h(kn_u()) . '"><img src="kannai-mascot.png" width="32" height="36" alt="Kurage"><span>' . KN_NAME . '<small>' . h(KN_ORG_NAME) . ($me ? '・' . h($me['name'] . '（' . kn_roles()[$me['role']] . '）') : '') . '</small></span></a>';
    if ($me) { echo '<nav class="tabs">'; foreach ($tabs as $p => $t) echo '<a class="' . ($p === $on ? 'on' : '') . '" href="' . h(kn_u($p)) . '">' . h($t) . '</a>'; echo '</nav>'; }
    echo '</div></header><div class="wrap">';
    if (KN_DEMO) { echo '<div class="demo bar" style="justify-content:space-between"><span>これはデモです。架空の会社の見本で、あなた専用です（ほかの人には見えません）。2日で消えます。本当の氏名や電話番号は入れないでください。</span><form method="post" class="bar" action="' . h(kn_u('role')) . '">' . kn_csrf(); foreach (kn_roles() as $k => $l) if ($k !== kn_role()) echo '<button class="btn gray sm" name="role" value="' . $k . '">' . h($l) . 'の画面にする</button>'; echo '</form></div>'; }
}
function kn_foot(): void
{
    $me = kn_me();
    echo '<p class="mut noprint" style="margin-top:16px">AI の答えは、登録した資料をもとに作った文です。まちがえることがあります。公開の前に「公開の前の確かめ」で答えを見て、質問の記録もときどき読んでください。</p></div><footer>' . KN_NAME . '　QRコードは株式会社デンソーウェーブの登録商標です';
    if (kn_admin()) echo '　<a href="' . h(kn_u('users')) . '">使う人</a>　<a href="' . h(kn_u('settings')) . '">設定の確かめ</a>';
    if (!KN_DEMO && $me) echo '　<a href="' . h(kn_u('password')) . '">自分の合言葉</a>　<form method="post" action="' . h(kn_u('logout')) . '" style="display:inline">' . kn_csrf() . '<button class="lnk">ログアウト</button></form>';
    if (KN_DEMO) echo '<p style="margin:6px 0">これはデモです。<a href="./#ref=kannai-demo-foot">製品の説明を見る</a></p>';
    echo '</footer></body></html>';
}
function kn_404(string $why = '見つかりません', int $code = 404): void { http_response_code($code); kn_head($why . '｜' . KN_NAME); kn_top('x'); echo '<div class="card"><h1>' . h($why) . '</h1><a class="btn" href="' . h(kn_u()) . '">はじめの画面へ</a></div>'; kn_foot(); }
function kn_begin(string $title, string $tab, string $btn = '', string $err = ''): void { kn_head($title . '｜' . KN_NAME); kn_top($tab); echo kn_msgs(kn_flash(), $err) . kn_h1($title, $btn); }
/** 送られた値を欄の決まりで読む。戻り値は [値, エラー]。読めない値は、黙って空にしない。 */
function kn_read(array $spec, array $src): array
{
    $v = array(); $err = '';
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text'; $in = $src[$k] ?? ''; $in = is_scalar($in) ? (string)$in : ''; $e = '';
        if ($t === 'check') { $v[$k] = $in !== '' && $in !== '0' ? 1 : 0; continue; }
        $raw = trim(str_replace("\r\n", "\n", mb_scrub($in, 'UTF-8'))); $max = $f['max'] ?? ($t === 'textarea' ? 4000 : 200);
        if (!empty($f['req']) && $raw === '') $e = $f['l'] . ($t === 'select' ? 'を選んでください。' : 'を入れてください。');
        elseif ($t === 'int') { $x = mb_convert_kana($raw, 'as', 'UTF-8'); if (!preg_match('/^\d{1,6}$/', $x)) $e = $f['l'] . 'は、数字で入れてください。'; $raw = $x; }
        elseif ($t === 'mail' && $raw !== '' && !kn_mail_ok($raw)) $e = $f['l'] . 'のメールアドレスを確かめてください（1つだけ入れられます）。';
        elseif ($t === 'select' && !array_key_exists($raw, $f['o'])) $e = $f['l'] . 'の値が選ぶ欄にありません。';
        elseif (mb_strlen($raw) > $max) $e = $f['l'] . 'は ' . number_format($max) . ' 字までです（いま ' . number_format(mb_strlen($raw)) . ' 字）。';
        if ($e !== '' && $err === '') $err = $e;
        $v[$k] = $raw;
    }
    return array($v, $err);
}
function kn_mail_ok(string $m): bool { return strlen($m) <= 200 && !preg_match('/[\r\n,;<>\s]/', $m) && filter_var($m, FILTER_VALIDATE_EMAIL) !== false; }
/** 登録と直しの共通の形。 */
function kn_edit_form(string $title, array $spec, array $v, string $err, string $tab, string $lead = '', string $extra = '', string $del = ''): void
{
    kn_head($title . '｜' . KN_NAME); kn_top($tab);
    echo '<div class="card"><h1>' . h($title) . '</h1>' . ($lead !== '' ? '<p class="mut">' . h($lead) . '</p>' : '') . kn_msgs(kn_flash(), $err) . '<form method="post" enctype="multipart/form-data" id="ef">' . kn_csrf() . kn_fields($spec, $v) . $extra . '<p style="margin-top:14px"><button class="btn" name="save" value="1">保存する</button></p></form>'
       . ($del !== '' ? '<form method="post" onsubmit="return confirm(\'消します。元に戻せません。よろしいですか？\')">' . kn_csrf() . '<button class="btn gray sm" name="del" value="1">' . h($del) . '</button></form>' : '') . '</div>';
    kn_foot();
}
/* ----- 写真 ----- */
function kn_files(string $owner, int $id): array { return kn_all('SELECT * FROM files WHERE owner = ? AND owner_id = ? ORDER BY id', array($owner, $id)); }
/** 送られた写真を置く。JPEG に書き直すので、撮影の場所（GPS）などは落ちる。戻り値はエラーの言葉（'' なら置けたか、送られていない）。 */
function kn_save_photo(string $owner, int $id, int $client, array $f): string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return ''; if ($f['error'] !== UPLOAD_ERR_OK) return '写真を受け取れませんでした（大きすぎる可能性があります）。';
    if ($f['size'] > KN_FILE_MAX_MB * 1048576) return '写真は1枚 ' . KN_FILE_MAX_MB . 'MB までです。';
    $head = (string)file_get_contents($f['tmp_name'], false, null, 0, 8); $mime = str_starts_with($head, "\xFF\xD8\xFF") ? 'image/jpeg' : ($head === "\x89PNG\r\n\x1A\n" ? 'image/png' : ''); if ($mime === '') return '写真は JPEG か PNG を選んでください。';
    $dir = kn_dir() . '/files'; if (!is_dir($dir)) mkdir($dir, 0700, true); $name = bin2hex(random_bytes(12)) . '.jpg'; $e = kn_photo_write($f['tmp_name'], $mime, $dir . '/' . $name); if ($e !== '') return $e;
    kn_insert('files', array('owner' => $owner, 'owner_id' => $id, 'client_id' => $client, 'path' => $name)); return '';
}
/** 1つの欄で何枚も送られた写真を、1枚ずつの形にする。 */
function kn_upload_list(string $k): array { $f = $_FILES[$k] ?? null; if (!is_array($f)) return array(); if (!is_array($f['name'])) return array($f); $o = array(); foreach (array_keys($f['name']) as $i) if ($f['error'][$i] !== UPLOAD_ERR_NO_FILE) $o[] = array('error' => $f['error'][$i], 'size' => $f['size'][$i], 'tmp_name' => $f['tmp_name'][$i]); return $o; }
function kn_drop_files(string $where, array $a): void { foreach (kn_all('SELECT * FROM files WHERE ' . $where, $a) as $f) @unlink(kn_dir() . '/files/' . basename((string)$f['path'])); kn_exec('DELETE FROM files WHERE ' . $where, $a); }
function kn_send_file(array $f): void { $p = kn_dir() . '/files/' . basename((string)$f['path']); if (!is_file($p)) { http_response_code(404); return; } header('Content-Type: image/jpeg'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=600'); header('Content-Length: ' . filesize($p)); readfile($p); }
