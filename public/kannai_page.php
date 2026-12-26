<?php
/**
 * Kurage AI案内 — QRコードから開くページ（質問・修理の受付・進みの確認）。ログインは要らない。
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);

/** ページを開いた印。質問を送るときに要る（よそから直接たたかれるのを減らす）。12時間で切れる。 */
function kn_ticket(string $code, ?string $sid = null): string { $sid ??= bin2hex(random_bytes(8)); $t = (string)time(); return $sid . '.' . $t . '.' . substr(hash_hmac('sha256', $code . '|' . $sid . '|' . $t, kn_secret()), 0, 32); }
function kn_ticket_sid(string $code, string $x): string { $a = explode('.', $x); if (count($a) !== 3 || !ctype_xdigit($a[0]) || !ctype_digit($a[1]) || (int)$a[1] < time() - 43200) return ''; return hash_equals(substr(hash_hmac('sha256', $code . '|' . $a[0] . '|' . $a[1], kn_secret()), 0, 32), $a[2]) ? $a[0] : ''; }
function kn_secret(): string { $s = kn_set('secret'); if ($s !== '') return $s; kn_exec('INSERT OR IGNORE INTO settings (k, v) VALUES (?, ?)', array('secret', bin2hex(random_bytes(24)))); return kn_set('secret'); }
function kn_ui_lang(): string { $l = kn_get_s('lang'); if (isset(KN_LANGS[$l])) return $l; foreach (explode(',', strtolower((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''))) as $x) { $x = substr(trim($x), 0, 2); if (isset(KN_LANGS[$x])) return $x; } return 'ja'; }

function kn_public_head(string $title, string $lang): void
{
    kn_head($title, $lang); echo '<style>body{background:#eef6f5}.wrap{max-width:680px}.pt{display:flex;gap:14px;align-items:center}.pt img{width:92px;height:92px;object-fit:cover;border-radius:14px;flex:0 0 auto}.pt h1{margin:0 0 2px}.ln{display:flex;gap:6px;flex-wrap:wrap;margin:0 0 8px}.ln a{font-size:13px;padding:6px 12px;border:1px solid var(--line);border-radius:99px;background:#fff;text-decoration:none;color:var(--mut)}.ln a.on{background:var(--b);color:#fff;border-color:var(--b);font-weight:800}'
        . '#log{display:flex;flex-direction:column;gap:10px;margin:10px 0}.m{max-width:92%;border-radius:16px;padding:10px 14px;font-size:15.5px;overflow-wrap:anywhere;white-space:pre-wrap}.m.q{align-self:flex-end;background:var(--b);color:#fff;border-bottom-right-radius:4px}.m.a{align-self:flex-start;background:#fff;border:1px solid var(--line);border-bottom-left-radius:4px}.m.stop{background:#fdeaea;border:2px solid #c03b3b;color:#7d1717;font-weight:800}.m.unknown,.m.limit,.m.error{background:#fff8e6;border-color:#e9c46a}.sr{white-space:normal;font-size:12.5px;color:var(--mut);margin-top:8px;border-top:1px dashed var(--line);padding-top:6px;font-weight:400}.sr blockquote{margin:4px 0;padding:4px 10px;border-left:4px solid var(--b);color:var(--ink);background:#f3f9f8}.sr summary{cursor:pointer;color:var(--bd)}.sr pre{white-space:pre-wrap;font:inherit;max-height:260px;overflow:auto;background:#f8fcfb;border:1px solid var(--line);border-radius:8px;padding:8px;margin:6px 0}.fb button{border:1px solid var(--line);background:#fff;border-radius:99px;font-size:12.5px;padding:6px 12px;margin:6px 6px 0 0;color:var(--mut);cursor:pointer;font-family:inherit}'
        . '.ex{display:flex;gap:6px;flex-wrap:wrap}.ex button{border:1px solid var(--b);background:#fff;color:var(--bd);border-radius:99px;padding:8px 13px;font-size:14px;cursor:pointer;font-family:inherit;text-align:left}.askf{display:flex;gap:8px;align-items:flex-end;margin-top:10px}.askf textarea{min-height:52px;height:52px;flex:1}.askf .btn{min-height:52px;white-space:nowrap}.desk{border:2px solid var(--b)}.desk .tel{font-size:22px;font-weight:900;display:inline-block;margin:2px 0}.desk .bar .btn{flex:1 1 200px}</style>';
}
function kn_public_window(array $page, array $c, string $lang): string
{
    $tel = $c['tel'] !== '' ? $c['tel'] : KN_ORG_TEL; $o = '<div class="card desk" id="desk"><h2>' . h(kn_t('desk', $lang)) . '</h2><p><b>' . h($c['name']) . '</b></p>';
    if ($tel !== '') $o .= '<p>' . h(kn_t('tel', $lang)) . ' <a class="tel" href="tel:' . h(preg_replace('/[^\d+]/', '', mb_convert_kana($tel, 'as', 'UTF-8'))) . '">' . h($tel) . '</a></p>'; if ($c['hours'] !== '') $o .= '<p>' . h(kn_t('hours', $lang)) . '：' . h($c['hours']) . '</p>'; if ($c['note'] !== '') $o .= '<p class="mut">' . nl2br(h($c['note'])) . '</p>';
    $l = fn(string $k) => h(kn_self() . '?' . http_build_query(array('q' => $page['code'], 'f' => $k, 'lang' => $lang))); return $o . '<div class="bar">' . ((int)$page['repair'] ? '<a class="btn" href="' . $l('repair') . '">' . h(kn_t('repair', $lang)) . '</a>' : '') . '<a class="btn ghost" href="' . $l('ask') . '">' . h(kn_t('askdesk', $lang)) . '</a></div></div>';
}
function kn_public_foot(string $lang): void { echo '<p class="mut" style="margin-top:14px">' . h(kn_t('lead', $lang)) . ' ' . h(kn_t('priv', $lang)) . '</p></div><footer>' . h(KN_ORG_NAME) . '　' . KN_NAME . (KN_DEMO ? '<p style="margin:6px 0">これはデモです。架空の会社の見本で、本当の氏名や電話番号は入れないでください。<a href="./#ref=kannai-demo-page">製品の説明を見る</a>　<a href="kannai.php">会社の画面を見る</a></p>' : '') . '</footer></body></html>'; }
function kn_public_closed(string $lang, int $code = 404): void { http_response_code($code); kn_public_head(kn_t('closed', $lang), $lang); echo '<div class="wrap"><div class="card"><h1>' . h(kn_t('closed', $lang)) . '</h1></div>'; kn_public_foot($lang); }

