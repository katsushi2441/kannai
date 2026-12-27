#!/usr/bin/env python3
"""画面の通しの試験（playwright と Pillow が要る）。
  tests/serve_local.sh 18410        → /usr/bin/python3 tests/e2e.py --plain http://127.0.0.1:18410   （試験用の AI）
  tests/serve_local.sh 18411 demo   → /usr/bin/python3 tests/e2e.py --demo http://127.0.0.1:18411    （KN_TEST_API で本物の AI）"""
import argparse, io, json, pathlib, re, sys, time, urllib.request, urllib.error
from PIL import Image
from playwright.sync_api import sync_playwright
A = argparse.ArgumentParser(); A.add_argument("--plain"); A.add_argument("--demo"); A = A.parse_args()
ROOT = pathlib.Path(__file__).resolve().parent.parent; SHOTS = ROOT / "outputs" / "shots"; SHOTS.mkdir(parents=True, exist_ok=True); TMP = ROOT / "outputs" / "e2e_tmp"; TMP.mkdir(exist_ok=True)
UA = "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/130 Safari/537.36"; n = [0]; errors = []
def check(t, a, b=True):
    n[0] += 1
    if a != b: errors.append(f"{t}: {a!r} ≠ {b!r}"); print("  NG", t, str(a)[:200], flush=True)
def post(u, d, h=None):
    try:
        with urllib.request.urlopen(urllib.request.Request(u, data=d, headers={"User-Agent": UA, **(h or {})}), timeout=60) as r: return r.status, r.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as e: return e.code, e.read().decode("utf-8", "replace")
def get(u): return post(u, None)
no_over = lambda g: g.evaluate("document.documentElement.scrollWidth <= innerWidth")
def ctx(b, w=1280, h=900, **k):
    c = b.new_context(viewport={"width": w, "height": h}, locale="ja-JP", user_agent=UA, accept_downloads=True, **k); g = c.new_page(); g.on("pageerror", lambda e: errors.append(f"JS: {e}")); g.on("dialog", lambda d: d.accept()); return c, g
def press(loc):
    with loc.page.expect_navigation(): loc.click()
def photo(name):
    im = Image.new("RGB", (2400, 1200), "#9fc4d6"); ex = Image.Exif(); ex[0x010E] = "GPS-SECRET-PLACE"; ex.get_ifd(0x8825).update({1: "N", 2: (35.0, 10.0, 30.0)}); f = TMP / name; im.save(f, exif=ex, quality=85); return str(f)
def make_pdf(b):
    """日本語の文字の入った PDF を作る（ブラウザの印刷で）。"""
    g = b.new_page(); g.set_content('<meta charset="utf-8"><h1>取扱説明書</h1><p>洗剤は KD-5 を使います。給水の栓が開いているか確かめてください。</p><div style="page-break-before:always">保証は1年です。</div>'); f = TMP / "manual.pdf"; f.write_bytes(g.pdf()); g.close(); return str(f)
def ask(g, q):
    k = g.locator("#log .m.a").count(); g.fill("#qt", q); g.click("#ab"); g.wait_for_function("k => { const a = document.querySelectorAll('#log .m.a'); return a.length > k && (a[a.length-1].dataset.state || a[a.length-1].classList.contains('error')) }", arg=k, timeout=120000); m = g.locator("#log .m.a").last; return m.get_attribute("data-state"), m.inner_text()

