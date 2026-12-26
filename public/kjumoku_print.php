<?php
/**
 * Kurage 樹木点検台帳 — 印刷（独自の書式）。お客様への点検の報告書・1本の木の台帳・点検の用紙。
 * 社内のメモ・現場への連絡・お客様の連絡先は、報告書に出さない。現場への連絡は、現場で使う点検の用紙だけに出す。
 * 押さなかった項目は「未確認」と印刷し、所見が無いようには書かない。
 * MIT License / (c) 株式会社エクスブリッジ
 */
function jm_print_head(string $title, bool $land = false): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin'); header('X-Frame-Options: SAMEORIGIN');
    if (!JM_DEMO) header('X-Robots-Tag: noindex');
    $w = $land ? '277mm' : '190mm';
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . (!JM_DEMO ? '<meta name="robots" content="noindex">' : '') . '<title>' . h($title) . '</title><style>'
       . '@page{size:A4 ' . ($land ? 'landscape' : 'portrait') . ';margin:10mm}*{box-sizing:border-box}body{margin:0;font-family:"Hiragino Sans","Noto Sans JP","Noto Sans CJK JP","Yu Gothic",sans-serif;color:#000;font-size:9.5pt;line-height:1.5;background:#ecf0e6}'
       . '.sheet{background:#fff;max-width:' . $w . ';margin:12px auto;padding:9mm;box-shadow:0 1px 4px rgba(0,0,0,.15)}h1{font-size:15pt;text-align:center;margin:0 0 3mm;letter-spacing:.08em}h2{font-size:11pt;margin:4mm 0 2mm;border-left:4px solid #4a7c2c;padding-left:2mm;break-after:avoid}'
       . 'table{border-collapse:collapse;width:100%;margin:0 0 3mm}tr{break-inside:avoid}th,td{border:1px solid #000;padding:1.2mm 1.6mm;vertical-align:top;text-align:left;word-break:break-word}th{background:#eaf2e0;font-weight:700;font-size:8.5pt}thead{display:table-header-group}'
       . '.un{font-weight:700;text-decoration:underline}.foot{font-size:8pt;color:#333;margin-top:3mm;border-top:1px solid #999;padding-top:2mm}.bar{max-width:' . $w . ';margin:10px auto 0;display:flex;gap:8px;flex-wrap:wrap;padding:0 6px}.bar button,.bar a{font-size:14px;padding:7px 14px;border-radius:8px;border:1px solid #4a7c2c;background:#fff;color:#2f5518;text-decoration:none;cursor:pointer}'
       . '.to{font-size:12pt;border-bottom:1px solid #000;display:inline-block;padding:0 8mm 1mm 0;margin-bottom:2mm}.from{text-align:right;font-size:9.5pt}.box{border:1px solid #000;padding:2mm 3mm;margin:0 0 3mm;white-space:pre-wrap}.ph{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:3mm;margin:0 0 3mm}.ph figure{margin:0;break-inside:avoid}.ph img{width:100%;height:42mm;object-fit:contain;background:#f2f4f3;border:1px solid #999}.ph figcaption{font-size:8pt}'
       . '.map{position:relative;border:1px solid #999;margin:0 0 3mm;break-inside:avoid;max-width:170mm}.map img,.map .blank{display:block;width:100%}.map .blank{aspect-ratio:3/2;background:linear-gradient(#ccd6c2 1px,transparent 1px) 0 0/100% 10%,linear-gradient(90deg,#ccd6c2 1px,transparent 1px) 0 0/6.666% 100%}.pin{position:absolute;transform:translate(-50%,-50%);min-width:6mm;text-align:center;white-space:nowrap;font-size:8.5pt;font-weight:900;line-height:1.3;padding:.4mm 1.4mm;border-radius:99px;border:1.5px solid #333;background:#fff;color:#000;-webkit-print-color-adjust:exact;print-color-adjust:exact}.pin.s-ng,.pin.s-over{background:#000;color:#fff;border-color:#000}.pin.s-near{border-width:3px}.pin.s-unknown{border-style:dashed}.nw{white-space:nowrap}'
       . '@media print{body{background:#fff}.sheet{box-shadow:none;margin:0;padding:0;max-width:none}.bar{display:none}th{-webkit-print-color-adjust:exact;print-color-adjust:exact}}@media(max-width:760px){.sheet{padding:4mm;margin:6px}.scroll{overflow-x:auto}.scroll table{min-width:640px}.ph{grid-template-columns:repeat(2,minmax(0,1fr))}}'
       . '</style></head><body>';
}
function jm_print_bar(string $more = ''): void { echo '<div class="bar"><button onclick="print()">印刷する</button>' . $more . '<a href="' . h(jm_u()) . '">台帳に戻る</a></div><div class="sheet">'; }
function jm_print_foot(string $more = ''): void { echo '<p class="foot">' . ($more !== '' ? h($more) . '<br>' : '') . h(jm_disclaimer()) . '</p></div></body></html>'; }
function jm_un(string $s, string $w = '未確認'): string { return $s !== '' ? nl2br(h($s)) : '<span class="un">' . h($w) . '</span>'; }
function jm_ptable(array $head, array $rows, string $empty): string
{
    if (!$rows) return '<p>' . h($empty) . '</p>';
    $o = '<div class="scroll"><table><thead><tr>'; foreach ($head as $x) $o .= '<th>' . h($x) . '</th>'; $o .= '</tr></thead><tbody>';
    foreach ($rows as $r) { $o .= '<tr>'; foreach ($r as $c) $o .= '<td>' . $c . '</td>'; $o .= '</tr>'; } return $o . '</tbody></table></div>';
}
function jm_page_print(int $id): void
{
    $f = jm_get_s('f'); $s = jm_site_rows('s.id = ' . jm_get_i('site'))[0] ?? null;
    if ($f === 'walk' && $s) { jm_print_walk($s); return; }
    if (!jm_office()) { jm_404('この印刷は、事務の人だけが開けます', 403); return; }
    if ($f === 'report' && $s) { $a = jm_date(jm_get_s('from')); $b = jm_date(jm_get_s('to')); if ($a !== '' && $b !== '' && $a <= $b) { jm_print_report($s, $a, $b); return; } }
    if ($f === 'tree' && ($t = jm_tree($id))) { jm_print_tree($t); return; }
    jm_404('印刷するものが見つかりません');
}
function jm_print_from(): string { return '<p class="from">' . h(JM_ORG_NAME) . (JM_ORG_TEL !== '' ? '　' . h(JM_ORG_TEL) : '') . (JM_ORG_NOTE !== '' ? '<br>' . h(JM_ORG_NOTE) : '') . '<br>作成日 ' . h(jm_today()) . '</p>'; }
/** 図面（印刷用）。印の濃さで判定を分ける（白黒で刷っても分かるように）。 */
function jm_print_map(int $site): string
{
    $ts = array_filter(jm_trees($site), fn($t) => $t['x'] !== null && $t['state'] === 'live'); $f = jm_map_file($site); if (!$ts) return '';
    $o = '<h2>木の位置</h2><div class="map">' . ($f ? '<img src="' . h(jm_u('file', array('id' => $f['id']))) . '" alt="">' : '<div class="blank"></div>'); foreach ($ts as $t) { $v = jm_last_insp((int)$t['id']); $o .= '<span class="pin s-' . ($v ? jm_judges()[$v['judge']][1] ?? 'unknown' : 'unknown') . '" style="left:' . (float)$t['x'] . '%;top:' . (float)$t['y'] . '%">' . h($t['no']) . '</span>'; }
    return $o . '</div><p>黒の印＝専門家の診断・急ぎの対応　太い枠＝経過を見る・手入れを提案　細い枠＝いまの手入れを続ける　点線＝まだ点検していない（作成日の時点）</p>';
}
/** 項目ごとの所見。未確認・見られないも、そのまま出す。 */
function jm_print_items(array $v): string
{
    $ck = jm_json($v['checks']); $nt = jm_json($v['notes']); $rows = array();
    foreach (jm_items() as $k => $x) { $m = (string)($ck[$k] ?? ''); $c = $x['c'][$m] ?? null; $rows[] = array(h($x['t']), ($c ? '<b>' . h($c[0]) . '</b>' : ($m === 'none' ? 'なし' : '<span class="un">' . ($m === 'na' ? '見られない' : '未確認') . '</span>')) . (isset($nt[$k]) ? '<br>' . nl2br(h($nt[$k])) : ''), $c && $c[1] !== '' ? h($c[1]) : '—'); }
    $rows[] = array('樹勢', jm_un(jm_vigor()[$v['vigor']] ?? ''), '—'); $rows[] = array('樹形', jm_un(jm_form()[$v['form']] ?? ''), '—'); return jm_ptable(array('見た項目', '所見', '参考の段階'), $rows, '');
}
function jm_print_works(array $a): string { return jm_ptable(array('種類', 'すること・したこと', '進み具合'), array_map(fn($w) => array(h(jm_work_kinds()[$w['kind']][0] ?? '') . ($w['grade'] !== '' ? '<br>診断の区分：' . h(jm_grades()[$w['grade']]) : ''), nl2br(h($w['what'])) . ($w['result'] !== '' ? '<br>結果：' . nl2br(h($w['result'])) : ''), h(jm_work_states()[$w['state']] ?? '') . '<br><span class="nw">' . h($w['state'] === 'done' ? $w['done_on'] : ($w['plan_on'] !== '' ? '予定 ' . $w['plan_on'] : '')) . '</span>'), $a), '記録はありません。'); }
function jm_print_photos(string $o, int $id, string $d = ''): string { $r = ''; foreach (jm_files($o, $id, true) as $f) if ($f['mime'] === 'image/jpeg') $r .= '<figure><img src="' . h(jm_u('file', array('id' => $f['id']))) . '" alt=""><figcaption>' . h(trim($d . ' ' . $f['caption'])) . '</figcaption></figure>'; return $r !== '' ? '<div class="ph">' . $r . '</div>' : ''; }
function jm_print_report(array $s, string $a, string $b): void
{
    $m = jm_report_data((int)$s['id'], $a, $b); jm_print_head('樹木の点検の報告 ' . $s['name'] . ' ' . $a); jm_print_bar(); echo '<h1>樹木の点検の報告書</h1><div class="to">' . h($s['cname']) . '　様</div>' . jm_print_from() . '<table><tr><th style="width:42mm">場所</th><td>' . h($s['name']) . ($s['address'] !== '' ? '（' . h($s['address']) . '）' : '') . '</td></tr><tr><th>報告の期間</th><td>' . h($a) . ' 〜 ' . h($b) . '</td></tr><tr><th>点検した木</th><td><b>' . $m['seen'] . ' 本</b>（目で見る点検。機器を使う診断はしていません）</td></tr></table>'; if (($m['report']['comment'] ?? '') !== '') echo '<div class="box">' . h($m['report']['comment']) . '</div>';
    $j = array(); foreach (jm_judges() as $k => $x) $j[] = array('<b>' . h($x[0]) . '</b>', $m['judge'][$k] . ' 本', h($x[2])); echo '<h2>判定のまとめ</h2>' . jm_ptable(array('判定（次にすること）', '本数', '中身'), $j, '') . ($m['blank'] ? '<p><span class="un">未確認・見られなかった項目が、のべ ' . $m['blank'] . ' あります</span>（木ごとの表に出しています）。</p>' : '');
    $no = array_filter($m['trees'], fn($x) => !$x['v'] && $x['t']['state'] === 'live'); if ($no) echo '<p><span class="un">この期間に点検していない木：' . count($no) . ' 本</span>（' . h(implode('、', array_map(fn($x) => jm_tname($x['t']), $no))) . '）。いまのようすは分かりません。</p>';
    echo '<h2>木の一覧</h2>' . jm_ptable(array('番号・樹種', '場所', '幹周', '判定', '所見', '次に見る日'), array_map(function ($x) { $t = $x['t']; $v = $x['v']; $d = jm_due($t); return array('<b>' . h(jm_tname($t)) . '</b>', h($t['place']), $v && $v['girth'] !== '' ? '<span class="nw">' . h($v['girth']) . ' cm</span>' . ($x['prev'] && $x['prev']['girth'] !== '' ? '<br><span class="nw">（前 ' . h($x['prev']['girth']) . '）</span>' : '') : ($t['girth'] !== '' ? h($t['girth']) . ' cm' : '—'), $v ? h(jm_judges()[$v['judge']][0]) . '<br><span class="nw">' . h($v['done_on']) . '</span>' : ($t['state'] !== 'live' ? h(jm_states()[$t['state']]) . '<br><span class="nw">' . h($t['removed_on']) . '</span>' : '<span class="un">点検していない</span>'), $v ? h(implode('、', $x['r']['found']) ?: $x['r']['text']) : '—', $t['state'] !== 'live' ? '—' : ($d['st'] === 'unknown' ? '<span class="un">未確認</span>' : '<span class="nw">' . h($d['date'] ?: '—') . '</span>')); }, $m['trees']), '木はありません。') . jm_print_map((int)$s['id']);
    foreach ($m['trees'] as $x) {
        $t = $x['t']; $v = $x['v']; if (!$v && !$x['done'] && !$x['open']) continue; $r = $x['r'] ?? array('found' => array(), 'na' => array(), 'blank' => array()); $list = array_merge($x['open'], $x['done']);
        echo '<h2>' . h(jm_tname($t)) . ($t['place'] !== '' ? '（' . h($t['place']) . '）' : '') . '</h2>';
        if ($v) echo '<table><tr><th style="width:42mm">点検した日・人</th><td>' . h($v['done_on'] . '　' . $v['person'] . '　' . (jm_insp_kinds()[$v['kind']] ?? '')) . '</td></tr><tr><th>判定</th><td><b>' . h(jm_judges()[$v['judge']][0]) . '</b>' . ($v['why'] !== '' ? '<br>理由：' . nl2br(h($v['why'])) : '') . ($x['prev'] ? '<br>前の点検（' . h($x['prev']['done_on']) . '）：' . h(jm_judges()[$x['prev']['judge']][0] ?? '') : '') . '</td></tr></table>' . ($v['findings'] !== '' ? '<div class="box">' . h($v['findings']) . '</div>' : '') . jm_print_items($v) . jm_print_photos('insp', (int)$v['id'], $v['done_on']);
        if ($list) { echo jm_print_works($list); foreach ($list as $w) echo jm_print_photos('work', (int)$w['id'], $w['done_on']); }
    }
    jm_print_foot('「参考の段階」（B・C・D）は、国土交通省「都市公園の樹木の点検・診断に関する指針（案）参考資料」の外観の評価基準のうち、選んだ所見に当たるものです。木の総合判定ではありません。この指針は都市公園の樹木を対象にしたもので、この敷地の木に点検を義務づけるものではありません。');
}
/** 1本の木の台帳（社内の控え・お客様への写しの両方に使えるよう、社内のメモと現場への連絡は出さない）。 */
function jm_print_tree(array $t): void
{
    $id = (int)$t['id']; jm_print_head('木の台帳 ' . $t['sname'] . ' ' . jm_tname($t)); jm_print_bar(); echo '<h1>木の台帳　' . h(jm_tname($t)) . '</h1><p>' . h($t['sname']) . '　' . h($t['place']) . '　作成日 ' . h(jm_today()) . '　' . h(JM_ORG_NAME) . '</p><table><tr><th>樹種</th><td>' . jm_un($t['species']) . '</td><th>高さの区分</th><td>' . jm_un(jm_sizes()[$t['size']] ?? '') . '</td></tr><tr><th>幹周（地上1.2m）</th><td>' . jm_un($t['girth'] !== '' ? $t['girth'] . ' cm' : '') . '</td><th>樹高・枝張り</th><td>' . jm_un($t['height'] !== '' ? $t['height'] . ' m' : '') . '・' . jm_un($t['spread'] !== '' ? $t['spread'] . ' m' : '') . '</td></tr><tr><th>植えた年</th><td>' . jm_un($t['planted']) . '</td><th>保存樹など</th><td>' . jm_un(jm_hozon()[$t['hozon']] ?? '') . '</td></tr><tr><th>近くにあるもの</th><td>' . jm_un(jm_near_text($t)) . '</td><th>木の状態</th><td>' . h(jm_states()[$t['state']] . ' ' . $t['removed_on']) . '</td></tr></table>';
    $vs = jm_all("SELECT * FROM insps WHERE tree_id = ? AND status = '' ORDER BY done_on DESC, id DESC", array($id)); echo '<h2>点検の履歴</h2>' . jm_ptable(array('点検した日', '点検した人', '幹周', '判定', '所見', '説明'), array_map(function ($v) { $r = jm_result($v); return array('<span class="nw">' . h($v['done_on']) . '</span>', h($v['person']), $v['girth'] !== '' ? h($v['girth']) . ' cm' : '—', h(jm_judges()[$v['judge']][0] ?? ''), h(implode('、', $r['found']) ?: $r['text']) . ($r['found'] && ($r['blank'] || $r['na']) ? '<br><span class="un">未確認・見られない ' . (count($r['blank']) + count($r['na'])) . '</span>' : ''), nl2br(h($v['findings']))); }, $vs), '点検の記録はありません。') . '<h2>手入れ・診断・経過の履歴</h2>' . jm_print_works(jm_works(0, $id, false)); echo jm_print_photos('tree', $id); jm_print_foot();
}
/** 現場へ持っていく点検の用紙。前の判定と所見を付け、書き込む欄を空ける。 */
function jm_print_walk(array $s): void
{
    jm_print_head('点検の用紙 ' . $s['name'], true); jm_print_bar(); echo '<h1>点検の用紙　' . h($s['name']) . '</h1><p>' . h(JM_ORG_NAME) . '　作成日 ' . h(jm_today()) . '　点検した日（　　　　年　　月　　日）　点検した人（　　　　　　　　）</p>' . ($s['note'] !== '' ? '<div class="box">' . h($s['note']) . '</div>' : '');
    echo jm_ptable(array('番号・樹種', '場所', '前の判定・所見', '枝（枯れ・折れ・張り出し）', '幹（揺らぎ・傾き・亀裂・キノコ・腐れ）', '根元・支柱', '幹周 cm', '判定・写真'), array_map(function ($t) { $v = jm_last_insp((int)$t['id']); $r = $v ? jm_result($v) : null; return array('<b>' . h(jm_tname($t)) . '</b>' . ((int)$t['heavy'] ? '<br>重点' : ''), h($t['place']) . ($t['note'] !== '' ? '<br>' . nl2br(h($t['note'])) : ''), $v ? h($v['done_on'] . ' ' . (jm_judges()[$v['judge']][0] ?? '')) . '<br>' . h(implode('、', $r['found'])) : '<span class="un">まだ点検していない</span>', '<br><br>', '', '', '', ''); }, jm_trees((int)$s['id'], true)), '点検中の木はありません。') . '<p>幹を押す前に、上の枝を見る。傾いた木・割れた木は押さずに離れる。見ていない欄は空けたままにする（「なし」と書かない）。</p>'; jm_print_foot();
}
