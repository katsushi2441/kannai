<?php
/** デモ（https://proto.exbridge.jp/kannai/）の設定。架空の会社。訪問者ごとに別の見本データを作り、2日で消す。
 *  AI は当社サーバーの gemma4。つなぎ先と合言葉は配置のときに入れる（リポジトリに置かない）。 */
define('KN_ORG_NAME', 'くらげサービス（見本）');
define('KN_ORG_TEL', '000-0000-0000');
define('KN_DEMO', true);
define('KN_API_BASE', '__KN_API_BASE__');
define('KN_API_KEY', '__KN_API_KEY__');
define('KN_MODEL', 'gemma4:12b-it-qat');
define('KN_EXTRA_PARAMS', array('reasoning_effort' => 'none'));
define('KN_AI_TIMEOUT', 90);
define('KN_DAY_MAX', 200);       // デモ全体の1日の回数（訪問者をまたいで数える）
define('KN_PERSON_HOUR', 15);
define('KN_PERSON_DAY', 30);
define('KN_FILE_MAX_MB', 3);
