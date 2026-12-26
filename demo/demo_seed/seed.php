<?php
// デモの見本（架空の造園会社とお客様・敷地の木。住所も人の名前も実在しない）。日付は開いた日から数えるので、いつ開いても、過ぎた・近い・未確認・診断待ちの例が出る。
/** 見本の図面と写真（絵）。実在の敷地や木は使わない。 */
function jm_demo_pic(string $kind): string
{
    $f = tempnam(sys_get_temp_dir(), 'jmd'); $im = imagecreatetruecolor(960, 640); $c = fn(int $r, int $g, int $b) => imagecolorallocate($im, $r, $g, $b); $R = fn($a, $b, $x, $y, $k) => imagefilledrectangle($im, $a, $b, $x, $y, $k);
    if ($kind === 'plan') {
        $R(0, 0, 960, 640, $c(244, 247, 238)); $R(0, 560, 960, 640, $c(205, 208, 212)); for ($x = 20; $x < 960; $x += 70) $R($x, 598, $x + 36, 602, $c(255, 255, 255)); $R(250, 130, 720, 330, $c(222, 214, 200)); imagesetthickness($im, 3); imagerectangle($im, 250, 130, 720, 330, $c(150, 140, 125)); for ($x = 290; $x < 720; $x += 60) imageline($im, $x, 130, $x, 330, $c(190, 180, 165));
        $R(760, 380, 930, 540, $c(226, 229, 233)); for ($x = 760; $x <= 930; $x += 34) imageline($im, $x, 380, $x, 540, $c(255, 255, 255)); $R(440, 330, 520, 560, $c(236, 228, 210)); $R(60, 380, 230, 530, $c(240, 226, 178)); imagesetthickness($im, 4); imagerectangle($im, 20, 20, 940, 556, $c(130, 150, 110)); imagejpeg($im, $f, 85); return $f;
    }
    $R(0, 0, 960, 640, $c(214, 230, 238)); $R(0, 500, 960, 640, $c(158, 178, 130)); $br = $c(118, 90, 66); $dk = $c(84, 62, 46);
    if ($kind === 'neck') { $R(0, 0, 960, 640, $c(176, 190, 150)); $R(0, 430, 960, 640, $c(150, 130, 105)); imagefilledpolygon($im, array(330, 0, 630, 0, 660, 380, 760, 470, 200, 470, 300, 380), $br); for ($i = 0; $i < 9; $i++) imageline($im, 350 + $i * 30, 0, 340 + $i * 34, 420, $dk); foreach (array(array(420, 400, 120), array(500, 430, 90), array(370, 440, 70)) as $k) { imagefilledarc($im, $k[0], $k[1], $k[2], $k[2], 180, 360, $c(214, 180, 130), IMG_ARC_PIE); imagefilledarc($im, $k[0], $k[1], $k[2], (int)($k[2] / 3), 180, 360, $c(240, 220, 180), IMG_ARC_PIE); } }
    else {
        imagefilledpolygon($im, array(450, 560, 465, 300, 495, 300, 520, 560), $br); imagesetthickness($im, 12); imageline($im, 480, 340, 340, 210, $br); imageline($im, 480, 320, 620, 190, $br);
        for ($i = 0; $i < 60; $i++) { $x = 300 + ($i * 71) % 380; $y = 90 + ($i * 47) % 200; if ($kind === 'kare' && $x > 540) continue; imagefilledellipse($im, $x, $y, 110, 84, $c(74 + ($i * 7) % 40, 128 + ($i * 5) % 40, 58)); }
        if ($kind === 'kare') { imagesetthickness($im, 6); foreach (array(array(700, 120), array(720, 200), array(640, 90), array(660, 250)) as $q) imageline($im, 600, 210, $q[0], $q[1], $dk); imagesetthickness($im, 5); imageellipse($im, 665, 170, 200, 220, $c(200, 50, 40)); }
    }
    imagejpeg($im, $f, 84); return $f;
}
function jm_demo_seed_run(PDO $db): void
{
    $D = fn(int $n) => jm_add_days(jm_today(), $n); $M = fn(int $m) => jm_add_months(jm_today(), $m); $P = function (string $o, int $id, string $k, string $cap): void { $f = jm_demo_pic($k); jm_save_file($o, $id, array('name' => 'sample.jpg', 'tmp_name' => $f, 'error' => UPLOAD_ERR_OK, 'size' => filesize($f)), $cap, 1); @unlink($f); };
    $base = array('kare', 'bura', 'miki_eda', 'ekkyo', 'yure', 'katamuki', 'kiretsu', 'kinoko', 'shichu', 'neagari', 'masu');
    $V = function (int $t, string $d, string $judge, array $f = array(), array $v = array()) use ($base): int {
        $ck = array_fill_keys($base, 'none'); $nt = $v['nt'] ?? array(); foreach ($f as $k => $m) if ($m === '') unset($ck[$k]); else $ck[$k] = $m; $st = $v['status'] ?? ''; unset($v['nt']);
        $id = jm_insert('insps', $v + array('tree_id' => $t, 'user_id' => 2, 'person' => '見本 二郎', 'done_on' => $d, 'kind' => 'teiki', 'checks' => (string)json_encode((object)$ck), 'notes' => (string)json_encode((object)$nt, JSON_UNESCAPED_UNICODE), 'vigor' => '1', 'form' => '1', 'judge' => $judge)); if ($st === '') { jm_girth_sync($t); jm_sync_work($id); } return $id; };
    $db->beginTransaction();
    foreach (array(array('ichiko', '見本 一子', 'office'), array('jiro', '見本 二郎', 'field')) as $u) jm_insert('users', array('login' => $u[0], 'name' => $u[1], 'role' => $u[2], 'hash' => '*', 'stamp' => jm_new_stamp()));
    $c1 = jm_insert('clients', array('name' => '見本台マンション管理組合（見本）', 'kana' => 'みほんだい', 'kind' => 'mansion', 'person' => '理事長', 'tel' => '000-1111-0000', 'address' => '愛知県見本市見本台1-1', 'contract' => '年1回の点検と報告書・剪定は別の見積もり', 'contract_from' => $M(-11), 'contract_to' => $D(40)));
    $c2 = jm_insert('clients', array('name' => '学校法人 見本学園（見本）', 'kana' => 'みほんがくえん', 'kind' => 'school', 'person' => '事務長', 'tel' => '000-2222-0000', 'address' => '愛知県見本市学園町2-2', 'contract' => '半年に1回の点検・台風のあとの確認', 'contract_from' => $M(-8), 'contract_to' => $M(4)));
    $c3 = jm_insert('clients', array('name' => 'くらげ製作所 見本工場（見本）', 'kana' => 'くらげせいさくしょ', 'kind' => 'factory', 'person' => '総務の担当', 'tel' => '000-3333-0000', 'contract' => '初めての点検'));
    $s1 = jm_insert('sites', array('client_id' => $c1, 'name' => '見本台マンション 敷地', 'address' => '愛知県見本市見本台1-1', 'every' => 'y1', 'start_on' => $M(-11), 'state' => 'use', 'note' => '車は裏門から。管理人室にひと声かけてから始める。'));
    $s2 = jm_insert('sites', array('client_id' => $c2, 'name' => '見本学園 校庭と正門', 'address' => '愛知県見本市学園町2-2', 'every' => 'm6', 'start_on' => $M(-8), 'state' => 'use', 'note' => '登下校の時間は、枝を落とす作業をしない。'));
    $s3 = jm_insert('sites', array('client_id' => $c3, 'name' => '見本工場 外周の緑地', 'every' => '', 'state' => 'use'));
    $T = fn(int $s, string $no, string $sp, string $place, array $v = array()) => jm_insert('trees', $v + array('site_id' => $s, 'no' => $no, 'species' => $sp, 'place' => $place, 'size' => 'high', 'state' => 'live', 'near' => '[]'));
    $N = fn(string ...$k) => (string)json_encode($k);
    $a1 = $T($s1, '1', 'ケヤキ', '正門の右', array('girth' => '178', 'height' => '13', 'spread' => '9', 'planted' => '1985年ごろ', 'heavy' => 1, 'hozon' => 'no', 'near' => $N('road', 'path'), 'x' => 43, 'y' => 83));
    $a2 = $T($s1, '2', 'ソメイヨシノ', '遊び場の北', array('girth' => '142', 'height' => '8', 'spread' => '8', 'planted' => '1985年ごろ', 'heavy' => 1, 'hozon' => 'no', 'near' => $N('play', 'path'), 'x' => 14, 'y' => 57));
    $a3 = $T($s1, '3', 'クスノキ', '東の角', array('girth' => '205', 'height' => '14', 'spread' => '11', 'hozon' => 'no', 'near' => $N('neighbor', 'wire'), 'x' => 94, 'y' => 15));
    $a4 = $T($s1, '4', 'シラカシ', '駐車場の横', array('girth' => '88', 'height' => '7', 'near' => $N('park'), 'x' => 78, 'y' => 63));
    $a5 = $T($s1, '5', 'ハナミズキ', '玄関の左', array('girth' => '41', 'height' => '4', 'near' => $N('path'), 'x' => 57, 'y' => 57));
    $a6 = $T($s1, '6', 'ヤマモモ', '建物の裏', array('girth' => '96', 'height' => '6', 'near' => $N('house'), 'x' => 40, 'y' => 13));
    $a7 = $T($s1, '7', 'コニファー', '植え込みの端', array('state' => 'cut', 'removed_on' => $M(-10), 'removed_why' => '枯れたため、管理組合の決議のあとで伐採'));
    $b1 = $T($s2, '1', 'イチョウ', '正門の並木 南', array('girth' => '160', 'height' => '12', 'heavy' => 1, 'near' => $N('road', 'path'))); $b2 = $T($s2, '2', 'イチョウ', '正門の並木 北', array('girth' => '152', 'height' => '12', 'heavy' => 1, 'near' => $N('road', 'path')));
    $b3 = $T($s2, '3', 'サクラ', '校庭の西', array('girth' => '131', 'height' => '7', 'near' => $N('play'))); $b4 = $T($s2, '4', 'メタセコイア', '体育館の横', array('girth' => '190', 'height' => '16', 'near' => $N('house')));
    $e1 = $T($s3, '1', '', '北の角', array('size' => '')); $e2 = $T($s3, '2', 'クロマツ', '正門', array('hozon' => '')); $T($s3, '3', 'アラカシ', '南の緑地');
    jm_insert('works', array('tree_id' => $a7, 'kind' => 'bassai', 'state' => 'done', 'what' => '枯れた木の伐採', 'told_on' => $M(-11), 'reply' => '総会で決議', 'lic' => '市に確認・指定なし。総会の決議あり', 'plan_on' => $M(-10), 'done_on' => $M(-10), 'vendor' => 'くらげ造園（見本）', 'result' => '伐採し、根は残した'));
    // 前の年の点検
    $O = $M(-13); $V($a1, $O, 'keep', array(), array('girth' => '178', 'findings' => '目で見た範囲で、気になる所は見つかりませんでした。')); $V($a2, $O, 'watch', array('kinoko' => 's', 'shichu' => ''), array('girth' => '142', 'vigor' => '2', 'form' => '2', 'next_on' => $M(-1), 'nt' => array('kinoko' => '根元の北側に小さいキノコ1つ'), 'findings' => '根元にキノコが出ています。次の点検で広がりを見ます。')); $V($a3, $O, 'care', array('ekkyo' => 'some'), array('girth' => '203', 'nt' => array('ekkyo' => '東の枝が隣の土地へ1mほど'), 'findings' => '東側の枝が隣の土地へ出ています。剪定をお勧めします。')); $V($a4, $O, 'keep', array(), array('girth' => '87')); $V($a5, $M(-12), 'keep', array(), array('girth' => '40')); $V($a6, $O, 'keep', array(), array('girth' => '95'));
    $w = jm_one('SELECT id FROM works WHERE tree_id = ?', array($a3)); jm_update('works', (int)$w['id'], array('state' => 'done', 'told_on' => $M(-12), 'reply' => 'お願いします', 'plan_on' => $M(-11), 'done_on' => $M(-11), 'vendor' => 'くらげ造園（見本）', 'result' => '東側の枝を、境界の内側まで切り戻した'));
    // 今年の点検（6番だけまだ）
    $i1 = $V($a1, $D(-6), 'care', array('kare' => 'danger'), array('girth' => '182', 'next_on' => $M(6), 'nt' => array('kare' => '東側の高さ8mあたりに、太さ10cmほどの枯れ枝。下は歩道'), 'findings' => '歩道の上に太い枯れ枝があります。早めに取ることをお勧めします。幹と根元は、目で見た範囲で変わった所は見つかりませんでした。'));
    $i2 = $V($a2, $D(-6), 'expert', array('kinoko' => 'l', 'fukyu' => 's', 'juhi' => 's'), array('girth' => '143', 'vigor' => '3', 'form' => '2', 'nt' => array('kinoko' => '去年の1つから3つに増え、地際に広がっている', 'fukyu' => '北側に手のひらほどの穴。奥の深さは分からない'), 'findings' => 'キノコが増え、根元に穴が見えます。腐れがどこまで広がっているかは、目で見るだけでは分かりません。樹木医など専門家の診断をお勧めします。'));
    $V($a3, $D(-6), 'keep', array(), array('girth' => '207', 'findings' => '去年の剪定のあと、隣の土地へのはみ出しはありません。')); $V($a4, $D(-5), 'watch', array('neagari' => 'some', 'miki_eda' => 'na'), array('girth' => '89', 'next_on' => $M(5), 'nt' => array('neagari' => '駐車場側の舗装が2cmほど持ち上がっている', 'miki_eda' => '車が止まっていて下に入れなかった'), 'findings' => '舗装の段差が出始めています。半年後に高さを測り直します。')); $V($a5, $D(-5), 'keep', array(), array('girth' => '42'));
    $w = jm_one("SELECT id FROM works WHERE tree_id = ? AND kind = 'edauchi'", array($a1)); jm_update('works', (int)$w['id'], array('state' => 'ok', 'told_on' => $D(-4), 'reply' => 'お願いします', 'lic' => '歩道にかかるため、警察署に道路使用の許可を申請', 'plan_on' => $D(5)));
    $w = jm_one("SELECT id FROM works WHERE tree_id = ? AND kind = 'shindan'", array($a2)); jm_update('works', (int)$w['id'], array('state' => 'asked', 'told_on' => $D(-4), 'what' => '根元の腐れの広がりを調べる診断（機器を使うかは診断する人と決める）'));
    foreach (array($b1, $b2, $b3) as $t) $V($t, $M(-7), 'keep', $t === $b3 ? array('kiretsu' => 'na') : array()); $V($b4, jm_add_days($M(-5), -12), 'keep'); $V($b3, $D(-20), 'urgent', array('bura' => 'danger', 'kare' => ''), array('kind' => 'arashi', 'nt' => array('bura' => '校庭側の枝が折れて引っかかっている'), 'findings' => '強風のあとの確認で、折れた枝が引っかかっているのを見つけました。下に入らないようにして、当日に取りました。'));
    $w = jm_one("SELECT id FROM works WHERE tree_id = ? AND kind = 'oukyu'", array($b3)); jm_update('works', (int)$w['id'], array('state' => 'done', 'told_on' => $D(-20), 'reply' => 'お願いします', 'done_on' => $D(-20), 'vendor' => '見本 二郎', 'result' => '下を囲い、引っかかった枝を取った'));
    $V($b1, $D(-1), 'keep', array('yure' => '', 'shichu' => ''), array('status' => 'draft', 'draft_by' => 'AI の窓口', 'user_id' => null, 'findings' => '担当のメモから作った下書き。揺らぎと支柱は、メモに書かれていないので空けています。'));
    $P('site', $s1, 'plan', '配置図（見本）'); $P('insp', $i1, 'kare', '東側の枯れ枝'); $P('insp', $i2, 'neck', '根元の北側'); $P('tree', $a1, 'zen', '全体・南から');
    $f = substr($D(-6), 0, 7) . '-01'; $x = jm_month_end($D(-6)); jm_report_save($s1, $f, $x, array('draft' => '今回は5本を点検しました。正門の右のケヤキに、歩道の上へ伸びた太い枯れ枝があります。遊び場の北のソメイヨシノは、根元のキノコが去年より増えているため、専門家の診断をお勧めします。建物の裏のヤマモモは、まだ点検していません。', 'draft_by' => 'AI の窓口'));
    $db->commit();
}