function kn_public(): void
{
    $lang = kn_ui_lang(); $code = kn_get_s('q'); $page = preg_match('/^[a-z0-9]{8,24}$/', $code) ? kn_one('SELECT * FROM pages WHERE code = ?', array($code)) : null;
    $preview = false; if ($page && $page['state'] !== 'open') { kn_session_start(); $preview = $page['state'] === 'draft' && kn_own('pages', (int)$page['id']) !== null; if (!$preview) { kn_public_closed($lang); return; } } if (!$page) { kn_public_closed($lang); return; }
    $c = kn_get('clients', (int)$page['client_id']); kn_sweep();
    if (kn_get_s('img') === '1') { $f = kn_files('page', (int)$page['id']); if ($f) kn_send_file($f[0]); else http_response_code(404); return; }
    $api = kn_get_s('api'); if ($api !== '') { kn_public_api($api, $page, $lang); return; }
    if (in_array(kn_get_s('f'), array('repair', 'ask'), true)) { kn_public_form($page, $c, $lang, kn_get_s('f')); return; }
    kn_public_head($page['name'] . '｜' . kn_t('ai', $lang), $lang); echo '<div class="wrap">'; if ($preview) echo '<div class="note">準備中のページです。会社の人にだけ見えています。</div>';
    echo '<nav class="ln" aria-label="Language">'; foreach (KN_LANGS as $k => $n) echo '<a lang="' . $k . '" class="' . ($k === $lang ? 'on' : '') . '" href="' . h(kn_self() . '?' . http_build_query(array('q' => $code, 'lang' => $k))) . '">' . h($n) . '</a>'; echo '</nav>';
    echo '<div class="card"><div class="pt">' . (kn_files('page', (int)$page['id']) ? '<img src="' . h(kn_self() . '?q=' . $code . '&img=1') . '" alt="">' : '<img src="kannai-mascot.png" alt="" style="object-fit:contain">') . '<div><h1>' . h($page['name']) . '</h1><p class="mut">' . h(trim($page['maker'] . ' ' . $page['model'])) . '</p><b style="color:var(--bd)">' . h(kn_t('ai', $lang)) . '</b></div></div>' . ($page['intro'] !== '' && $lang === 'ja' ? '<p style="margin-top:8px">' . nl2br(h($page['intro'])) . '</p>' : '') . '<p class="mut" style="margin-top:8px">' . h(kn_t('lead', $lang)) . '</p></div>';
    $ex = array_slice(preg_split('/\n+/u', trim((string)$page['examples']), -1, PREG_SPLIT_NO_EMPTY) ?: array(), 0, 6); echo '<div id="log" aria-live="polite"></div>'; if ($ex && $lang === 'ja') { echo '<div class="ex" id="ex">'; foreach ($ex as $x) echo '<button type="button">' . h($x) . '</button>'; echo '</div>'; }
    echo '<form class="askf" id="af"><textarea id="qt" maxlength="' . KN_INPUT_MAX . '" placeholder="' . h(kn_t('ph', $lang)) . '" aria-label="' . h(kn_t('ph', $lang)) . '"></textarea><button class="btn" id="ab">' . h(kn_t('send', $lang)) . '</button></form><p class="mut">' . h(kn_t('priv', $lang)) . '</p>' . kn_public_window($page, $c, $lang);
    $w = array(); foreach (array('wait', 'src', 'srcfull', 'good', 'bad', 'thanks', 'error', 'repair', 'askdesk') as $k) $w[$k] = kn_t($k, $lang); $base = kn_self() . '?q=' . $code;
    echo '<script>(function(){var T=' . json_encode($w, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ',B=' . json_encode($base, JSON_HEX_TAG | JSON_HEX_AMP) . ',L=' . json_encode($lang) . ',K=' . json_encode(kn_ticket($code)) . ',R=' . (int)$page['repair'] . ';' . <<<'JS'
var log=document.getElementById("log"),f=document.getElementById("af"),t=document.getElementById("qt"),b=document.getElementById("ab"),busy=false;
function el(n,c,x){var e=document.createElement(n);if(c)e.className=c;if(x!==undefined)e.textContent=x;return e}
function add(c,x){var e=el("div","m "+c,x);log.appendChild(e);e.scrollIntoView({block:"nearest",behavior:"smooth"});return e}
function link(q,kind){var a=el("a","btn sm",kind==="repair"?T.repair:T.askdesk);a.href=B+"&f="+kind+"&lang="+L+"&s="+encodeURIComponent(q);a.style.marginTop="8px";return a}
function ask(q){q=q.trim();if(!q||busy)return;busy=true;b.disabled=true;add("q",q);t.value="";var w=add("a",T.wait);
 fetch(B+"&api=ask&lang="+L,{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({q:q,k:K})}).then(function(r){return r.json()}).then(function(j){
  if(!j.ok){w.className="m a error";w.textContent=j.error||T.error;return}
  w.className="m a "+j.state;w.textContent=j.a;w.dataset.state=j.state;
  if(j.src&&j.src.length){var s=el("div","sr");s.appendChild(el("b","",T.src));if(j.quote)s.appendChild(el("blockquote","",j.quote));j.src.forEach(function(d){if(d.body){var dt=el("details");dt.appendChild(el("summary","",d.title+" — "+T.srcfull));dt.appendChild(el("pre","",d.body));s.appendChild(dt)}else s.appendChild(el("div","",d.title))});w.appendChild(s)}
  if(j.state!=="answer"){var d=el("div");d.appendChild(link(q,R&&j.state==="stop"?"repair":"ask"));w.appendChild(d)}
  else if(j.id){var g=el("div","fb");[["good",1],["bad",-1]].forEach(function(x){var u=el("button","",T[x[0]]);u.type="button";u.onclick=function(){fetch(B+"&api=good",{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({id:j.id,v:x[1],k:K})});g.textContent=T.thanks};g.appendChild(u)});w.appendChild(g)}
 }).catch(function(){w.className="m a error";w.textContent=T.error}).finally(function(){busy=false;b.disabled=false;w.scrollIntoView({block:"nearest",behavior:"smooth"})})}
f.addEventListener("submit",function(e){e.preventDefault();ask(t.value)});t.addEventListener("keydown",function(e){if(e.key==="Enter"&&!e.shiftKey&&!e.isComposing&&e.keyCode!==229){e.preventDefault();ask(t.value)}});
var x=document.getElementById("ex");if(x)x.addEventListener("click",function(e){if(e.target.tagName==="BUTTON")ask(e.target.textContent)});
JS . '})()</script>'; kn_public_foot($lang);
}
function kn_public_api(string $api, array $page, string $lang): void
{
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex'); $out = function (int $c, array $j) { http_response_code($c); echo json_encode($j, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); };
    if (!kn_post()) { $out(405, array('ok' => 0, 'error' => 'POST')); return; } $j = json_decode((string)file_get_contents('php://input', false, null, 0, 20000), true); $sid = is_array($j) && is_string($j['k'] ?? null) ? kn_ticket_sid($page['code'], $j['k']) : ''; if ($sid === '') { $out(400, array('ok' => 0, 'error' => kn_t('error', $lang))); return; }
    if ($api === 'good') { $v = (int)($j['v'] ?? 0); if (abs($v) === 1) kn_exec('UPDATE asks SET good = ? WHERE id = ? AND page_id = ? AND sid = ?', array($v, (int)($j['id'] ?? 0), (int)$page['id'], $sid)); $out(200, array('ok' => 1)); return; }
    $q = is_string($j['q'] ?? null) ? trim(mb_scrub($j['q'], 'UTF-8')) : ''; if ($api !== 'ask' || $q === '' || mb_strlen($q) > KN_INPUT_MAX) { $out(400, array('ok' => 0, 'error' => kn_t('ph', $lang) . '（' . KN_INPUT_MAX . '）')); return; }
    try { $r = kn_answer($page, $q, $lang, $sid); } catch (Throwable $e) { error_log('kannai: ' . $e->getMessage()); $out(500, array('ok' => 0, 'error' => kn_t('error', $lang))); return; }
    $out(200, array('ok' => 1, 'state' => $r['state'], 'a' => $r['a'], 'lang' => $r['lang'], 'quote' => $r['quote'], 'src' => array_map(fn($s) => array('title' => $s['title'], 'body' => $s['body']), $r['src']), 'id' => $r['id']));
}
function kn_public_form(array $page, array $c, string $lang, string $kind): void
{
    if ($kind === 'repair' && !(int)$page['repair']) $kind = 'ask'; $err = ''; $v = array('symptom' => mb_substr(kn_get_s('s'), 0, KN_INPUT_MAX), 'once' => bin2hex(random_bytes(12)), 'k' => kn_ticket($page['code'])); $warn = '';
    if (kn_post()) {
        if (!$_POST) $err = kn_t('error', $lang); else { foreach (array('name', 'tel', 'mail', 'place', 'symptom', 'since', 'once', 'stopped', 'agree') as $k) $v[$k] = kn_post_s($k, 1500);
            if (kn_ticket_sid($page['code'], kn_post_s('k')) === '') $err = kn_t('error', $lang); else { list($r, $err) = kn_receive($page, $_POST, kn_upload_list('ph'), $lang); if ($r) { header('Location: ' . kn_self() . '?' . http_build_query(array('r' => $r['token'], 'lang' => $lang)), true, 303); return; } } }
        if ($err !== '') http_response_code(422);
    }
    $d = kn_danger((string)$v['symptom'], $page['care']); if ($d === 'hazard' || $d === 'health') $warn = kn_t($d, $lang);
    $x = fn(string $k, string $t = 'text', bool $req = false) => '<label class="f" for="i_' . $k . '">' . h(kn_t($k, $lang)) . ($req ? ' <span class="req">*</span>' : '') . '</label><input type="text" id="i_' . $k . '" name="' . $k . '"' . ($t !== 'text' ? ' inputmode="' . $t . '"' : '') . ' value="' . h($v[$k] ?? '') . '" maxlength="200">';
    $ti = kn_t($kind === 'repair' ? 'repair' : 'askdesk', $lang); kn_public_head($ti . '｜' . $page['name'], $lang); echo '<div class="wrap"><div class="card"><h1>' . h($ti) . '</h1><p><b>' . h($page['name']) . '</b> <span class="mut">' . h(trim($page['maker'] . ' ' . $page['model'])) . '</span></p>' . ($warn !== '' ? '<div class="err" style="font-weight:800">' . nl2br(h($warn)) . '</div>' : '') . ($err !== '' ? '<div class="err">' . h($err) . '</div>' : '')
        . '<form method="post" enctype="multipart/form-data" id="rf"><input type="hidden" name="once" value="' . h($v['once']) . '"><input type="hidden" name="kind" value="' . h($kind) . '"><input type="hidden" name="k" value="' . h(kn_ticket($page['code'])) . '"><label class="f" for="i_symptom">' . h(kn_t($kind === 'repair' ? 'symptom' : 'question', $lang)) . ' <span class="req">*</span></label><textarea id="i_symptom" name="symptom" maxlength="1500">' . h($v['symptom']) . '</textarea>'
        . ($kind === 'repair' ? $x('since') . '<label class="c"><input type="checkbox" name="stopped" value="1"' . (!empty($v['stopped']) ? ' checked' : '') . '> <span>' . h(kn_t('stopped', $lang)) . '</span></label>' . $x('place') : '') . $x('name', 'text', true) . $x('tel', 'tel') . $x('mail', 'email') . '<label class="f" for="ph">' . h(kn_t('photo', $lang)) . '</label><input type="file" id="ph" name="ph[]" accept="image/jpeg,image/png" multiple>'
        . '<label class="c"><input type="checkbox" name="agree" value="1"' . (!empty($v['agree']) ? ' checked' : '') . '> <span>' . h(kn_t('agree', $lang)) . '（' . h($c['name']) . '・' . h(KN_ORG_NAME) . '）<span class="req">*</span></span></label><p style="margin-top:14px"><button class="btn" id="go">' . h(kn_t('submit', $lang)) . '</button> <a class="btn gray" href="' . h(kn_self() . '?' . http_build_query(array('q' => $page['code'], 'lang' => $lang))) . '">' . h(kn_t('back', $lang)) . '</a></p></form></div>'
        . '<script>(function(){var f=document.getElementById("rf"),i=document.getElementById("ph");f.addEventListener("submit",function(e){if(f.dataset.s){e.preventDefault();return}f.dataset.s=1});addEventListener("pageshow",function(){delete f.dataset.s});i.addEventListener("change",function(){var n=[].slice.call(i.files,0,3);Promise.all(n.map(function(x){return new Promise(function(ok){var m=new Image();m.onload=function(){var k=Math.min(1,1600/Math.max(m.width,m.height)),c=document.createElement("canvas");c.width=m.width*k;c.height=m.height*k;c.getContext("2d").drawImage(m,0,0,c.width,c.height);c.toBlob(function(b){ok(new File([b],"p.jpg",{type:"image/jpeg"}))},"image/jpeg",.85)};m.onerror=function(){ok(x)};m.src=URL.createObjectURL(x)})})).then(function(a){try{var d=new DataTransfer();a.forEach(function(x){d.items.add(x)});i.files=d.files}catch(e){}})})})()</script>'; kn_public_foot($lang);
}
/** 頼んだ人が、進みを見るページ（URL の文字を知っている人だけ）。名前や電話は出さない。 */
function kn_public_status(): void
{
    $lang = kn_ui_lang(); $t = kn_get_s('r'); $r = preg_match('/^[a-f0-9]{32}$/', $t) ? kn_one('SELECT * FROM repairs WHERE token = ?', array($t)) : null; if (!$r) { kn_public_closed($lang); return; } $p = kn_get('pages', (int)$r['page_id']); $c = kn_get('clients', (int)$r['client_id']);
    kn_public_head(kn_t('no', $lang) . ' ' . $r['no'], $lang); echo '<div class="wrap"><div class="card"><h1>' . h(kn_t('s_' . $r['state'], $lang)) . '</h1><p>' . h(kn_t('no', $lang)) . ' <b style="font-size:22px" id="rno">' . h($r['no']) . '</b></p><p>' . h($p['name']) . '<br><span class="mut">' . h(substr((string)$r['created_at'], 0, 16)) . '</span></p>' . ($r['state'] === 'visit' && $r['visit_on'] !== '' ? '<p><b>' . h($r['visit_on']) . '</b></p>' : '');
    foreach (kn_all('SELECT * FROM rlogs WHERE repair_id = ? AND pub = 1 ORDER BY id', array((int)$r['id'])) as $l) echo '<div class="info">' . h(substr((string)$l['created_at'], 0, 16)) . '<br>' . nl2br(h($l['act'])) . '</div>'; $d = kn_danger((string)$r['symptom'], $p['care']);
    echo ($d === 'hazard' || $d === 'health' ? '<div class="err" style="font-weight:800">' . nl2br(h(kn_t($d, $lang))) . '</div>' : '') . '<p class="mut">' . h(kn_t('keep', $lang)) . '</p></div>' . kn_public_window($p, $c, $lang) . '<p><a href="' . h(kn_self() . '?' . http_build_query(array('q' => $p['code'], 'lang' => $lang))) . '">' . h(kn_t('back', $lang)) . '</a></p>'; kn_public_foot($lang);
}
