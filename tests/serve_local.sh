#!/usr/bin/env bash
# 手元で画面を試す: tests/serve_local.sh ポート [demo]
# ポートは決める前に ss -ltn で空きを確かめる。常駐させない。試験が終わったら止める。
# outputs/local/（demo は outputs/local_demo/）に public の写し（リンク）と試験用の設定を置いて php -S で開く。
# 普通のほうは a/・b/ の2つを同じホストに置く（2社分を置いてもログインとデータが混ざらないことを試すため）。
# AI は KN_TEST_API（OpenAI 互換の URL）と KN_TEST_MODEL で渡す。無ければ、a/ は tests/fake_ai.php（決まった返事をする試験用の AI）を使う。
set -euo pipefail
cd "$(dirname "$0")/.."
port=${1:?ポート}; base=outputs/local${2:+_$2}; rm -rf "$base"
put() { mkdir -p "$1"; for f in kannai.php kannai_lib.php kannai_core.php kannai_page.php kannai-mascot.png lib; do ln -sfn "$PWD/public/$f" "$1/$f"; done; }
api=${KN_TEST_API:-http://127.0.0.1:$port/fake_ai.php}; model=${KN_TEST_MODEL:-fake}
if [ "${2:-}" = demo ] && [ -d demo ]; then   # 配布の zip には demo/ が無い
  put "$base"; ln -sfn "$PWD/demo/demo_seed" "$base/demo_seed"; ln -sf "$PWD/demo/index.php" "$base/index.php"
  sed -e "s#__KN_API_BASE__#$api#" -e "s/gemma4:12b-it-qat/$model/" -e "s/__KN_API_KEY__/local/" -e "s/'KN_PERSON_HOUR', 15/'KN_PERSON_HOUR', 500/" -e "s/'KN_PERSON_DAY', 30/'KN_PERSON_DAY', 500/" demo/kannai_config.php > "$base/kannai_config.php"
  [ -f outputs/kannai-ogp.png ] && ln -sf "$PWD/outputs/kannai-ogp.png" "$base/kannai-ogp.png"
else
  mkdir -p "$base"; ln -sf "$PWD/tests/fake_ai.php" "$base/fake_ai.php"
  for x in a b; do put "$base/$x"; printf "<?php\ndefine('KN_API_TOKEN', 'testtoken-$x');\ndefine('KN_SETUP_PASS', 'setup-$x');\ndefine('KN_ORG_NAME', '試験サービス株式会社 $x');\ndefine('KN_ORG_TEL', '000-1111-2222');\ndefine('KN_API_BASE', '$api');\ndefine('KN_API_KEY', 'local');\ndefine('KN_MODEL', '$model');\ndefine('KN_MAIL_FROM', 'test@example.com');\ndefine('KN_NOTIFY_MAIL', 'desk@example.com');\ndefine('KN_PERSON_HOUR', 40);\ndefine('KN_CONTEXT_CHARS', 3000);\n" > "$base/$x/kannai_config.php"; done
fi
# メールは送らずに outputs/mail/ へ書く
mkdir -p outputs/mail; PHP_CLI_SERVER_WORKERS=8 exec php -d upload_max_filesize=16M -d post_max_size=40M -d sendmail_path="$PWD/tests/fake_mail.sh" -S 127.0.0.1:$port -t "$base"
