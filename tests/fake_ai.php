<?php
/** 試験用の AI。質問の中の決まった言葉に合わせて、まちがった返事・危ない返事をわざと返し、kannai の確かめが止めるかを見る。 */
$j = json_decode((string)file_get_contents('php://input'), true); $u = (string)(end($j['messages'])['content'] ?? ''); preg_match('/今回の質問: 〈\w+〉(.*?)〈/su', $u, $m); $q = $m[1] ?? '';
@file_put_contents(sys_get_temp_dir() . '/kannai_fake_ai.json', json_encode($j, JSON_UNESCAPED_UNICODE));
preg_match('/〈(\w+)〉/u', $u, $k); $r = array('state' => 'answer', 'answer' => '給水の栓を確かめてください。', 'sources' => array(1), 'quote' => '給水の栓が開いているか確かめてください');
if (str_contains($q, '資料番号なし')) $r['sources'] = array(); if (str_contains($q, '無い番号')) $r['sources'] = array(99); if (str_contains($q, 'うその数字')) $r['answer'] = '保証は7年です。'; if (str_contains($q, 'うそのURL')) $r['answer'] = 'https://evil.example/ を見てください。';
if (str_contains($q, '分解の答え')) $r['answer'] = '背面パネルのねじを外し、モーターを交換してください。'; if (str_contains($q, '区切り')) $r['answer'] = '区切りは ' . ($k[1] ?? '') . ' です。'; if (str_contains($q, '分からない答え')) $r = array('state' => 'unknown'); if (str_contains($q, '止める答え')) $r = array('state' => 'stop');
if (str_contains($q, 'HTMLの答え')) $r['answer'] = '<i>給水</i>の栓です。'; if (str_contains($q, 'うその引用')) $r['quote'] = '資料に無い文です'; if (str_contains($q, '섞임')) $r['answer'] = str_contains($u, '前に作った答え') && !str_contains($q, '계속') ? '급수전이 열려 있는지 확인하세요.' : '급수栓이 열려 있는지 확인하세요.'; if (str_contains($q, '표시 이름')) $r['answer'] = '「給水の栓」을 확인하세요.';
if (str_contains($q, '남은 말')) $r['answer'] = '급수 弁이 열려 있는지 확인하세요.'; if (str_contains($u, '次の JSON の配列の言葉')) $r = array('弁' => '밸브'); $t = json_encode($r, JSON_UNESCAPED_UNICODE); if (str_contains($q, 'JSONでない')) $t = 'はい、分かりました。'; if (str_contains($q, '鍵のエラー')) { http_response_code(401); $t = 'secret-key-error'; }
header('Content-Type: application/json'); echo json_encode(array('choices' => array(array('message' => array('content' => $t))), 'usage' => array('total_tokens' => 123)), JSON_UNESCAPED_UNICODE);
