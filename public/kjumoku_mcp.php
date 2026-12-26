<?php
/**
 * Kurage 樹木点検台帳 — MCP サーバー（手元の PC に置くブリッジ・1ファイル・依存ライブラリなし）。
 *
 * サーバーに置いた kjumoku.php の AI の窓口（?api=mcp）を、HTTPS 越しに Claude Code / Claude Desktop / Codex などの AI につなぐ。
 * AI ができるのは、読むこと（概要・場所・木と点検・期限・手入れと対応・報告書の材料・決まり）と、点検の記録と報告書のまとめの下書きを作ることだけ。
 * 下書きは人が台帳の画面で確かめるまで、記録・期限・報告・手入れの一覧に入らない。登録・変更・削除はできない。
 * お客様の連絡先と住所・社内のメモ・現場への連絡・写真・使う人の一覧は、サーバーの側で出さない。
 *
 * サーバー側の準備: kjumoku_config.php に合言葉を入れる（未定義・空なら窓口は閉じている）
 *   define('JM_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
 *
 * 手元の PC での登録（Claude Code）:
 *   claude mcp add kjumoku \
 *     -e KJUMOKU_URL=https://example.co.jp/jumoku/kjumoku.php \
 *     -e KJUMOKU_TOKEN=（サーバーに入れた合言葉） \
 *     -- php /path/to/kjumoku_mcp.php
 *
 * プロトコル: MCP stdio transport（JSON-RPC 2.0・1行1メッセージ）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$URL = getenv('KJUMOKU_URL') ?: '';
$TOKEN = getenv('KJUMOKU_TOKEN') ?: '';

if ($URL === '' || $TOKEN === '') {
    fwrite(STDERR, "KJUMOKU_URL と KJUMOKU_TOKEN を環境変数で渡してください。\n例: claude mcp add kjumoku -e KJUMOKU_URL=https://example.co.jp/jumoku/kjumoku.php -e KJUMOKU_TOKEN=xxxx -- php " . __FILE__ . "\n");
    exit(1);
}
if (stripos($URL, 'https://') !== 0 && stripos($URL, 'http://127.0.0.1') !== 0 && stripos($URL, 'http://localhost') !== 0) {
    fwrite(STDERR, "KJUMOKU_URL は https:// で指定してください（合言葉とお客様の情報が平文で流れるため）。\n");
    exit(1);
}

function jm_api(string $cmd, array $args): array
{
    $ch = curl_init($GLOBALS['URL'] . (strpos($GLOBALS['URL'], '?') === false ? '?' : '&') . 'api=mcp');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['cmd' => $cmd, 'args' => $args], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-KJUMOKU-Token: ' . $GLOBALS['TOKEN']],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false) { return [false, 'サーバーにつながりません: ' . $err]; }
    $j = json_decode((string)$body, true);
    if (!is_array($j)) { return [false, 'API の応答が JSON ではありません（HTTP ' . $code . '）。KJUMOKU_URL が kjumoku.php を指しているか確かめてください。']; }
    if (empty($j['ok'])) { return [false, (string)($j['error'] ?? 'エラー（HTTP ' . $code . '）')]; }
    return [true, json_encode($j['result'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)];
}

$S = fn(array $props, array $req = []) => ['type' => 'object', 'properties' => $props ?: new stdClass(), 'required' => $req];
$int = fn(string $d) => ['type' => 'integer', 'description' => $d];
$str = fn(string $d) => ['type' => 'string', 'description' => $d];
$en = fn(array $e, string $d) => ['type' => 'string', 'enum' => $e, 'description' => $d];
$T = [
    'summary' => ['概要：場所と木の数、期限を過ぎた・近い・未確認の木、終わっていない手入れ、急ぎと専門家の診断待ち、返事待ち、AI の下書きの数。', $S([])],
    'sites' => ['場所の一覧（お客様の名前・点検の間隔・期限の数）。連絡先と住所は出さない。', $S([])],
    'trees' => ['1つの場所の木の一覧（番号・樹種・幹周・最後の判定・期限）。', $S(['site_id' => $int('場所の id')], ['site_id'])],
    'tree' => ['1本の木の点検の記録と、手入れ・診断・経過の履歴。', $S(['tree_id' => $int('木の id')], ['tree_id'])],
    'due' => ['点検の期限を過ぎた・近い・未確認の木。', $S(['site_id' => $int('場所の id。省くと全部')])],
    'works' => ['手入れと対応。初めは終わっていないものだけ。', $S(['site_id' => $int('場所の id。省くと全部'), 'include_done' => ['type' => 'boolean', 'description' => '終わったものも読む']])],
    'report' => ['1つの場所の、期間の報告書の材料（木ごとの点検・終わった手入れ・残っている対応）。', $S(['site_id' => $int('場所の id'), 'from' => $str('期間の始まり（2026-04-01）'), 'to' => $str('期間の終わり')], ['site_id', 'from', 'to'])],
    'draft_inspection' => ['点検の記録の下書きを作る。人が台帳の画面で確かめるまで記録にならない。見ていない項目は推し量らず、checks に入れない（未確認のまま残る）。写真だけから腐れの範囲や倒れるおそれを決めない。', $S(['tree_id' => $int('木の id'), 'done_on' => $str('点検した日（2026-04-01・今日まで）'), 'person' => $str('点検した人'), 'kind' => $en(['teiki', 'nichijo', 'arashi', 'irai'], 'teiki=定期・nichijo=手入れのついで・arashi=台風などの前後・irai=お客様の依頼'), 'girth' => $str('幹周 cm（測ったときだけ）'),
        'checks' => ['type' => 'object', 'description' => '見た項目だけ。none=なし・na=見られない・所見があるときは項目ごとの値。kare=枯れ枝(some/danger=人や車の上の太い枯れ枝) bura=ぶら下がった枝(danger) miki_eda=枝の張り出し(some) ekkyo=隣の土地・電線へのはみ出し(some) yure=幹の揺らぎ(s=少し/l=根元から) katamuki=傾き(s=根元に変化なし/l=根元の土に割れ・盛り上がり) kiretsu=亀裂(s=小/l=大) kinoko=キノコ(s=ある/l=腐らせる力の強い種類・腐れが大きい) fukyu=腐れ・空洞(s=幹まわりの3分の1未満/l=以上) juhi=樹皮の枯れ(s/l 同じ) mushi=虫の穴(s=ある/l=枝や幹が枯れてきた) shichu=支柱(some) neagari=根上がり(some) masu=保護板・植えます(some)', 'additionalProperties' => ['type' => 'string', 'enum' => ['none', 'na', 'some', 'danger', 's', 'l']]],
        'notes' => ['type' => 'object', 'description' => '項目ごとのようす。キーは checks と同じ', 'additionalProperties' => ['type' => 'string']], 'vigor' => $en(['', '1', '2', '3', '4'], '樹勢 1良い〜4枯死'), 'form' => $en(['', '1', '2', '3', '4'], '樹形 1保っている〜4完全に崩れている'), 'judge' => $en(['keep', 'watch', 'care', 'expert', 'urgent'], 'keep=いまの手入れを続ける・watch=経過を見る（next_on が要る）・care=手入れを提案・expert=専門家の診断に回す・urgent=急いで対応'), 'why' => $str('判定の理由'), 'next_on' => $str('次に見る日'), 'findings' => $str('木のようすと次にすること（報告に載る。倒れない・安全とは書かない）'), 'by' => $str('下書きを作った者の名前')], ['tree_id', 'done_on', 'person', 'kind', 'checks', 'judge'])],
    'draft_report' => ['報告書の「お客様へのまとめ」の下書きを作る。人が画面で確かめるまで報告書に入らない。未確認のことを「問題なし」と書かない。', $S(['site_id' => $int('場所の id'), 'from' => $str('期間の始まり（2026-04-01）'), 'to' => $str('期間の終わり'), 'comment' => $str('まとめ'), 'by' => $str('下書きを作った者の名前')], ['site_id', 'from', 'to', 'comment'])],
    'rules' => ['樹木の点検に関わる決まり、確かめる先、条文・指針の出どころ。', $S([])],
];
$TOOLS = []; $MAP = []; foreach ($T as $k => $x) { $TOOLS[] = ['name' => 'jm_' . $k, 'description' => $x[0], 'inputSchema' => $x[1]]; $MAP['jm_' . $k] = $k; }

function reply($id, array $result): void { fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result], JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }
function reply_err($id, int $code, string $msg): void { fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $msg]], JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') { continue; }
    $m = json_decode($line, true);
    if (!is_array($m)) { reply_err(null, -32700, 'Parse error'); continue; }
    $id = $m['id'] ?? null;
    $method = (string)($m['method'] ?? '');
    if ($id === null) { continue; }   // 通知（notifications/initialized など）には返事をしない
    switch ($method) {
        case 'initialize':
            reply($id, ['protocolVersion' => (string)($m['params']['protocolVersion'] ?? '2025-06-18'), 'capabilities' => ['tools' => new stdClass()],
                'serverInfo' => ['name' => 'kjumoku', 'version' => '0.1.0'],
                'instructions' => 'Kurage 樹木点検台帳（造園会社が、お客様の敷地の木を1本ずつ点検して報告する台帳）の窓口です。記録は目で見た範囲のことで、木が倒れないことの証明でも、樹木医などの診断の代わりでもありません。「未確認」「見られない」は変わったことが無いという意味ではないので、そのまま伝えてください。「参考の段階」は国の指針の参考資料の外観の基準の写しで、木の総合判定ではありません。連絡先・住所・社内のメモはこの窓口からは出ません。点検の記録と報告書のまとめは下書きだけ作れ、人が画面で確かめるまで記録になりません。']);
            break;
        case 'ping': reply($id, []); break;
        case 'tools/list': reply($id, ['tools' => $TOOLS]); break;
        case 'tools/call':
            $name = (string)($m['params']['name'] ?? '');
            $args = (array)($m['params']['arguments'] ?? []);
            if (!isset($MAP[$name])) {
                reply($id, ['content' => [['type' => 'text', 'text' => 'この機能は使えません: ' . $name]], 'isError' => true]); break;
            }
            [$ok, $text] = jm_api($MAP[$name], $args);
            reply($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => !$ok]);
            break;
        default: reply_err($id, -32601, 'Method not found: ' . $method);
    }
}
