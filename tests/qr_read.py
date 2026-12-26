#!/usr/bin/env python3
"""印刷する QRコードを、スマホのカメラで撮ったような条件に崩して読み取る。
使い方: python qr_read.py <開いている kannai.php のURL> [案内のページの公開URL ...]
QR は public/lib/qrcode.min.js で作る（画面と同じ部品・誤り訂正 M・余白4マス）。読み取りは OpenCV と ZXing の2つ。
要るもの: opencv-contrib-python-headless・zxing-cpp・numpy・node。本物のスマホでの確認の代わりにはならない。"""
import subprocess, sys, os, numpy as np, cv2, zxingcpp
R = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
def modules(u):
    js = "const fs=require('fs');const q=new Function(fs.readFileSync(process.argv[1],'utf8')+';return qrcode;')()(0,'M');q.addData(process.argv[2]);q.make();const n=q.getModuleCount();let o='';for(let r=0;r<n;r++){for(let c=0;c<n;c++)o+=q.isDark(r,c)?1:0;o+='\\n'}console.log(o)"
    t = subprocess.run(['node', '-e', js, R + '/public/lib/qrcode.min.js', u], capture_output=True, text=True, check=True).stdout.split()
    return np.array([[int(c) for c in l] for l in t])
def shot(m, mm, dist, tilt, dark, blur, glare, seed):
    """mm の QR を dist mm 離して撮る（横4000画素・画角およそ67度。画面に写る大きさから画素の数を出す）。"""
    rng = np.random.default_rng(seed); n = len(m) + 8; px = 16
    a = np.full((n, n), 245, np.uint8); a[4:-4, 4:-4][m == 1] = 25; a = np.kron(a, np.ones((px, px), np.uint8))
    w = mm / (2 * dist * np.tan(np.radians(33.5))) * 4000; s = a.shape[0]; c = 300
    t = np.radians(tilt); k = np.cos(t); d = 0.35 * np.sin(t)
    dst = np.float32([[c, c + w * d / 2], [c + w * k, c], [c + w * k, c + w], [c, c + w - w * d / 2]])
    H = cv2.getPerspectiveTransform(np.float32([[0, 0], [s, 0], [s, s], [0, s]]), dst); z = int(w + 2 * c)
    a = cv2.GaussianBlur(a, (0, 0), max(.1, s / w * .45)); im = cv2.warpPerspective(a, H, (z, z), flags=cv2.INTER_AREA, borderValue=225).astype(np.float32)
    im = cv2.warpAffine(im, cv2.getRotationMatrix2D((z / 2, z / 2), rng.uniform(-20, 20), 1), (z, z), borderValue=225)
    if blur: im = cv2.GaussianBlur(im, (0, 0), blur)
    if glare: y, x = np.mgrid[:z, :z]; im += 190 * np.exp(-(((x - c - w * .62) ** 2 + (y - c - w * .55) ** 2) / (2 * (w * .10) ** 2)))
    im = im * (.28 if dark else .9) + rng.normal(0, 9 if dark else 3, im.shape)
    return cv2.imdecode(cv2.imencode('.jpg', np.clip(im, 0, 255).astype(np.uint8), [1, 80])[1], 0), w / n
def read(im):
    z = [r.text for r in zxingcpp.read_barcodes(im)]
    try: o = cv2.QRCodeDetector().detectAndDecode(im)[0]
    except cv2.error: o = ''
    return (z[0] if z else ''), o
C = [('正面・明るい', 0, 0, 0, 0), ('斜め30度', 30, 0, 0, 0), ('斜め45度', 45, 0, 0, 0), ('暗い所', 0, 1, 0, 0), ('少しぶれ', 0, 0, 2.0, 0), ('照り返し', 0, 0, 0, 1), ('暗い＋斜め30度＋少しぶれ', 30, 1, 1.2, 0)]
bad = 0
for u in sys.argv[1:]:
    m = modules(u); print(f'\n{u}\n  文字 {len(u)}・{len(m)}マス')
    for name, mm, ds in (('ラベル25mm', 25, (100, 200, 300)), ('機械45mm', 45, (150, 300, 600)), ('掲示120mm', 120, (400, 1000, 2000))):
        for dist in ds:
            out = []
            for cn, tl, dk, bl, gl in C:
                N = 6; z = o = w = 0
                for s in range(N):
                    im, p = shot(m, mm, dist, tl, dk, bl, gl, s); a, b = read(im); z += a == u; o += b == u; w += (a not in ('', u)) + (b not in ('', u))
                bad += w; out.append(f'{cn} ZX{z}/{N} CV{o}/{N}' + (f' 読み違い{w}' if w else ''))
            print(f'  {name}・{dist/10:.0f}cm（1マス{p:.1f}画素）: ' + '｜'.join(out))
print('\n読み違い（ちがう URL になった）:', bad); sys.exit(1 if bad else 0)
