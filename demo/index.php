<?php
// デモのトップ：Kurage 樹木点検台帳 の説明。台帳の画面は kjumoku.php
$base = is_file(__DIR__ . '/kjumoku_seido.php') ? __DIR__ : dirname((string)$_SERVER['SCRIPT_FILENAME']);
require $base . '/kjumoku_seido.php';
function jm_disclaimer_lp(): string { return 'この台帳は、目で見て分かる範囲の点検の記録です。木が倒れないことの証明ではなく、樹木医などの専門家の診断の代わりにもなりません。'; }
$url = 'https://proto.exbridge.jp/kjumoku/';
$title = '樹木の点検の管理システム｜1本ごとの台帳・点検の記録・写真・剪定と伐採の履歴・点検の報告書（Kurage 樹木点検台帳）';
$desc = '造園会社のための、樹木の点検の管理システムのデモです。マンション・学校・工場の敷地の木を1本ずつ登録し、枯れ枝・キノコ・傾きなどの点検、判定と次にすること、写真、剪定や診断の履歴、お客様への点検の報告書まで。スマホで現地から記録できます。';
$share = '【Kurage 樹木点検台帳】造園会社が、マンション・学校・工場の敷地の木を1本ずつ点検して報告するシステムのデモ。スマホで記録、専門家の診断に回す木も分けて残し、点検の報告書まで。';
$faq = array(
    array('マンションや工場の木にも、国の指針の点検が義務づけられていますか？', 'いいえ。国土交通省の指針（案）は都市公園の樹木、街路樹のガイドラインは道路の木が対象です。この台帳は、点検の項目と記録のしかたを参考にしています。敷地の木をどう点検するかは、お客様との契約で決めます。'),
    array('点検は、どのくらいの間隔で行えばよいですか？', '都市公園の指針に回数の数は書かれていません。この台帳では、契約に合わせて場所ごと・木ごとに間隔を入れ、そこから次の期限を出します。間隔が空の木は「未確認」と出ます。'),
    array('倒れない木かどうかが分かりますか？', '分かりません。目で見て分かる範囲の記録を残すシステムです。腐れの広がりや倒れるおそれの程度は、樹木医など専門の技術を持つ人の診断に回します。台帳には、診断に回したこと、返事、診断の結果を残せます。'),
    array('見ていない項目は、報告書でどうなりますか？', '「未確認」と印刷します。「なし」にはなりません。車が止まっていて見えなかったときなどは「見られない」と理由を残せます。'),
    array('現場の担当と事務で、使う人を分けられますか？', '1人ずつ登録し、事務と現場担当に分けます。現場担当は点検の記録と、決まった手入れの完了だけを入れられます。辞めた人を停止すると、開いたままの画面も次の操作で止まります。'),
    array('AI から使えますか？', 'Claude などから読む MCP の窓口があります。期限・木・点検・手入れを読み、点検の記録と報告書のまとめの下書きを作れます。下書きは、人が画面で確かめるまで記録にも報告書にもなりません。お客様の連絡先と住所は、窓口から出しません。'),
);
$ld = array('@context' => 'https://schema.org', '@graph' => array(
    array('@type' => 'WebPage', 'name' => $title, 'url' => $url, 'description' => $desc, 'inLanguage' => 'ja'),
    array('@type' => 'SoftwareApplication', 'name' => 'Kurage 樹木点検台帳', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web（PHP）', 'url' => $url, 'image' => $url . 'kjumoku-ogp.png', 'description' => $desc, 'publisher' => array('@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/')),
    array('@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => array('@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $q[1])), $faq)),
    array('@type' => 'BreadcrumbList', 'itemListElement' => array(array('@type' => 'ListItem', 'position' => 1, 'name' => 'デモ一覧', 'item' => 'https://proto.exbridge.jp/'), array('@type' => 'ListItem', 'position' => 2, 'name' => 'Kurage 樹木点検台帳', 'item' => $url))),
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
<meta property="og:url" content="<?= e($url) ?>"><meta property="og:image" content="<?= e($url) ?>kjumoku-ogp.png"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="<?= e($url) ?>kjumoku-ogp.png">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<style>
:root{--b:#4a7c2c;--bd:#2f5518;--ink:#1b2329;--mut:#55626c;--line:#dde6d4;--paper:#f8faf4}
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
.eyebrow{display:inline-block;background:#eaf2e0;color:var(--bd);border-radius:99px;padding:4px 12px;font-size:12.5px;font-weight:900}
h1{font-size:clamp(25px,5.4vw,40px);line-height:1.35;margin:12px 0}
.lead{color:var(--mut);font-size:16.5px;margin:0 0 14px}
.mascot{width:240px;height:auto;object-fit:contain;justify-self:center}
.btns{display:flex;gap:10px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;gap:6px;background:var(--b);color:#fff;font-weight:900;text-decoration:none;padding:13px 24px;border-radius:999px;border:0;font-size:16px;font-family:inherit;cursor:pointer}
.btn.ghost{background:#fff;color:var(--bd);border:1.5px solid var(--b)}
.pshare{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 18px}
.pshare .btn{padding:7px 15px;font-size:13.5px;background:#fff;color:var(--ink);border:1.5px solid #c5dab2}
.pshare .btn.xb{background:#1b2329;color:#fff;border-color:#1b2329}.pshare .ok{font-size:13px;color:var(--bd);font-weight:800}
.hint{font-size:13px;color:var(--mut);margin-top:8px}
section{padding:22px 0}
h2{font-size:23px;margin:0 0 12px}
h3{font-size:17px;margin:0 0 6px}
.grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px 20px;box-shadow:0 1px 2px rgba(20,40,25,.04);min-width:0}
.card p{margin:0;font-size:15px;color:#2c373f}
.tag{display:inline-block;font-size:12px;font-weight:900;color:var(--bd);background:#eaf2e0;border-radius:99px;padding:2px 10px;margin-bottom:8px}
.rule{border-left:6px solid var(--b)}
.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch}
table{border-collapse:collapse;width:100%;font-size:14.5px;background:#fff}th,td{border:1px solid var(--line);padding:8px 10px;text-align:left;vertical-align:top}th{background:#edf4e5}
.steps{counter-reset:s;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.steps .card::before{counter-increment:s;content:counter(s);display:inline-flex;width:30px;height:30px;border-radius:50%;background:var(--b);color:#fff;font-weight:900;align-items:center;justify-content:center;margin-bottom:8px}
details{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 16px;margin:0 0 10px}
summary{font-weight:800;cursor:pointer}details p{margin:8px 0 0;color:#2c373f}
footer{padding:26px 0 36px;text-align:center;font-size:13px;color:var(--mut)}footer a{color:var(--mut)}
@media(max-width:820px){.hero,.grid3,.grid2,.steps{grid-template-columns:minmax(0,1fr)}.mascot{width:150px}}</style><?php if (($_SERVER['HTTP_HOST'] ?? '') === 'proto.exbridge.jp'): ?><script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script><?php endif; ?></head><body>
<header><div class="wrap"><a class="brand" href="./"><img class="brand-mark" src="https://exbridge.jp/images/logo-mark-128.png" width="32" height="32" alt="株式会社エクスブリッジ">Kurage 樹木点検台帳</a></div></header>
<main class="wrap">
<div class="hero">
  <div>
    <span class="eyebrow">敷地の木の点検を仕事にする造園会社の方へ</span>
    <h1>樹木の点検を、1本ごとの台帳からお客様への報告書まで。</h1>
    <p class="lead">マンション・学校・工場の木に番号を付けて登録すると、点検の期限が一覧に並びます。現場はスマホで枯れ枝・キノコ・傾き・支柱などを選んで写真を付け、次にすることを決めます。剪定・伐採・専門家の診断の履歴も、木ごとに残ります。</p>
    <div class="pshare">
      <a class="btn xb" target="_blank" rel="noopener" href="https://x.com/intent/post?<?= e(http_build_query(array('text' => $share, 'url' => $url . '#ref=x-share-kjumoku'))) ?>">𝕏 Xで共有</a>
      <button class="btn cp" type="button" data-copy="<?= e($share . "\n" . $url . '#ref=copy-kjumoku') ?>">紹介文とURLをコピー</button>
      <span class="ok" hidden>コピーしました</span>
    </div>
    <div class="btns"><a class="btn" href="kjumoku.php">デモを開く</a> <a class="btn xb" href="https://kappstore.exbridge.jp/app.php?id=bb87c9dbf736e87b#ref=kjumoku-demo">導入版を見る</a></div>
    <p class="hint">架空の造園会社と、マンション・学校・工場の木の見本が入っています。あなた専用で、2日で消えます。現場担当の画面にも切り替えられます。</p>
  </div>
  <img class="mascot" src="kjumoku-mascot.png" width="240" height="240" alt="Kurage のマスコット">
</div>
<section><h2>できること</h2><div class="grid3">
  <div class="card"><span class="tag">台帳</span><h3>1本ごとの木の台帳</h3><p>番号・樹種・場所・幹周・樹高・近くにあるもの・写真を残します。敷地の図面に番号の印を置けます。</p></div>
  <div class="card"><span class="tag">点検</span><h3>スマホで順に点検</h3><p>枝・幹・根元・支柱の14項目を大きなボタンで選び、保存すると次の木が開きます。前の点検の所見も並びます。</p></div>
  <div class="card"><span class="tag">判定</span><h3>次にすることを決める</h3><p>続ける・経過を見る・手入れを提案・専門家の診断に回す・急いで対応、の5つから選びます。重い所見に軽い判定を付けると、理由の記入を求めます。</p></div>
  <div class="card"><span class="tag">履歴</span><h3>剪定・伐採・診断を追う</h3><p>お客様に伝えた日、返事、手続きの確かめ、終わった日と結果を、木ごとにつなげて残します。</p></div>
  <div class="card"><span class="tag">報告</span><h3>点検の報告書</h3><p>判定のまとめ、木の一覧、位置の図、木ごとの所見と写真を1つに印刷します。見ていない項目は「未確認」と出ます。</p></div>
  <div class="card"><span class="tag">期限</span><h3>次の点検を忘れない</h3><p>契約の間隔と、点検で決めた「次に見る日」の早いほうを期限にします。過ぎた・近い・未確認の木が先に並びます。</p></div>
</div></section>
<section><h2>決まりと出どころ</h2><div class="scroll-x"><table><tr><th>決まり</th><th>中身</th><th>出どころ</th></tr><?php foreach (jm_rule_rows() as $r): ?><tr><td><b><?= e($r[0]) ?></b></td><td><?= e($r[1]) ?></td><td><?= e($r[2]) ?></td></tr><?php endforeach; ?></table></div>
<p class="hint">確かめた日 <?= e(JM_CHECKED_ON) ?>。<?= e(jm_disclaimer_lp()) ?></p></section>
<section><h2>よくある質問</h2><?php foreach ($faq as $q): ?><details><summary><?= e($q[0]) ?></summary><p><?= e($q[1]) ?></p></details><?php endforeach; ?></section>
</main>
<footer>株式会社エクスブリッジ　<a href="https://exbridge.jp/">exbridge.jp</a></footer>
<script>document.querySelectorAll('.cp').forEach(function(b){b.addEventListener('click',function(){navigator.clipboard.writeText(b.dataset.copy).then(function(){var o=b.parentNode.querySelector('.ok');o.hidden=false;setTimeout(function(){o.hidden=true},2000)})})})</script>
</body></html>
