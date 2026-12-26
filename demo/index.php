<?php
// デモのトップ：Kurage AI案内 の説明。会社の画面は kannai.php、QRコードから開くページは kannai.php?q=…
$url = 'https://proto.exbridge.jp/kannai/';
$kapp = '2eeb4bc6f9e1db2e';   // Kurage App Store の商品の番号
$title = 'QRコードを読むとAIが答える 取扱説明書・商品ラベルと修理受付のシステム（Kurage AI案内）';
$desc = '機械や商品に貼ったQRコードを読むと、登録した取扱説明書や商品の資料をもとにAIが答えるシステムのデモです。元にした資料を示し、資料に無いことは「分からない」と答えて人の窓口へ。写真つきの修理受付、質問の記録、QRコードの印刷まで。日本語・英語・中国語・韓国語。';
$share = '【Kurage AI案内】機械や商品のQRコードを読むと、説明書をもとにAIが答え、分からないことは人の窓口へ。修理の受付までつながるシステムのデモです。';
$pages = array(array('demwasher2', '業務用食器洗浄機', '「E1と出ました」「毎日の掃除のしかたは」と聞いてみてください。「焦げ臭い」と聞くと、使うのを止める案内が出ます。', '修理の会社'), array('demicemach2', '製氷機', '「清掃の表示が消えません」と聞いてみてください。修理の受付も試せます。', '修理の会社'), array('demcoffee2', 'ドリップバッグの珈琲', '「アイスコーヒーにできますか」「Does it contain milk?」と聞いてみてください。', 'ラベルの印刷会社'), array('demcookie2', 'クッキー', '「小麦は入っていますか」「含有鸡蛋吗？」と聞いてみてください。', 'ラベルの印刷会社'));
$faq = array(
    array('AI は、まちがえませんか？', 'まちがえることがあります。そのため、答えの下に元にした資料を出します。答えの中の数字・URL・メールアドレスが資料に無いときは、答えを出さずに窓口を案内します。公開の前に、聞かれそうな質問をまとめて流して、答えを見る画面もあります。それでも、大事なことは窓口で確かめる作りにしてください。'),
    array('資料に無いことを聞かれたら、どうなりますか？', '「分かりません」と答え、電話番号・受付の時間・質問を送るボタンを出します。その質問は会社の画面に残るので、資料を足すと、次から答えられます。'),
    array('修理のやり方も答えますか？', '答えません。機械のページでは、分解・修理・部品の交換、動いている機械に手を入れること、高い所での作業のやり方は、資料に書いてあっても案内しません。焦げたにおい・煙・火・ガス・感電などの言葉があるときは、AI に聞く前に、使うのを止めて窓口へ連絡する文を出します。ただし、言葉で見分けるので、すべての危険を見つけられるわけではありません。'),
    array('何か国語で答えられますか？', '日本語・英語・中国語（簡体字）・韓国語の4つで試験をしています。試験で見たのは、聞いたことに合う答えかどうかと数字です。文の自然さは、その言葉を話す人の確認を受けていません。ほかの言語は確かめていません。'),
    array('AI の料金は、どれくらいかかりますか？', '使う AI の会社と、資料の長さと、質問の回数で変わります。1日の回数の上限と、1人あたりの上限を決めておけるので、急に膨らむのを抑えられます。上限に達したときは、AI は休み、窓口だけを案内します。'),
    array('PDF の取扱説明書を、そのまま使えますか？', '文字の入った PDF なら、登録の画面で文字を取り出せます。紙を写しただけの PDF からは取り出せないので、文を打って入れます。表は並びがくずれることがあるので、数字を見比べてから保存してください。'),
    array('お客様の会社ごとに分けられますか？', '分けられます。ラベルの注文主や機械の持ち主ごとに、ページ・資料・質問・受付・1日の上限を分けて持ちます。お客様の人には、自分の会社の分だけが見えます。'),
    array('専用のアプリが要りますか？', '要りません。スマホのカメラで QRコードを読み、開いたページで聞きます。電波の無い所では使えません。'),
);
$ld = array('@context' => 'https://schema.org', '@graph' => array(
    array('@type' => 'WebPage', 'name' => $title, 'url' => $url, 'description' => $desc, 'inLanguage' => 'ja'),
    array('@type' => 'SoftwareApplication', 'name' => 'Kurage AI案内', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web（PHP）', 'url' => $url, 'image' => $url . 'kannai-ogp.png', 'description' => $desc, 'publisher' => array('@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/')),
    array('@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => array('@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $q[1])), $faq)),
    array('@type' => 'BreadcrumbList', 'itemListElement' => array(array('@type' => 'ListItem', 'position' => 1, 'name' => 'デモ一覧', 'item' => 'https://proto.exbridge.jp/'), array('@type' => 'ListItem', 'position' => 2, 'name' => 'Kurage AI案内', 'item' => $url))),
));
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?><!doctype html>
<html lang="ja"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="canonical" href="<?= e($url) ?>">
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="color-scheme" content="light only">
<meta property="og:type" content="website"><meta property="og:site_name" content="株式会社エクスブリッジ">
<meta property="og:title" content="<?= e($title) ?>"><meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= e($url) ?>"><meta property="og:image" content="<?= e($url) ?>kannai-ogp.png"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="<?= e($url) ?>kannai-ogp.png">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<style>
:root{--b:#0b7a75;--bd:#0a5a57;--ink:#1b2329;--mut:#55626c;--line:#d3e3e1;--paper:#f3f9f8}
*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}
body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",sans-serif;line-height:1.8}
img{max-width:100%;height:auto}a{color:var(--bd)}
.wrap{width:min(1060px,calc(100% - 32px));margin:0 auto}
header{background:#fff;border-bottom:1px solid var(--line)}
header .wrap{display:flex;align-items:center;gap:10px;padding:12px 0}
header a.brand{display:flex;align-items:center;gap:9px;color:var(--ink);text-decoration:none;font-weight:900}
.brand-mark{width:32px;height:32px;object-fit:contain}
.hero{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,.8fr);gap:28px;align-items:center;padding:36px 0 18px}
.hero>*{min-width:0}
.eyebrow{display:inline-block;background:#e0f0ee;color:var(--bd);border-radius:99px;padding:4px 12px;font-size:12.5px;font-weight:900}
h1{font-size:clamp(25px,5.4vw,40px);line-height:1.35;margin:12px 0}
.lead{color:var(--mut);font-size:16.5px;margin:0 0 14px}
.mascot{width:240px;height:auto;object-fit:contain;justify-self:center}
.btns{display:flex;gap:10px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;gap:6px;background:var(--b);color:#fff;font-weight:900;text-decoration:none;padding:13px 24px;border-radius:999px;border:0;font-size:16px;font-family:inherit;cursor:pointer}
.btn.ghost{background:#fff;color:var(--bd);border:1.5px solid var(--b)}
.pshare{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 18px}
.pshare .btn{padding:7px 15px;font-size:13.5px;background:#fff;color:var(--ink);border:1.5px solid #add5d0}
.pshare .btn.xb{background:#1b2329;color:#fff;border-color:#1b2329}.pshare .ok{font-size:13px;color:var(--bd);font-weight:800}
.hint{font-size:13px;color:var(--mut);margin-top:8px}
section{padding:22px 0}
h2{font-size:23px;margin:0 0 12px}
h3{font-size:17px;margin:0 0 6px}
.grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px 20px;box-shadow:0 1px 2px rgba(20,40,25,.04);min-width:0}
.card p{margin:0;font-size:15px;color:#2c373f}
.tag{display:inline-block;font-size:12px;font-weight:900;color:var(--bd);background:#e0f0ee;border-radius:99px;padding:2px 10px;margin-bottom:8px}
.rule{border-left:6px solid var(--b)}
.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch}
table{border-collapse:collapse;width:100%;font-size:14.5px;background:#fff}th,td{border:1px solid var(--line);padding:8px 10px;text-align:left;vertical-align:top}th{background:#e3f1f4}
.steps{counter-reset:s;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.steps .card::before{counter-increment:s;content:counter(s);display:inline-flex;width:30px;height:30px;border-radius:50%;background:var(--b);color:#fff;font-weight:900;align-items:center;justify-content:center;margin-bottom:8px}
details{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 16px;margin:0 0 10px}
summary{font-weight:800;cursor:pointer}details p{margin:8px 0 0;color:#2c373f}
footer{padding:26px 0 36px;text-align:center;font-size:13px;color:var(--mut)}footer a{color:var(--mut)}
@media(max-width:820px){.hero,.grid3,.grid2,.steps{grid-template-columns:minmax(0,1fr)}.mascot{width:150px}}.qrs{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px}.qrs .card{text-align:center}.qrs svg{width:100%;max-width:170px;height:auto}.qrs .btn{padding:9px 16px;font-size:14px;margin-top:10px}@media(max-width:820px){.qrs{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:480px){.qrs{grid-template-columns:minmax(0,1fr)}}</style><?php if (($_SERVER['HTTP_HOST'] ?? '') === 'proto.exbridge.jp'): ?><script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script><?php endif; ?></head><body>
<header><div class="wrap"><a class="brand" href="./"><img class="brand-mark" src="https://exbridge.jp/images/logo-mark-128.png" width="32" height="32" alt="株式会社エクスブリッジ">Kurage AI案内</a></div></header>
<main class="wrap">
<div class="hero">
  <div>
    <span class="eyebrow">修理の会社・ラベルの印刷会社・メーカーの方へ</span>
    <h1>QRコードを読むと、説明書をもとに AI が答える。</h1>
    <p class="lead">機械や商品に貼った QRコードから、使い方・表示の意味・原材料を聞けます。答えの下に、元にした資料が出ます。資料に無いことは「分からない」と答えて、人の窓口と修理の受付へつなぎます。</p>
    <div class="pshare">
      <a class="btn xb" target="_blank" rel="noopener" href="https://x.com/intent/post?<?= e(http_build_query(array('text' => $share, 'url' => $url . '#ref=x-share-kannai'))) ?>">𝕏 Xで共有</a>
      <button class="btn cp" type="button" data-copy="<?= e($share . "\n" . $url . '#ref=copy-kannai') ?>">紹介文とURLをコピー</button>
      <span class="ok" hidden>コピーしました</span>
    </div>
    <div class="btns"><a class="btn" href="#yomu">QRコードを読んでみる</a> <a class="btn ghost" href="kannai.php">会社の画面を開く</a> <?php if ($kapp !== ''): ?><a class="btn ghost" href="https://kappstore.exbridge.jp/app.php?id=<?= e($kapp) ?>#ref=kannai-demo">導入版を見る</a><?php endif; ?></div>
    <p class="hint">架空の会社の見本が入っています。あなた専用で、2日で消えます。デモの AI は回数に上限があります。</p>
  </div>
  <img class="mascot" src="kannai-mascot.png" width="240" height="240" alt="Kurage のマスコット">
</div>
<section id="yomu"><h2>スマホで読む・押して開く</h2><div class="qrs"><?php foreach ($pages as $p): ?>
  <div class="card"><span class="tag"><?= e($p[3]) ?>の見本</span><h3><?= e($p[1]) ?></h3><div data-u="<?= e($url . 'kannai.php?q=' . $p[0]) ?>"></div><p><?= e($p[2]) ?></p><a class="btn" href="kannai.php?q=<?= e($p[0]) ?>">ページを開く</a></div><?php endforeach; ?>
</div></section>
<section><h2>できること</h2><div class="grid3">
  <div class="card"><span class="tag">AI の答え</span><h3>元にした資料が出る</h3><p>答えの下に、もとになった文と資料の名前を出します。資料に無い数字や URL が混ざった答えは、出しません。</p></div>
  <div class="card"><span class="tag">分からない</span><h3>人の窓口へ渡す</h3><p>資料に無いことは「分かりません」。電話番号と受付の時間を出し、聞いた文のまま窓口へ送れます。</p></div>
  <div class="card"><span class="tag">安全</span><h3>危ないときは、使うのを止める案内</h3><p>焦げたにおい・煙・感電などの言葉では、AI に聞く前に決まった文を出します。分解や修理のやり方は案内しません。</p></div>
  <div class="card"><span class="tag">修理の受付</span><h3>症状・写真・連絡先</h3><p>受付番号と、進みを見るページが出ます。会社にはメールで知らせ、写真に入っている撮影場所の情報は落とします。</p></div>
  <div class="card"><span class="tag">4つの言葉</span><h3>日本語・英語・中国語・韓国語</h3><p>日本語の資料を1つ入れると、聞かれた言葉で答えます。</p></div>
  <div class="card"><span class="tag">質問の記録</span><h3>何を聞かれたかが分かる</h3><p>商品ごとの質問の回数、答えられなかった質問、役に立ったかどうかを残します。説明書やラベルを直す手がかりになります。</p></div>
</div></section>
<section><h2>使い始めるまで</h2><div class="steps">
  <div class="card"><h3>資料を入れる</h3><p>取扱説明書の PDF から文字を取り出すか、文を貼ります。お客様の会社ごとに分けて持てます。</p></div>
  <div class="card"><h3>答えを確かめる</h3><p>聞かれそうな質問、資料に無い質問、危ない質問をまとめて流し、答えを見てから公開します。</p></div>
  <div class="card"><h3>QRコードを刷って貼る</h3><p>ラベル用・機械に貼る用・掲示用の大きさで印刷します。SVG で保存して、ラベルの版にも入れられます。</p></div>
</div></section>
<section><h2>できないこと</h2><div class="card rule"><p>故障の診断や、部品の手配はしません。電波の無い所では使えません。QRコードの上に別の QRコードを貼られることは防げません。AI の答えは、正しさを約束するものではありません。質問と資料の文は、設定した AI の会社へ送られます。</p></div></section>
<section><h2>よくある質問</h2><?php foreach ($faq as $q): ?><details><summary><?= e($q[0]) ?></summary><p><?= e($q[1]) ?></p></details><?php endforeach; ?></section>
</main>
<footer>株式会社エクスブリッジ　<a href="https://exbridge.jp/">exbridge.jp</a><br>QRコードは株式会社デンソーウェーブの登録商標です。</footer>
<script src="lib/qrcode.min.js"></script><script>document.querySelectorAll("[data-u]").forEach(function(e){var q=qrcode(0,"M");q.addData(e.dataset.u);q.make();e.innerHTML=q.createSvgTag({cellSize:4,margin:16,scalable:true})})</script>
<script>document.querySelectorAll('.cp').forEach(function(b){b.addEventListener('click',function(){navigator.clipboard.writeText(b.dataset.copy).then(function(){var o=b.parentNode.querySelector('.ok');o.hidden=false;setTimeout(function(){o.hidden=true},2000)})})})</script>
</body></html>
