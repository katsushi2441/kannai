#!/usr/bin/env python3
"""公開中のページに出ている QRコードを画面の写しから読み、読めた URL をスマホの画面の設定（iPhone・Android）で開く。
使い方: python3 qr_phone.py <入口のURL> <読み取り用の python（zxing-cpp 入り）> [出力フォルダ]。本物のスマホではなく、画面の大きさと名乗りだけを合わせたもの。"""
import sys, os, subprocess, json
from playwright.sync_api import sync_playwright
top, py, out = sys.argv[1], sys.argv[2], (sys.argv[3] if len(sys.argv) > 3 else 'outputs/qr_check'); os.makedirs(out, exist_ok=True)
with sync_playwright() as p:
    b = p.chromium.launch(); g = b.new_page(viewport={'width': 1200, 'height': 1600}, device_scale_factor=2); g.goto(top, wait_until='networkidle'); g.screenshot(path=out + '/top.png', full_page=True)
    r = json.loads(subprocess.run([py, '-c', "import zxingcpp,json,sys;from PIL import Image;print(json.dumps(sorted({x.text for x in zxingcpp.read_barcodes(Image.open(sys.argv[1]))})))", out + '/top.png'], capture_output=True, text=True, check=True).stdout)
    print('画面から読めた QR:', len(r)); ng = 0 if r else 1
    for d in ('iPhone 13', 'Pixel 7'):
        c = b.new_context(**p.devices[d], locale='ja-JP')
        for u in r:
            q = c.new_page(); er = []; q.on('pageerror', lambda e: er.append(str(e))); s = q.goto(u, wait_until='networkidle'); w = q.evaluate('[document.documentElement.scrollWidth,innerWidth]'); small = q.evaluate("[...document.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]),textarea,select')].filter(e=>e.offsetParent&&parseFloat(getComputedStyle(e).fontSize)<16).length")
            ok = s.status == 200 and w[0] <= w[1] and not er; ng += not ok; print('OK' if ok else 'NG', d, u, q.title()[:40], '横幅', w, 'エラー', er[:1], '16px未満の入力欄', small)
            q.screenshot(path=f"{out}/{d.split()[0]}_{u.split('=')[-1]}.png", full_page=True); q.close()
    b.close()
sys.exit(1 if ng else 0)