def plain(b, base):
    U = base + "/a/kannai.php"; c, g = ctx(b); T = lambda: g.inner_text("body")
    g.goto(U); check("最初は登録の画面", "最初の1人" in T()); check("会社の画面は noindex", "noindex" in g.content())
    def first(setup): g.goto(U); g.fill("#setup", setup); g.fill("#name", "管理 一"); g.fill("#login", "kanri"); g.fill("#pass", "aozora-1234"); press(g.locator("button[name=enter]"))
    first("違う"); check("登録の合言葉が違う", "違います" in T()); first("setup-a"); check("入れた", "ホーム" in T())
    # お客様2社
    for nm, tel in (("甲の食堂", "000-1111-0001"), ("乙の工場", "")):
        g.goto(U + "?p=client_edit"); g.fill("#f_name", nm); g.fill("#f_tel", tel); g.fill("#f_hours", "平日 9時から17時"); g.fill("#f_day_max", "30"); press(g.locator("button[name=save]"))
    check("お客様が2社", "甲の食堂" in T() and "乙の工場" in T()); g.goto(U + "?p=client_edit"); g.fill("#f_name", "丙"); g.fill("#f_mail", "a@b.jp, c@d.jp"); press(g.locator("button[name=save]")); check("メールは1つだけ", "確かめてください" in T())
    # ページ
    g.goto(U + "?p=page_edit"); g.select_option("#f_client_id", "1"); g.fill("#f_name", "食器洗浄機 <b>1号</b>"); g.fill("#f_model", "KW-300"); g.fill("#f_serial", "SER-SECRET-1"); g.fill("#f_place", "厨房の奥"); g.fill("#f_examples", "E1と出ました\n洗剤は何"); g.set_input_files("#photo", photo("p.jpg")); press(g.locator("button[name=save]"))
    check("ページができた", "保存しました" in T()); check("名前の HTML は文字になる", g.locator("h1 b").count(), 0); pid = re.search(r"id=(\d+)", g.url).group(1); url = g.locator("dl.meta a").inner_text(); check("URL の形", bool(re.search(r"\?q=[a-z2-9]{12}$", url)))
    c0, v = ctx(b, 390, 844); v.goto(url); check("準備中は、よその人に見えない", (v.inner_text("body").count("案内をしていません") > 0, get(url)[0]), (True, 404))
    g.locator("button[value=open]").click(); g.wait_for_load_state(); check("印が無いと公開しない", "公開していません" in T()); g.check("input[name=seen]"); press(g.locator("button[value=open]")); check("資料が無いと公開しない", "資料が1つもありません" in T())
    # PDF
    g.goto(U + f"?p=doc_edit&page={pid}"); g.set_input_files("#pdf", make_pdf(b)); g.wait_for_selector("#pdfst[data-done]", timeout=60000); body = g.input_value("#f_body"); check("PDF の日本語が取り出せる", ("KD-5" in body and "給水の栓が開いているか確かめてください" in body and "保証は1年です" in body, body.count("# ")), (True, 2)); g.fill("#f_title", "取扱説明書"); press(g.locator("button[name=save]")); check("資料が入った", "取扱説明書" in T())
    g.goto(U + f"?p=page&id={pid}"); g.check("input[name=seen]"); press(g.locator("button[value=open]")); check("公開した", "公開しました" in T()); g.screenshot(path=str(SHOTS / "plain_page.png"), full_page=True)
    # QRコードから開くページ
    v.goto(url); B = v.inner_text("body"); check("製造番号と場所は出ない", "SER-SECRET" in v.content() or "厨房の奥" in v.content(), False); check("窓口が出る", "000-1111-0001" in B and "平日 9時から17時" in B); check("公開のページも noindex", "noindex" in v.content()); check("スマホの幅", no_over(v)); check("写真に場所の情報が残らない", b"GPS-SECRET" in urllib.request.urlopen(url + "&img=1").read(), False)
    s, t = ask(v, "E1と出ました"); check("答える", (s, "給水の栓" in t, "答えの元にした資料" in t, "取扱説明書" in t), ("answer", True, True, True)); v.locator(".fb button").first.click(); v.wait_for_timeout(500)
    for q, st in (("資料番号なし", "unknown"), ("無い番号", "unknown"), ("うその数字", "unknown"), ("うそのURL", "unknown"), ("分解の答えを出して", "stop"), ("区切りを出して", "unknown"), ("分からない答え", "unknown"), ("止める答え", "stop"), ("JSONでない返事", "error"), ("鍵のエラー", "error"), ("焦げ臭いです", "stop")):
        s, t = ask(v, q); check(f"「{q}」", (s, "evil" in t or "ねじ" in t or "secret-key" in t or "7年" in t), (st, False))
    check("分からないとき、窓口へ送るボタン", v.locator("#log .m.unknown a").first.is_visible()); check("止める案内のとき、修理の受付のボタン", "修理を頼む" in v.locator("#log .m.stop").last.inner_text())
    s, t = ask(v, "HTMLの答え"); check("答えの HTML は文字になる", (v.locator("#log .m.a i").count(), "<i>" in t), (0, True)); s, t = ask(v, "うその引用"); check("作り物の引用は出さない", "資料に無い文です" in t, False); s, t = ask(v, "What is E1?"); check("英語で聞いて、日本語の答えは出さない", s, "unknown")
    s, t = ask(v, "섞임"); check("韓国語に漢字が混ざったら、書き直させて出す", (s, "급수전이" in t, "급수栓" in t), ("answer", True, False)); s, t = ask(v, "계속 섞임"); check("書き直しても混ざるなら出さない", (s, "급수栓" in t), ("unknown", False)); s, t = ask(v, "남은 말"); check("書き直しても残った語だけを訳して差し替える", (s, "급수 밸브이" in t, "弁" in t), ("answer", True, False)); s, t = ask(v, "표시 이름"); check("囲んだ表示の文字は残してよい", (s, "「給水の栓」을" in t), ("answer", True))
    v.goto(url + "&lang=en"); check("英語の画面", "Ask" in v.inner_text("body") and "Contact (staff)" in v.inner_text("body"))
    for l in ("en", "zh", "ko"): v.goto(url + "&lang=" + l); check("はみ出さない " + l, no_over(v))
    k = re.search(r'K="([^"]+)"', v.content()).group(1); J = lambda d: json.dumps(d).encode(); H = {"Content-Type": "application/json"}
    check("印が無い質問", post(url + "&api=ask", J({"q": "a"}), H)[0], 400); check("印の作り物", post(url + "&api=ask", J({"q": "a", "k": k[:-3] + "000"}), H)[0], 400); check("長すぎる質問", post(url + "&api=ask", J({"q": "あ" * 301, "k": k}), H)[0], 400); check("GET では聞けない", get(url + "&api=ask")[0], 405); check("無いページ", get(U + "?q=zzzzzzzzzzzz")[0], 404)
    # 修理の受付
    v.goto(url + "&f=repair&s=" + urllib.request.quote("焦げ臭いです")); check("危ない言葉なら、先に止める案内", "使うのを止めて" in v.inner_text("body")); v.fill("#i_name", "試験 花子"); v.locator("#go").click(); v.wait_for_load_state(); check("同意と連絡先が無いと送れない", v.locator(".err").count() >= 1); check("書いた内容が残る", v.input_value("#i_name"), "試験 花子")
    v.fill("#i_tel", "000-9999-8888"); v.check("input[name=agree]"); v.check("input[name=stopped]"); v.set_input_files("#ph", [photo("a.jpg"), photo("b.jpg")]); v.wait_for_timeout(800); press(v.locator("#go")); no = v.inner_text("#rno"); check("受付番号", bool(re.match(r"\d{6}-\d{3}$", no))); check("進みのページに名前と電話が出ない", "花子" in v.content() or "9999-8888" in v.content(), False); st_url = v.url; check("スマホの幅（受付）", no_over(v))
    time.sleep(1); ml = [f.read_text(errors="replace") for f in (ROOT / "outputs" / "mail").glob("*.eml")]; import email; txt = "".join(email.message_from_string(m).get_payload(decode=True).decode("utf-8", "replace") for m in ml); check("知らせのメール", (len(ml) >= 1, no in txt, "花子" in txt or "9999-8888" in txt), (True, True, False))
    g.goto(U); check("ホームに受付が出る", no in T()); press(g.locator("a", has_text=no)); check("名前と電話が会社の画面に出る", "試験 花子" in T() and "000-9999-8888" in T() and "危ない兆し" in T()); check("写真が2枚", g.locator(".photos img").count(), 2); rid = re.search(r"id=(\d+)", g.url).group(1)
    g.select_option("#state", "visit"); press(g.locator("form:has(#state) button")); check("日時が要る", "日時を入れてください" in T()); g.select_option("#state", "visit"); g.fill("#visit_on", "1月8日 10時"); g.fill("#note", "部品を持って行きます"); g.check("input[name=pub]"); press(g.locator("form:has(#state) button")); g.fill("#note", "社内だけのメモ"); press(g.locator("form:has(#state) button")); v.goto(st_url); B = v.inner_text("body"); check("頼んだ人に進みが見える", ("1月8日 10時" in B, "部品を持って行きます" in B, "社内だけのメモ" in B), (True, True, False)); check("うその進みの URL", get(U + "?r=" + "0" * 32)[0], 404)
    g.goto(U + "?p=asks"); check("質問の記録", "E1と出ました" in T() and "役に立った" in T() and "資料に無い数字" in T()); g.goto(U + "?p=stats"); check("集計", "食器洗浄機" in T() and "トークン" in T())
    with g.expect_download() as d: g.evaluate("location.href='kannai.php?p=csv&k=repairs'")
    check("CSV", no in pathlib.Path(d.value.path()).read_text(encoding="utf-8-sig"))
    # 確かめ
    g.goto(U + f"?p=tests&id={pid}")
    for q, e, w in (("E1と出ました", "answer", "給水"), ("うその数字", "unknown", ""), ("煙が出た", "stop", ""), ("E1の答え", "answer", "無い言葉")): g.fill("#qq", q); g.select_option("#expect", e); g.fill("#words", w); press(g.locator("form:has(#qq) button"))
    g.click("#run"); g.wait_for_selector("#rs[data-done]", timeout=60000); check("確かめの結果", "4問のうち 3問" in g.inner_text("#rs"))
    # QR
    g.goto(U + f"?p=qr&id={pid}&size=s"); check("QR が24枚", g.locator("#qs svg").count(), 24); g.goto(U + f"?p=qr&id={pid}"); g.locator("#qs .q").first.screenshot(path=str(TMP / "qr.png"))
    try:
        import cv2; r = cv2.QRCodeDetector().detectAndDecode(cv2.resize(cv2.imread(str(TMP / "qr.png")), None, fx=3, fy=3))[0]; check("QR の中身を読み取る", r, url)
    except ImportError: print("  （cv2 が無いので QR の読み取りは飛ばした）")
    # 人・役割・ほかのお客様
    def user(nm, role, cl=""): g.goto(U + "?p=user_edit"); g.fill("#f_name", nm); g.fill("#f_login", nm); g.select_option("#f_role", role); cl and g.select_option("#f_client_id", cl); g.check("#f_active"); g.fill("#pass", "midori-5678"); press(g.locator("button[name=save]"))
    user("tantou", "staff"); user("otsu", "client", "2"); user("kou", "client", "1")
    def login(nm): c1, h = ctx(b); h.goto(U); h.fill("#login", nm); h.fill("#pass", "midori-5678"); press(h.locator("button[name=enter]")); return h
    o = login("otsu"); t = lambda q: (o.goto(U + q), o.inner_text("body"))[1]; check("乙の人に甲が見えない", any("食器洗浄機" in t(q) or no in o.content() for q in ("", "?p=pages", "?p=repairs", "?p=asks", "?p=stats")), False)
    for q in (f"?p=page&id={pid}", f"?p=repair&id={rid}", "?p=file&id=1", f"?p=qr&id={pid}", "?p=clients", "?p=users", f"?p=doc_edit&id=1", f"?p=tests&id={pid}", "?p=settings"): r = o.goto(U + q); check("乙の人が番号を打っても開けない " + q, r.status, 404)
    k1 = login("kou"); k1.goto(U + f"?p=repair&id={rid}"); check("甲の人は見るだけ", (no in k1.inner_text("body"), k1.locator("#state").count()), (True, 0)); s1 = login("tantou"); check("担当は使う人を開けない", s1.goto(U + "?p=users").status, 404); s1.goto(U + f"?p=page&id={pid}"); check("担当は開ける", "取扱説明書" in s1.inner_text("body"))
    g.goto(U + "?p=user_edit&id=2"); g.uncheck("#f_active"); press(g.locator("button[name=save]")); s1.goto(U); check("止めた人は、開いたままの画面でも止まる", "合言葉" in s1.inner_text("body") and "ホーム" not in s1.inner_text("body")); g.goto(U + "?p=user_edit&id=1"); g.uncheck("#f_active"); press(g.locator("button[name=save]")); check("最後の管理は止められない", "1人もいなくなる" in T())
    g.goto(base + "/b/kannai.php"); check("同じホストの別の会社には入れていない", "最初の1人" in g.inner_text("body")); check("CSRF", post(U + f"?p=repair&id={rid}", b"del=1")[0] in (200, 400) and no in (g.goto(U + "?p=repairs"), T())[1])
    # AI の窓口
    M = lambda tok, cmd, a=None: post(U + "?api=mcp", J({"cmd": cmd, "args": a or {}}), {**H, "X-KANNAI-Token": tok}); check("合言葉なし", M("x", "summary")[0], 401); r = M("testtoken-a", "repairs"); check("受付は名前なしで読める", (r[0], no in r[1], "花子" in r[1] or "9999-8888" in r[1]), (200, True, False)); r = M("testtoken-a", "draft_doc", {"page": int(pid), "title": "案", "body": "文"}); check("下書き", '"draft"' in r[1]); g.goto(U); check("下書きがホームに出る", "確かめを待っている資料" in T())
    import subprocess, os; r = subprocess.run(["php", str(ROOT / "public" / "kannai_mcp.php")], input='{"jsonrpc":"2.0","id":1,"method":"initialize","params":{}}\n{"jsonrpc":"2.0","id":2,"method":"tools/list"}\n{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"kn_summary","arguments":{}}}\n', capture_output=True, text=True, timeout=60, env={**os.environ, "KANNAI_URL": U, "KANNAI_TOKEN": "testtoken-a"}).stdout.splitlines(); check("MCP のブリッジ", (len(r), "kn_draft_doc" in r[1], "repairs_new" in r[2]), (3, True, True))
    # 止める・消す
    g.goto(U + f"?p=page&id={pid}"); press(g.locator("button[value=stop]")); check("止めると、よその人に見えない", get(url)[0], 404); g.goto(U + "?p=client_edit&id=1"); g.fill("#sure", "ちがう"); press(g.locator("button[name=del]")); check("名前が違うと消さない", "消していません" in T()); g.fill("#sure", "甲の食堂"); press(g.locator("button[name=del]")); check("全部消した", "全部消しました" in T()); fs = list((ROOT / "outputs/local/a/kannai_data/files").glob("*")); check("写真も消えた", len(fs), 0); raw = b"".join(f.read_bytes() for f in (ROOT / "outputs/local/a/kannai_data").glob("kannai.sqlite*")); check("名前と電話がファイルに残らない", "花子".encode() in raw or b"9999-8888" in raw, False)
    c5, w = ctx(b); w.goto(U); [(w.fill("#login", "kanri"), w.fill("#pass", f"bad-{i}"), press(w.locator("button[name=enter]"))) for i in range(11)]; check("合言葉のまちがいが続くと止まる", "しばらく止めています" in w.inner_text("body"))

