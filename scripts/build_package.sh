#!/usr/bin/env bash
# 配布用の zip を作る。鍵・データ・デモの設定は入れない。見本の資料は tests/sample_docs/ に入れる（答えの実測に使う）。
set -euo pipefail
cd "$(dirname "$0")/.."
out=outputs/kurage-annai.zip; tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT; d="$tmp/kurage-annai"
mkdir -p "$d/public" "$d/docs" "$d/tests/sample_docs"
cp public/kannai.php public/kannai_lib.php public/kannai_core.php public/kannai_page.php public/kannai_mcp.php public/kannai_config.php.example public/kannai-mascot.png public/.htaccess "$d/public/"; cp -r public/lib "$d/public/"
cp README.md LICENSE "$d/"; cp docs/01_setup.md docs/02_ai_mcp.md docs/03_ai_check.md "$d/docs/"
cp tests/logic_cli.php tests/e2e.py tests/serve_local.sh tests/fake_ai.php tests/fake_mail.sh tests/ai_measure.php tests/ai_set.json tests/ai_set2.json tests/ai_lang.php tests/ai_set_lang.json "$d/tests/"
cp tests/sample_docs/*.md demo/demo_seed/docs/*.md "$d/tests/sample_docs/"
for f in "$d"/public/*.php; do php -l "$f" >/dev/null; done
if find "$d" \( -name '*.sqlite*' -o -name 'kannai_config.php' -o -name 'kannai_data' -o -name 'demo_seed' -o -name '.env*' -o -name '__pycache__' \) | grep -q .; then echo "設定かデータが混ざった。止める" >&2; exit 1; fi
if grep -rqE --exclude-dir=lib "sk-[A-Za-z0-9]{20}|KN_(API_TOKEN|SETUP_PASS|API_KEY)', *'[^'\$（]{12,}|/home/[a-z]+/|192\.168\.|RELAY_" "$d"; then echo "鍵か社内の場所らしい文字がある。止める" >&2; exit 1; fi
for p in $(sed -n '/^## 中身/,/^## 試験/p' README.md | grep -oE '^\| `[^`]+`' | tr -d '|` '); do [ -e "$d/$p" ] || { echo "README の $p が zip に無い。止める" >&2; exit 1; }; done
rm -f "$out"; (cd "$tmp" && zip -qrX - kurage-annai) > "$out"; unzip -l "$out" | grep -v cmaps/