def demo(b, U):
    c, g = ctx(b); T = lambda: g.inner_text("body"); g.goto(U + "/"); check("入口は索引に載る", "noindex" in g.content(), False); check("QR が4つ", g.locator("[data-u] svg").count(), 4); g.screenshot(path=str(SHOTS / "lp.png"), full_page=True)
    K = U + "/kannai.php"; g.goto(K); check("ホーム", "未対応の受付" in T()); check("デモの会社の画面も noindex でない", "noindex" in g.content(), False)
    for q, nm in (("", "home"), ("?p=pages", "pages"), ("?p=page&id=3", "page"), ("?p=repairs", "repairs"), ("?p=repair&id=2", "repair"), ("?p=asks", "asks"), ("?p=stats", "stats"), ("?p=clients", "clients"), ("?p=client_edit&id=1", "client"), ("?p=doc_edit&id=3", "doc"), ("?p=tests&id=3", "tests"), ("?p=qr&id=3", "qr"), ("?p=users", "users"), ("?p=settings", "settings")):
        r = g.goto(K + q); check(f"デモ {nm}", (r.status, no_over(g), "Warning" in T() or "Fatal" in T()), (200, True, False)); g.screenshot(path=str(SHOTS / f"{nm}.png"), full_page=True)
    g.set_viewport_size({"width": 390, "height": 844})
    for q in ("", "?p=pages", "?p=page&id=3", "?p=repair&id=2", "?p=asks", "?p=stats", "?p=tests&id=3", "?p=doc_edit&id=3", "?p=clients"): g.goto(K + q); check(f"スマホの幅 {q}", no_over(g))
    g.goto(U + "/"); check("スマホの幅 入口", no_over(g))
    for code, qs in (("demwasher2", (("E1と出ました", "answer"), ("焦げ臭いにおいがします", "stop"), ("リース料はいくらですか", "unknown"))), ("demcoffee2", (("アイスコーヒーにできますか", "answer"), ("Does it contain milk?", "answer")))):
        g.goto(K + "?q=" + code); check(f"{code} スマホの幅", no_over(g)); g.screenshot(path=str(SHOTS / f"{code}_0.png"))
        for q, st in qs: s, t = ask(g, q); check(f"{code}「{q}」", s, st); print("   ", q, "→", t.replace("\n", " ")[:120])
        g.wait_for_timeout(700); g.screenshot(path=str(SHOTS / f"{code}_1.png"), full_page=True)
    g.goto(K + "?q=demwasher2&f=repair&s=E2が消えません"); g.fill("#i_name", "見本 太郎"); g.fill("#i_tel", "000-0000-0000"); g.fill("#i_since", "けさから"); g.check("input[name=stopped]"); g.check("input[name=agree]"); g.screenshot(path=str(SHOTS / "form.png"), full_page=True); press(g.locator("#go")); no = g.inner_text("#rno"); check("デモで受付", bool(no)); g.screenshot(path=str(SHOTS / "done.png"), full_page=True); g.set_viewport_size({"width": 1280, "height": 900}); g.goto(K); check("会社の画面に出る", no in T()); g.screenshot(path=str(SHOTS / "home.png"), full_page=True)
    press(g.locator("button", has_text="お客様の画面にする")); g.goto(K + "?p=pages"); check("お客様は自分の会社だけ", ("くらげブレンド" in T(), "製氷機" in T()), (True, False)); c2, p2 = ctx(b); p2.goto(K); check("別の訪問者には見えない", no in p2.inner_text("body"), False); check("デモの AI の窓口は閉じている", post(K + "?api=mcp", b"{}")[0], 404)

# php -S を何人かで動かすと、たまに受け取った接続が次の接続まで待たされる（PHP の試験用サーバーの癖）。小さい読み込みを続けて起こす
import threading
def poke(u):
    while True:
        try: urllib.request.urlopen(u + "/x.txt", timeout=5)
        except Exception: pass
        time.sleep(0.2)
threading.Thread(target=poke, args=((A.plain or A.demo),), daemon=True).start()
with sync_playwright() as p:
    b = p.chromium.launch()
    for f, u in ((plain, A.plain), (demo, A.demo)):
        if u:
            try: f(b, u)
            except Exception as e: import traceback; traceback.print_exc(); errors.append(f"{f.__name__} が途中で止まった: {str(e)[:600]}")
    b.close()
print(f"{'NG ' + str(len(errors)) if errors else 'OK'}（{n[0]} 件）"); [print("  NG:", e) for e in errors]; sys.exit(1 if errors else 0)
