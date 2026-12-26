<?php
/**
 * Kurage 樹木点検台帳（kjumoku）
 *
 * 造園会社が、お客様（マンション・学校・工場など）の敷地の木を1本ずつ台帳にし、目で見る点検の記録と写真、判定と次にすること、
 * 剪定・伐採・専門家の診断・経過観察の履歴、お客様へ出す報告書の印刷を受け持つ。
 * 記録は、点検した人が見た範囲をそのまま残す。木が倒れない・枝が落ちないことの証明や、専門家の診断の代わりにはならない。
 *
 *   ?p=            ホーム              ?p=clients お客様     ?p=client&id=      ?p=sites 場所        ?p=site&id= 場所（図面と木の一覧）
 *   ?p=walk&site=  順に点検する        ?p=tree&id= 木の台帳  ?p=insp_edit&tree=／&id= 点検を入れる   ?p=insps 点検の記録
 *   ?p=works       手入れと対応        ?p=work_edit&tree=／&id=   ?p=due 期限の一覧   ?p=report&site= 報告書   ?p=users 使う人   ?p=rules 決まりと出どころ
 *
 * 入る人は1人ずつ登録する（事務・現場担当）。停止した人・合言葉を変えた人の開いたままの画面は、次の操作で止まる。
 *
 * 置くもの: kjumoku.php / kjumoku_seido.php / kjumoku_print.php / kjumoku-mascot.png / kjumoku_config.php
 * データ : kjumoku_data/（SQLite と写真・PDF。初回に .htaccess で外から読めないようにする）
 * 必要  : PHP 8.1 以上・PDO SQLite・mbstring・GD
 *
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
require __DIR__ . '/kjumoku_seido.php';
require __DIR__ . '/kjumoku_print.php';
define('JM_HOME', PHP_SAPI === 'cli' && !getenv('JM_WEB_TEST') ? __DIR__ : dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? __FILE__)));
if (is_file(JM_HOME . '/kjumoku_config.php')) require JM_HOME . '/kjumoku_config.php';
function jm_def(string $k, $v): void { if (!defined($k)) define($k, $v); }
jm_def('JM_ORG_NAME', '株式会社サンプル造園');       // 画面と報告書に出す会社の名前
jm_def('JM_ORG_TEL', '');                            // 報告書に出す電話番号
jm_def('JM_ORG_NOTE', '');                           // 報告書に出す許可の番号・資格など（書いたとおりに出す）
jm_def('JM_SETUP_PASS', '');                         // 最初の1人を登録するときだけ使う合言葉（空のままでは登録できない）
jm_def('JM_DATA_DIR', JM_HOME . '/kjumoku_data');
jm_def('JM_DEMO', false);                            // デモ（訪問者ごとに別のデータを作り、2日で消す）
jm_def('JM_API_TOKEN', '');                          // AI（MCP）の窓口の合言葉（空なら窓口は閉じている）
jm_def('JM_FILE_MAX_MB', 10);
jm_def('JM_BRAND_COLOR', '#4a7c2c');
const JM_NAME = 'Kurage 樹木点検台帳';
const JM_FIELD_EDIT_DAYS = 7;                        // 現場担当が、自分の記録を直せる日数（それより前は事務が直す）
const JM_PASS_MIN = 10;                              // 合言葉の最低の文字数

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function jm_self(): string { return (string)strtok((string)($_SERVER['REQUEST_URI'] ?? '/kjumoku.php'), '?'); }
function jm_u(string $p = '', array $q = array()): string { $q = ($p !== '' ? array('p' => $p) : array()) + $q; return jm_self() . ($q ? '?' . http_build_query($q) : ''); }
function jm_https(): bool { return (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' && $_SERVER['HTTPS'] !== '') || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'; }
function jm_path(): string { return rtrim(str_replace('\\', '/', dirname(jm_self())), '/') . '/'; }
function jm_now(): string { return date('Y-m-d H:i:s'); }
function jm_today(): string { return defined('JM_TODAY') ? JM_TODAY : date('Y-m-d'); }
/** 日付の入力を Y-m-d にする（2026-04-01・2026/4/1・2026年4月1日・令和8年4月1日・20260401）。読めない・暦に無い日付は ''。 */
function jm_date(string $s): string
{
    $s = trim(mb_convert_kana($s, 'as', 'UTF-8'));
    $era = array('令和' => 2018, 'R' => 2018, '平成' => 1988, 'H' => 1988, '昭和' => 1925, 'S' => 1925);
    $rng = array(2018 => array('2019-05-01', '9999-12-31'), 1988 => array('1989-01-08', '2019-04-30'), 1925 => array('1926-12-25', '1989-01-07'));
    if (preg_match('/^(令和|平成|昭和|R|H|S)\s*(\d{1,2}|元)\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})\s*日?$/u', $s, $m)) {
        $b = $era[$m[1]]; $y = ($m[2] === '元' ? 1 : (int)$m[2]) + $b; $mo = (int)$m[3]; $d = (int)$m[4];
        if (!checkdate($mo, $d, $y)) return '';
        $r = sprintf('%04d-%02d-%02d', $y, $mo, $d); return $r >= $rng[$b][0] && $r <= $rng[$b][1] ? $r : '';
    }
    if (preg_match('/^(\d{4})\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})\s*日?$/u', $s, $m) || preg_match('/^(\d{4})(\d{2})(\d{2})$/', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    else return '';
    return $y >= 1900 && checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : '';
}
function jm_ym(string $s): string { return preg_match('/^(\d{4})-(\d{2})$/', $s, $m) && (int)$m[2] >= 1 && (int)$m[2] <= 12 && (int)$m[1] >= 2000 ? $s : ''; }
function jm_days(string $from, string $to): int { return (int)round((strtotime($to . ' 12:00') - strtotime($from . ' 12:00')) / 86400); }
function jm_add_days(string $ymd, int $n): string { return $ymd === '' ? '' : date('Y-m-d', strtotime($ymd . ' 12:00 ' . ($n >= 0 ? '+' : '') . $n . ' days')); }
/** 月を足す。足した先の月に同じ日が無ければ、その月の最後の日にする。 */
function jm_add_months(string $ymd, int $months): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return '';
    $t = (int)$m[1] * 12 + (int)$m[2] - 1 + $months; $y = intdiv($t, 12); $mo = $t % 12 + 1;
    return sprintf('%04d-%02d-%02d', $y, $mo, min((int)$m[3], (int)date('t', mktime(0, 0, 0, $mo, 1, $y))));
}
function jm_month_end(string $ymd): string { return date('Y-m-t', strtotime(substr($ymd, 0, 7) . '-01 12:00')); }
/** 整数の入力（全角も）。読めなければ null。 */
function jm_int(string $s): ?int { $s = trim(mb_convert_kana($s, 'as', 'UTF-8')); return preg_match('/^\d{1,5}$/', $s) ? (int)$s : null; }

/** 小数1けたまでの数（幹周・樹高など）。空は ''、読めなければ null。 */
function jm_num(string $s, float $max): ?string
{
    $s = trim(mb_convert_kana($s, 'as', 'UTF-8')); if ($s === '') return '';
    if (!preg_match('/^\d{1,5}(\.\d)?$/', $s) || (float)$s <= 0 || (float)$s > $max) return null;
    return rtrim(rtrim(sprintf('%.1f', (float)$s), '0'), '.');
}

/* ================= 入力欄の決まり ================= */
/** k=列 l=見出し t=text|date|select|textarea|check|num o=選ぶ欄 ph=例 w=幅（1=全幅・2=半分・3=3分の1） req=必須 help=説明 g=見出し max=数の上限 */
function jm_spec(string $t): array
{
    $no = array('' => '（未確認）'); $every = $no; foreach (jm_every() as $k => $e) $every[$k] = $e[0];
    $open = array('k' => 'open_ok', 'l' => '「倒れない」「安全」などの約束になる言葉を読み直した', 't' => 'check', 'w' => 1, 'help' => 'お客様に出る欄にそれらしい言葉があると、ここに印を付けるまで保存しません');
    $S = array(
        'client' => array(
            array('k' => 'name', 'l' => 'お客様の名前', 'req' => 1, 'ph' => '例：見本台マンション管理組合', 'w' => 2), array('k' => 'kana', 'l' => 'ふりがな', 'w' => 2),
            array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => $no + jm_client_kinds(), 'w' => 3), array('k' => 'person', 'l' => '窓口の人・役', 'ph' => '例：理事長・総務の担当', 'w' => 3), array('k' => 'tel', 'l' => '電話番号', 'w' => 3), array('k' => 'email', 'l' => 'メール', 'w' => 2), array('k' => 'address', 'l' => '住所', 'w' => 2),
            array('g' => '契約', 'k' => 'contract', 'l' => '契約の中身（メモ。報告には出ません）', 'ph' => '例：年1回の点検と報告・剪定は別の見積もり', 'w' => 1), array('k' => 'contract_from', 'l' => '契約の始まり', 't' => 'date', 'w' => 3), array('k' => 'contract_to', 'l' => '契約の終わり', 't' => 'date', 'w' => 3),
            array('k' => 'note', 'l' => '社内のメモ（報告・CSV・AI には出ません）', 't' => 'textarea', 'w' => 1),
        ),
        'site' => array(
            array('k' => 'name', 'l' => '場所の名前', 'req' => 1, 'ph' => '例：見本台マンション 敷地', 'w' => 2), array('k' => 'address', 'l' => '住所', 'w' => 2),
            array('k' => 'every', 'l' => '点検の間隔（木ごとに決めないときの値）', 't' => 'select', 'o' => $every, 'w' => 3, 'help' => '契約に合わせて会社が決めます。空の木は期限が「未確認」と出ます'), array('k' => 'start_on', 'l' => '最初の点検の期限', 't' => 'date', 'w' => 3), array('k' => 'state', 'l' => 'いま', 't' => 'select', 'o' => array('use' => '点検中', 'end' => '終わった'), 'w' => 3),
            array('k' => 'note', 'l' => '現場への連絡（報告・CSV・AI には出ません）', 't' => 'textarea', 'ph' => '例：車は裏門から・登下校の時間は枝を落とす作業をしない', 'w' => 1),
        ),
        'tree' => array(
            array('k' => 'no', 'l' => '木の番号（札の番号）', 'req' => 1, 'ph' => '例：12', 'w' => 3), array('k' => 'species', 'l' => '樹種', 'ph' => '例：ケヤキ（分からなければ空のまま）', 'w' => 3), array('k' => 'size', 'l' => '高さの区分', 't' => 'select', 'o' => $no + jm_sizes(), 'w' => 3),
            array('k' => 'place', 'l' => '場所の目印', 'ph' => '例：正門の右・駐車場の角', 'w' => 2), array('k' => 'planted', 'l' => '植えた年', 'ph' => '例：1985年ごろ', 'w' => 2),
            array('g' => '大きさ', 'k' => 'girth', 'l' => '幹周（cm・地上1.2m）', 't' => 'num', 'max' => 2000, 'w' => 3, 'help' => '点検のときに測ると、点検の記録から新しい値になります'), array('k' => 'height', 'l' => '樹高（m）', 't' => 'num', 'max' => 100, 'w' => 3), array('k' => 'spread', 'l' => '枝張り（m）', 't' => 'num', 'max' => 100, 'w' => 3),
            array('g' => '点検', 'k' => 'every', 'l' => 'この木の点検の間隔', 't' => 'select', 'o' => array('' => '（場所と同じ）') + array_map(fn($e) => $e[0], jm_every()), 'w' => 3), array('k' => 'heavy', 'l' => '重点の木（人や車の多い所・大きい木など）', 't' => 'check', 'w' => 3), array('k' => 'hozon', 'l' => '保存樹・条例の指定', 't' => 'select', 'o' => $no + jm_hozon(), 'w' => 3),
            array('g' => 'いま', 'k' => 'state', 'l' => '木の状態', 't' => 'select', 'o' => jm_states(), 'w' => 3), array('k' => 'removed_on', 'l' => '伐採・片づけ・移した日', 't' => 'date', 'w' => 3), array('k' => 'removed_why', 'l' => 'その理由', 'w' => 3),
            array('k' => 'note', 'l' => '現場への連絡（報告・CSV・AI には出ません）', 't' => 'textarea', 'w' => 1),
        ),
        'insp' => array(
            array('k' => 'done_on', 'l' => '点検した日', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => jm_insp_kinds(), 'req' => 1, 'w' => 3), array('k' => 'girth', 'l' => '幹周（cm・地上1.2m）', 't' => 'num', 'max' => 2000, 'w' => 3, 'help' => '測ったときだけ'),
        ),
        'insp2' => array(
            array('g' => '木の勢い', 'k' => 'vigor', 'l' => '樹勢', 't' => 'select', 'o' => $no + jm_vigor(), 'w' => 2), array('k' => 'form', 'l' => '樹形', 't' => 'select', 'o' => $no + jm_form(), 'w' => 2, 'help' => '人の手で仕立てた形は、乱れとは見ません'),
            array('g' => '判定と次にすること', 'k' => 'judge', 'l' => '判定', 't' => 'select', 'o' => array('' => '（選ぶ）') + array_map(fn($x) => $x[0], jm_judges()), 'req' => 1, 'w' => 2), array('k' => 'next_on', 'l' => '次に見る日', 't' => 'date', 'w' => 2, 'help' => '「経過を見る」では必ず入れます。空なら点検の間隔から出します'),
            array('k' => 'why', 'l' => '判定の理由', 't' => 'textarea', 'w' => 1, 'help' => '所見に参考の段階 D があるのに診断・急ぎを選ばないとき、所見があるのに「いまの手入れを続ける」とするときは、理由が要ります'),
            array('k' => 'findings', 'l' => '木のようすと、次にすることの説明（報告に載ります）', 't' => 'textarea', 'w' => 1), array('k' => 'memo', 'l' => '社内のメモ（報告・CSV・AI には出ません）', 'w' => 1), $open,
        ),
        'work' => array(
            array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => array('' => '（選ぶ）') + array_map(fn($x) => $x[0], jm_work_kinds()), 'req' => 1, 'w' => 3), array('k' => 'state', 'l' => '進み具合', 't' => 'select', 'o' => jm_work_states(), 'w' => 3), array('k' => 'plan_on', 'l' => '予定の日', 't' => 'date', 'w' => 3),
            array('k' => 'what', 'l' => 'すること（報告に載ります）', 't' => 'textarea', 'req' => 1, 'w' => 1),
            array('g' => 'お客様とのやりとり', 'k' => 'told_on', 'l' => 'お客様に伝えた日', 't' => 'date', 'w' => 3), array('k' => 'reply', 'l' => 'お客様の返事', 'w' => 3), array('k' => 'lic', 'l' => '資格・届出・手続きの確かめ', 'ph' => '例：市に確認・指定なし', 'w' => 3),
            array('g' => 'したこと', 'k' => 'done_on', 'l' => '終わった日', 't' => 'date', 'w' => 3), array('k' => 'vendor', 'l' => 'した人・頼んだ先', 'w' => 3), array('k' => 'grade', 'l' => '専門家の診断の区分（診断のときだけ）', 't' => 'select', 'o' => $no + jm_grades(), 'w' => 3, 'help' => '診断の報告書のとおりに写します'),
            array('k' => 'result', 'l' => 'したこと・結果（報告に載ります）', 't' => 'textarea', 'w' => 1, 'help' => '「済み」にするには、終わった日とこの欄の両方が要ります'), array('k' => 'memo', 'l' => '社内のメモ（報告・CSV・AI には出ません）', 'w' => 1), $open,
        ),
    );
    return $S[$t];
}
/** お客様に出る欄に、約束になってしまう言葉があるか。読み直した印（open_ok）があれば通す。 */
function jm_guard(array $texts, bool $ok): string
{
    if ($ok) return '';
    foreach ($texts as $l => $t) { $w = jm_overclaim((string)$t); if ($w !== '') return '「' . $l . '」に、約束と受け取られる言葉（' . $w . '）があります。目で見た点検では、倒れない・安全とは言い切れません。「目で見た範囲で、気になる所は見つかりませんでした」のように直すか、読み直した印を付けて、もう一度保存してください。'; }
    return '';
}

/* ================= データの置き場 ================= */
function jm_sandbox(): string
{
    static $id = null;
    if ($id !== null) return $id;
    $id = '';
    if (!JM_DEMO) return $id;
    $c = (string)($_COOKIE['jm_d'] ?? '');
    if (preg_match('/^[a-f0-9]{16}$/', $c) && is_dir(JM_DATA_DIR . '/demo/' . $c)) $id = $c;
    elseif (preg_match('/bot|crawl|spider|slurp|preview|fetch|curl|python|http|monitor/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot'))) return $id = '0000000000000000';
    else $id = bin2hex(random_bytes(8));
    if ($id !== $c && PHP_SAPI !== 'cli') setcookie('jm_d', $id, array('expires' => time() + 86400 * 2, 'path' => rtrim(str_replace('\\', '/', dirname(jm_self())), '/') . '/', 'secure' => jm_https(), 'httponly' => true, 'samesite' => 'Lax'));
    return $id;
}
function jm_dir(): string
{
    $d = JM_DATA_DIR . (JM_DEMO ? '/demo/' . jm_sandbox() : '');
    if (!is_dir($d)) {
        mkdir($d, 0700, true);
        if (JM_DEMO) jm_demo_sweep();
    }
    if (!is_file(JM_DATA_DIR . '/.htaccess')) @file_put_contents(JM_DATA_DIR . '/.htaccess', "Require all denied\n");
    return $d;
}
function jm_rmtree(string $d): void
{
    foreach (glob($d . '/{,.}[!.,!..]*', GLOB_BRACE) ?: array() as $f) is_dir($f) ? jm_rmtree($f) : @unlink($f);
    @rmdir($d);
}
function jm_demo_sweep(): void { foreach (glob(JM_DATA_DIR . '/demo/*', GLOB_ONLYDIR) ?: array() as $d) if (filemtime($d) < time() - 86400 * 2) jm_rmtree($d); }
function jm_ensure_table(PDO $db, string $table, array $spec, string $extra): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS ' . $table . ' (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT, updated_at TEXT' . ($extra !== '' ? ', ' . $extra : '') . ')');
    $have = array_column($db->query('PRAGMA table_info(' . $table . ')')->fetchAll(), 'name');
    foreach ($spec as $f) if (!in_array($f['k'], $have, true)) $db->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $f['k'] . ' ' . (in_array($f['t'] ?? 'text', array('check', 'int'), true) ? 'INTEGER NOT NULL DEFAULT 0' : "TEXT NOT NULL DEFAULT ''"));
}
function jm_db(): PDO
{
    static $db = null;
    if ($db) return $db;
    $path = jm_dir() . '/kjumoku.sqlite'; $new = !is_file($path);
    $db = new PDO('sqlite:' . $path, null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));
    $db->exec('PRAGMA busy_timeout=5000; PRAGMA journal_mode=' . (JM_DEMO ? 'DELETE' : 'WAL') . '; PRAGMA foreign_keys=ON;');
    $db->exec('CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)');
    // 使う人。stamp は、合言葉・役割・停止を変えるたびに作り直す印（開いたままの画面を止めるため）
    $db->exec("CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY AUTOINCREMENT, login TEXT NOT NULL UNIQUE, name TEXT NOT NULL, role TEXT NOT NULL, hash TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1, stamp TEXT NOT NULL, last_at TEXT NOT NULL DEFAULT '', created_at TEXT, updated_at TEXT)");
    jm_ensure_table($db, 'clients', jm_spec('client'), '');
    jm_ensure_table($db, 'sites', jm_spec('site'), 'client_id INTEGER NOT NULL REFERENCES clients(id)');
    jm_ensure_table($db, 'trees', jm_spec('tree'), "site_id INTEGER NOT NULL REFERENCES sites(id), near TEXT NOT NULL DEFAULT '[]', x REAL, y REAL");
    jm_ensure_table($db, 'insps', array_merge(jm_spec('insp'), jm_spec('insp2')), "tree_id INTEGER NOT NULL REFERENCES trees(id), user_id INTEGER, person TEXT NOT NULL DEFAULT '', checks TEXT NOT NULL DEFAULT '{}', notes TEXT NOT NULL DEFAULT '{}', status TEXT NOT NULL DEFAULT '', draft_by TEXT NOT NULL DEFAULT '', once TEXT UNIQUE");
    jm_ensure_table($db, 'works', jm_spec('work'), 'tree_id INTEGER NOT NULL REFERENCES trees(id), insp_id INTEGER, once TEXT UNIQUE');
    $db->exec("CREATE TABLE IF NOT EXISTS reports (id INTEGER PRIMARY KEY AUTOINCREMENT, site_id INTEGER NOT NULL REFERENCES sites(id), d_from TEXT NOT NULL, d_to TEXT NOT NULL, comment TEXT NOT NULL DEFAULT '', draft TEXT NOT NULL DEFAULT '', draft_by TEXT NOT NULL DEFAULT '', sent_on TEXT NOT NULL DEFAULT '', created_at TEXT, updated_at TEXT, UNIQUE(site_id, d_from, d_to))");
    $db->exec("CREATE TABLE IF NOT EXISTS files (id INTEGER PRIMARY KEY AUTOINCREMENT, owner TEXT NOT NULL, owner_id INTEGER NOT NULL, name TEXT NOT NULL, path TEXT NOT NULL, mime TEXT NOT NULL DEFAULT '', size INTEGER NOT NULL DEFAULT 0, caption TEXT NOT NULL DEFAULT '', pub INTEGER NOT NULL DEFAULT 0, created_at TEXT, updated_at TEXT)");
    $db->exec('CREATE UNIQUE INDEX IF NOT EXISTS t_no ON trees(site_id, no); CREATE INDEX IF NOT EXISTS s_c ON sites(client_id); CREATE INDEX IF NOT EXISTS i_t ON insps(tree_id, done_on); CREATE INDEX IF NOT EXISTS w_t ON works(tree_id, state); CREATE INDEX IF NOT EXISTS f_o ON files(owner, owner_id)');
    if ($new && JM_DEMO) jm_demo_seed($db);
    if (JM_DEMO) @touch(jm_dir());
    return $db;
}
function jm_one(string $sql, array $a = array()): ?array { $s = jm_db()->prepare($sql); $s->execute($a); return $s->fetch() ?: null; }
function jm_all(string $sql, array $a = array()): array { $s = jm_db()->prepare($sql); $s->execute($a); return $s->fetchAll(); }
function jm_exec(string $sql, array $a = array()): void { jm_db()->prepare($sql)->execute($a); }
function jm_count(string $sql, array $a = array()): int { return (int)array_values(jm_one($sql, $a) ?? array(0))[0]; }
function jm_set(string $k, ?string $v = null): string
{
    if ($v !== null) { jm_exec('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', array($k, $v)); return $v; }
    return (string)(jm_one('SELECT v FROM settings WHERE k = ?', array($k))['v'] ?? '');
}
function jm_insert(string $table, array $v): int
{
    $v += array('created_at' => jm_now(), 'updated_at' => jm_now());
    jm_exec('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($v)) . ') VALUES (' . implode(', ', array_fill(0, count($v), '?')) . ')', array_values($v));
    return (int)jm_db()->lastInsertId();
}
function jm_update(string $table, int $id, array $v): void
{
    $v['updated_at'] = jm_now();
    jm_exec('UPDATE ' . $table . ' SET ' . implode(', ', array_map(fn($k) => $k . ' = ?', array_keys($v))) . ' WHERE id = ?', array_merge(array_values($v), array($id)));
}
function jm_get(string $table, int $id): ?array { return $id ? jm_one('SELECT * FROM ' . $table . ' WHERE id = ?', array($id)) : null; }

/** 「近い」とみる日数（会社で決める値。法令の値ではない）。戻り値 [初めの値, 下限, 上限, 見出し]。 */
function jm_soon_spec(): array { return array('insp' => array(30, 1, 120, '点検の期限が「近い」とみる日数'), 'contract' => array(60, 1, 180, '契約の終わりが「近い」とみる日数'), 'reply' => array(14, 1, 120, 'お客様の返事を「待ちすぎ」とみる日数')); }
function jm_soon(string $what): int { [$d, $lo, $hi] = jm_soon_spec()[$what]; $v = (int)jm_set('soon_' . $what); return $v >= $lo && $v <= $hi ? $v : $d; }

/* ================= 木・点検・期限 ================= */
const JM_TSQL = 'SELECT t.*, s.name sname, s.address saddress, s.every severy, s.start_on, s.state sstate, s.client_id, c.name cname, c.kind ckind FROM trees t JOIN sites s ON s.id = t.site_id JOIN clients c ON c.id = s.client_id';
/** 番号の順（数字は数として並べる）。 */
function jm_no_sort(array &$a): void { usort($a, fn($x, $y) => array((int)$x['site_id'], 0) <=> array((int)$y['site_id'], 0) ?: strnatcmp((string)$x['no'], (string)$y['no'])); }
function jm_trees(int $site = 0, bool $live = false): array
{
    $a = jm_all(JM_TSQL . ' WHERE 1=1' . ($site ? ' AND t.site_id = ' . $site : '') . ($live ? " AND t.state = 'live' AND s.state = 'use'" : '')); jm_no_sort($a); return $a;
}
function jm_tree(int $id): ?array { return $id ? jm_one(JM_TSQL . ' WHERE t.id = ?', array($id)) : null; }
function jm_tname(array $t): string { return 'No.' . $t['no'] . ' ' . ($t['species'] !== '' ? $t['species'] : '（樹種は未確認）'); }
function jm_json(string $s): array { $a = json_decode($s, true); return is_array($a) ? $a : array(); }
function jm_last_insp(int $tid, string $before = '', int $not = 0): ?array { return jm_one("SELECT * FROM insps WHERE tree_id = ? AND status = ''" . ($before !== '' ? ' AND done_on <= ?' : '') . ($not ? ' AND id <> ' . $not : '') . ' ORDER BY done_on DESC, id DESC LIMIT 1', $before !== '' ? array($tid, $before) : array($tid)); }
/**
 * 次に見る期限。st=over|near|ok|unknown（未確認）|na（木が無い・契約が終わった）。
 * 定期の点検の間隔から出した日と、最後の記録の「次に見る日」のうち、早いほう。手入れのついで・台風のあとの記録では、定期の期限は進まない。
 */
function jm_due(array $t): array
{
    if ($t['state'] !== 'live') return array('st' => 'na', 'date' => '', 'last' => '', 'why' => jm_states()[$t['state']] ?? '');
    if (($t['sstate'] ?? 'use') !== 'use') return array('st' => 'na', 'date' => '', 'last' => '', 'why' => '点検は終わった');
    $id = (int)$t['id']; $last = (string)(jm_one("SELECT MAX(done_on) d FROM insps WHERE tree_id = ? AND status = '' AND kind = 'teiki'", array($id))['d'] ?? ''); $e = jm_every()[$t['every'] !== '' ? $t['every'] : $t['severy']] ?? null;
    $a = $last !== '' ? ($e ? jm_add_months($last, $e[1]) : '') : (string)$t['start_on']; $why = $e ? $e[0] . '・' . ($last !== '' ? '前の定期の点検 ' . $last : '最初の点検') : '';
    $n = jm_last_insp($id); $b = (string)($n['next_on'] ?? ''); $any = (string)($n['done_on'] ?? '');
    if ($b !== '' && ($a === '' || $b < $a)) { $a = $b; $why = $any . ' の点検で決めた日（' . (jm_judges()[$n['judge']][0] ?? '') . '）'; }
    if ($a === '') return array('st' => 'unknown', 'date' => '', 'last' => $any, 'why' => $e ? '前の定期の点検も、最初の期限も入っていない' : '点検の間隔が未入力');
    $d = jm_days(jm_today(), $a); return array('st' => $d < 0 ? 'over' : ($d <= jm_soon('insp') ? 'near' : 'ok'), 'date' => $a, 'last' => $any, 'why' => $why);
}
/** 点検の中身を数える。所見に当たる参考の段階のうち、いちばん重いものも出す。押していない項目は「未確認」で、所見なしに数えない。 */
function jm_result(array $v): array
{
    $ck = jm_json((string)$v['checks']); $o = array('found' => array(), 'none' => array(), 'na' => array(), 'blank' => array(), 'top' => '', 'danger' => false);
    foreach (jm_items() as $k => $x) {
        $m = (string)($ck[$k] ?? '');
        if (isset($x['c'][$m])) { $o['found'][$k] = $x['t'] . '：' . $x['c'][$m][0]; if ($x['c'][$m][1] > $o['top']) $o['top'] = $x['c'][$m][1]; if ($m === 'danger') $o['danger'] = true; }
        elseif ($m === 'none') $o['none'][] = $x['t']; elseif ($m === 'na') $o['na'][] = $x['t']; else $o['blank'][] = $x['t'];
    }
    $r = array_filter(array($o['na'] ? '見られない ' . count($o['na']) : '', $o['blank'] ? '未確認 ' . count($o['blank']) : '')); $tail = $r ? '（' . implode('・', $r) . '）' : '';
    $o['text'] = $o['found'] ? '所見 ' . count($o['found']) . ' 件' . $tail : ($o['none'] ? '見た ' . count($o['none']) . ' 項目に所見なし' . $tail : '未確認' . $tail);
    $o['st'] = $o['top'] === 'D' || $o['danger'] ? 'ng' : ($o['found'] ? 'near' : ($r ? 'unknown' : 'ok'));
    return $o;
}
/** 送られた所見とひとことを読む。知らない項目と値は捨てる。 */
function jm_read_checks($ck, $nt): array
{
    $c = array(); $n = array();
    foreach (jm_items() as $k => $x) { $m = is_array($ck) ? ($ck[$k] ?? '') : ''; if (is_string($m) && ($m === 'none' || $m === 'na' || isset($x['c'][$m]))) $c[$k] = $m; $t = is_array($nt) ? ($nt[$k] ?? '') : ''; if (is_string($t) && trim($t) !== '') $n[$k] = mb_substr(trim(mb_scrub($t, 'UTF-8')), 0, 600); }
    return array('checks' => (string)json_encode((object)$c), 'notes' => (string)json_encode((object)$n, JSON_UNESCAPED_UNICODE));
}
/** 点検の記録の確かめ。戻り値はエラーの言葉。 */
function jm_check_insp(array $v, array $t): string
{
    if ($v['done_on'] > jm_today()) return '点検した日が、今日より後になっています。';
    if ($t['removed_on'] !== '' && $v['done_on'] > $t['removed_on']) return 'この木は ' . $t['removed_on'] . ' に無くなっています。点検した日を確かめてください。';
    $r = jm_result($v); $j = $v['judge']; $why = trim($v['why']) !== '';
    if (!$r['found'] && !$r['none'] && !$r['na']) return '点検の項目が1つも選ばれていません。見た項目を選んでください。';
    if ($v['next_on'] !== '' && $v['next_on'] <= $v['done_on']) return '「次に見る日」は、点検した日より後の日付で入れてください。';
    if ($j === 'watch' && $v['next_on'] === '') return '「経過を見る」のときは、次に見る日を入れてください。';
    if (($r['top'] === 'D' || $v['vigor'] === '4') && !in_array($j, array('expert', 'urgent'), true) && !$why) return ($r['top'] === 'D' ? '参考の段階 D に当たる所見' : '樹勢「枯死」') . 'があります。「専門家の診断に回す」「急いで対応する」のどちらかを選ぶか、そうしない理由を「判定の理由」に書いてください。';
    if ($r['danger'] && !in_array($j, array('care', 'urgent'), true) && !$why) return '落ちるおそれのある枝の所見があります。「急いで対応する」か「手入れを提案する」を選ぶか、そうしない理由を「判定の理由」に書いてください。';
    if ($j === 'keep' && ($r['found'] || in_array($v['vigor'], array('3', '4'), true)) && !$why) return '所見があるのに「いまの手入れを続ける」になっています。理由を「判定の理由」に書いてください。';
    $x = array('木のようす' => $v['findings'], '判定の理由' => $v['why']); foreach (jm_json($v['notes']) as $k => $s) $x[jm_items()[$k]['t']] = $s;
    return jm_guard($x, (bool)(int)$v['open_ok']);
}
/** 判定から、手入れと対応の行を作る。同じ種類でまだ終わっていない行があれば、新しく作らない。 */
function jm_sync_work(int $iid): string
{
    $v = jm_get('insps', $iid); if (!$v || $v['status'] !== '') return ''; $r = jm_result($v); $j = $v['judge']; $tid = (int)$v['tree_id'];
    $kind = array('care' => isset($r['found']['kare']) || isset($r['found']['bura']) ? 'edauchi' : (isset($r['found']['shichu']) ? 'shichu' : 'sentei'), 'expert' => 'shindan', 'urgent' => 'oukyu')[$j] ?? ''; $mine = jm_one('SELECT * FROM works WHERE insp_id = ?', array($iid));
    if ($mine && ($mine['kind'] !== $kind)) { if (jm_work_touched($mine)) return '前の判定で作った「' . jm_work_kinds()[$mine['kind']][0] . '」は、やりとりの記録が入っているので残しています。'; jm_exec('DELETE FROM works WHERE id = ?', array((int)$mine['id'])); $mine = null; }
    if ($kind === '') return '';
    $nt = jm_json((string)$v['notes']); foreach ($r['found'] as $k => $x) if (isset($nt[$k])) $r['found'][$k] = $x . '（' . $nt[$k] . '）'; $what = $r['found'] ? implode('、', $r['found']) : (string)$v['why']; if ($what === '') $what = jm_judges()[$j][0];
    if ($mine) { if (!jm_work_touched($mine)) jm_update('works', (int)$mine['id'], array('what' => $what)); return ''; }
    $o = jm_one("SELECT * FROM works WHERE tree_id = ? AND kind = ? AND state IN ('plan', 'asked', 'ok')", array($tid, $kind)); if ($o) return '「' . jm_work_kinds()[$kind][0] . '」は、まだ終わっていない行があるので、新しく作っていません。';
    jm_insert('works', array('tree_id' => $tid, 'insp_id' => $iid, 'kind' => $kind, 'state' => 'plan', 'what' => $what, 'open_ok' => (int)$v['open_ok'])); return '「手入れと対応」に「' . jm_work_kinds()[$kind][0] . '」を足しました。';
}

/* ================= 手入れと対応 ================= */
function jm_work_touched(array $w): bool { if ($w['state'] !== 'plan') return true; foreach (array('told_on', 'reply', 'plan_on', 'done_on', 'vendor', 'result', 'memo', 'lic', 'grade') as $k) if ((string)$w[$k] !== '') return true; return false; }
function jm_work_open(array $w): bool { return in_array($w['state'], array('plan', 'asked', 'ok'), true); }
function jm_works(int $site = 0, int $tree = 0, bool $open = true): array
{
    $a = jm_all("SELECT w.*, t.no, t.species, t.place, t.site_id, s.name sname, s.client_id, c.name cname FROM works w JOIN trees t ON t.id = w.tree_id JOIN sites s ON s.id = t.site_id JOIN clients c ON c.id = s.client_id WHERE 1=1" . ($site ? ' AND t.site_id = ' . $site : '') . ($tree ? ' AND w.tree_id = ' . $tree : '') . ($open ? " AND w.state IN ('plan', 'asked', 'ok')" : '') . " ORDER BY CASE w.state WHEN 'plan' THEN 0 WHEN 'asked' THEN 0 WHEN 'ok' THEN 0 ELSE 1 END, CASE w.kind WHEN 'oukyu' THEN 0 WHEN 'shindan' THEN 1 ELSE 2 END, w.done_on DESC, w.id");
    return $a;
}
function jm_check_work(array $v): string
{
    foreach (array('told_on' => 'お客様に伝えた日', 'done_on' => '終わった日') as $k => $l) if ($v[$k] !== '' && $v[$k] > jm_today()) return $l . 'が、今日より後になっています（これからの予定は「予定の日」へ）。';
    if ($v['state'] === 'asked' && $v['told_on'] === '') return '「返事待ち」にするときは、お客様に伝えた日を入れてください。';
    if ($v['state'] === 'done' && ($v['done_on'] === '' || trim($v['result']) === '')) return '「済み」にするには、終わった日と、したこと・結果の両方を入れてください。';
    if ($v['state'] !== 'done' && $v['done_on'] !== '') return '終わった日が入っています。進み具合を「済み」にしてください。';
    if ($v['state'] === 'no' && trim($v['reply']) === '' && trim($v['result']) === '') return '「しない」にするときは、お客様の返事か、理由を書いてください。';
    if ($v['grade'] !== '' && $v['kind'] !== 'shindan') return '診断の区分は、種類が「専門家の診断」のときだけ入れてください。';
    if ($v['kind'] === 'bassai' && in_array($v['state'], array('ok', 'done'), true) && trim($v['lic']) === '') return '伐採を決める前に、保存樹の指定・管理組合の決議などを確かめ、「資格・届出・手続きの確かめ」に書いてください。';
    return jm_guard(array('すること' => $v['what'], 'したこと・結果' => $v['result']), (bool)(int)$v['open_ok']);
}

/* ================= 報告書 ================= */
/** 期間の報告の中身。木ごとに、期間の中のいちばん新しい点検と、期間に終わった手入れ、いま残っている対応。点検していない木は「この期間は点検していない」。 */
function jm_report_data(int $site, string $from, string $to): array
{
    $o = array('trees' => array(), 'seen' => 0, 'judge' => array_fill_keys(array_keys(jm_judges()), 0), 'blank' => 0, 'report' => jm_one('SELECT * FROM reports WHERE site_id = ? AND d_from = ? AND d_to = ?', array($site, $from, $to)));
    foreach (jm_trees($site) as $t) {
        $gone = $t['state'] !== 'live'; $vs = jm_all("SELECT * FROM insps WHERE tree_id = ? AND status = '' AND done_on BETWEEN ? AND ? ORDER BY done_on DESC, id DESC", array((int)$t['id'], $from, $to)); $all = jm_works(0, (int)$t['id'], false);
        $done = array_values(array_filter($all, fn($w) => $w['state'] === 'done' && $w['done_on'] >= $from && $w['done_on'] <= $to)); $open = array_values(array_filter($all, 'jm_work_open'));
        if ($gone && !$vs && !$done && !($t['removed_on'] >= $from && $t['removed_on'] <= $to)) continue;
        $v = $vs[0] ?? null; $r = $v ? jm_result($v) : null; if ($v) { $o['seen']++; if (isset($o['judge'][$v['judge']])) $o['judge'][$v['judge']]++; $o['blank'] += count($r['blank']) + count($r['na']); }
        $o['trees'][] = array('t' => $t, 'v' => $v, 'r' => $r, 'n' => count($vs), 'done' => $done, 'open' => $open, 'prev' => $v ? jm_one("SELECT * FROM insps WHERE tree_id = ? AND status = '' AND (done_on < ? OR (done_on = ? AND id < ?)) ORDER BY done_on DESC, id DESC LIMIT 1", array((int)$t['id'], $v['done_on'], $v['done_on'], (int)$v['id'])) : null);
    }
    return $o;
}
function jm_report_save(int $site, string $from, string $to, array $v): void { $r = jm_one('SELECT id FROM reports WHERE site_id = ? AND d_from = ? AND d_to = ?', array($site, $from, $to)); $r ? jm_update('reports', (int)$r['id'], $v) : jm_insert('reports', array('site_id' => $site, 'd_from' => $from, 'd_to' => $to) + $v); }
/** 報告の期間。初めは、いちばん新しい点検の月の1日から末日まで。 */
function jm_report_range(int $site): array
{
    $f = jm_date(is_string($_GET['from'] ?? '') ? ($_GET['from'] ?? '') : ''); $t = jm_date(is_string($_GET['to'] ?? '') ? ($_GET['to'] ?? '') : '');
    if ($f !== '' && $t !== '' && $f <= $t) return array($f, $t);
    $m = (string)(jm_one("SELECT MAX(i.done_on) d FROM insps i JOIN trees t ON t.id = i.tree_id WHERE t.site_id = ? AND i.status = ''", array($site))['d'] ?? ''); return array(substr($m !== '' ? $m : jm_today(), 0, 7) . '-01', jm_month_end($m !== '' ? $m : jm_today()));
}

/* ================= ログイン（1人ずつ） ================= */
function jm_new_stamp(): string { return bin2hex(random_bytes(12)); }
/** 入った印。置いたフォルダ・人・役割・合言葉のハッシュ・stamp から作り、開くたびに確かめる（同じホストに複数置いても混ざらない・停止や変更ですぐ止まる）。 */
function jm_fp(array $u): string { return hash('sha256', implode("\0", array(JM_HOME, realpath(JM_DATA_DIR) ?: JM_DATA_DIR, $u['id'], $u['role'], $u['hash'], $u['stamp']))); }
function jm_session_start(): void
{
    session_name('kjumoku_' . substr(hash('sha256', JM_HOME . "\0" . JM_DATA_DIR), 0, 12));
    ini_set('session.use_strict_mode', '1'); ini_set('session.use_only_cookies', '1');
    session_set_cookie_params(array('lifetime' => 0, 'path' => jm_path(), 'secure' => jm_https(), 'httponly' => true, 'samesite' => 'Lax'));
    session_start();
}
/** いま入っている人。毎回データベースを読み、停止・合言葉の変更・役割の変更があれば、入っていないものとする。 */
function jm_me(): ?array
{
    static $me = false; if ($me !== false) return $me;
    if (JM_DEMO) { $r = ($_SESSION['jm_demo_role'] ?? '') === 'field' ? 'field' : 'office'; return $me = array('id' => $r === 'field' ? 2 : 1, 'name' => $r === 'field' ? '見本 二郎' : '見本 一子', 'login' => 'demo', 'role' => $r); }
    $s = $_SESSION['jm_in'] ?? null; if (!is_array($s)) return $me = null; $u = jm_get('users', (int)($s['id'] ?? 0));
    return $me = $u && (int)$u['active'] === 1 && hash_equals(jm_fp($u), (string)($s['fp'] ?? '')) ? $u : null;
}
function jm_in(): bool { return jm_me() !== null; }
function jm_office(): bool { return (jm_me()['role'] ?? '') === 'office'; }
function jm_enter(array $u): void { session_regenerate_id(true); $_SESSION = array('jm_in' => array('id' => (int)$u['id'], 'fp' => jm_fp($u))); }
function jm_roles(): array { return array('office' => '事務', 'field' => '現場担当'); }
/** 合言葉の決まり。戻り値はエラーの言葉。 */
function jm_pass_check(string $p, string $login): string
{
    if (mb_strlen($p) < JM_PASS_MIN) return '合言葉は ' . JM_PASS_MIN . ' 文字以上にしてください。'; if (strlen($p) > 72) return '合言葉が長すぎます（72バイトまで）。';
    return $login !== '' && mb_stripos($p, $login) !== false ? '合言葉に、入るときの名前を入れないでください。' : (count(array_unique(mb_str_split($p))) < 4 ? '同じ文字の繰り返しの合言葉は使えません。' : '');
}
/** ほかに、入れる事務の人がいるか（最後の1人を停止・変更させない）。 */
function jm_other_office(int $id): bool { return jm_count("SELECT COUNT(*) FROM users WHERE role = 'office' AND active = 1 AND id <> ?", array($id)) > 0; }
function jm_csrf(): string { if (empty($_SESSION['jm_csrf'])) $_SESSION['jm_csrf'] = bin2hex(random_bytes(16)); return '<input type="hidden" name="csrf" value="' . h($_SESSION['jm_csrf']) . '">'; }
function jm_csrf_ok(): bool { return isset($_SESSION['jm_csrf'], $_POST['csrf']) && is_string($_POST['csrf']) && hash_equals((string)$_SESSION['jm_csrf'], $_POST['csrf']); }
function jm_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function jm_go(string $url): void { header('Location: ' . $url); }
/**
 * 合言葉を試す回数（10分で、同じ接続元から10回・同じ名前へ20回まちがえるまで）。確かめる前に1回と数え、合っていたら外す。
 * ファイルに鍵を掛けて読み書きするので、同時に何本送られても数え落とさない。false なら止めている。
 */
function jm_gate(string $file, string $login = '', bool $undo = false): bool
{
    $h = @fopen(jm_dir() . '/' . $file, 'c+'); if (!$h) return false;
    flock($h, LOCK_EX); $now = time(); $keys = array('ip:' . (string)($_SERVER['REMOTE_ADDR'] ?? '') => 10); if ($login !== '') $keys['login:' . hash('sha256', mb_strtolower($login))] = 20;
    $a = json_decode((string)stream_get_contents($h), true) ?: array();
    foreach ($a as $k => $ts) { $a[$k] = array_values(array_filter((array)$ts, fn($t) => $t > $now - 600)); if (!$a[$k]) unset($a[$k]); }
    $ok = true; foreach ($keys as $k => $max) if (count($a[$k] ?? array()) >= $max) $ok = false;
    if ($undo) { foreach ($keys as $k => $_) if (!empty($a[$k])) { array_pop($a[$k]); if (!$a[$k]) unset($a[$k]); } } elseif ($ok) foreach ($keys as $k => $_) $a[$k][] = $now;
    ftruncate($h, 0); rewind($h); fwrite($h, (string)json_encode($a)); fflush($h); flock($h, LOCK_UN); fclose($h);
    return $ok;
}

/* ================= 画面の共通部品 ================= */
function jm_head(string $title): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin'); header('X-Frame-Options: SAMEORIGIN');
    $robots = !JM_DEMO;   // 社内に置く前提なので、デモ以外は検索に出さない
    if ($robots) header('X-Robots-Tag: noindex');
    $c = h(JM_BRAND_COLOR);
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
       . ($robots ? '<meta name="robots" content="noindex">' : '') . '<meta name="color-scheme" content="light only"><meta name="theme-color" content="' . $c . '"><title>' . h($title) . '</title><style>'
       . ':root{--b:' . $c . ';--bd:#2f5518;--ink:#1b2329;--mut:#55626c;--line:#dde6d4;--paper:#f8faf4;--soft:#eaf2e0}'
       . '*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}'
       . 'body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.7;-webkit-text-size-adjust:100%}'
       . 'img{max-width:100%}.wrap{max-width:1140px;margin:0 auto;padding:14px}a{color:var(--bd)}'
       . 'header.top{background:#fff;border-bottom:3px solid var(--b)}header.top .wrap{display:flex;align-items:center;gap:10px;padding:9px 14px;flex-wrap:wrap}'
       . 'a.brand{display:flex;align-items:center;gap:8px;color:var(--ink);text-decoration:none;font-weight:900;font-size:16.5px;min-width:0}a.brand img{width:32px;height:36px;object-fit:contain;flex:0 0 auto}a.brand small{display:block;font-size:11px;font-weight:400;color:var(--mut);line-height:1.2}'
       . 'nav.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-left:auto;align-items:center}nav.tabs a{font-size:13px;padding:5px 11px;border:1px solid var(--line);border-radius:99px;text-decoration:none;color:var(--mut);background:#fff;white-space:nowrap}nav.tabs a.on{border-color:var(--b);color:var(--bd);font-weight:800}'
       . '.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px;margin:12px 0;min-width:0}'
       . 'h1{font-size:21px;margin:2px 0 8px;line-height:1.4;word-break:break-word}h2{font-size:16.5px;margin:0 0 8px}h3{font-size:15px;margin:12px 0 6px}p{margin:0 0 8px}.mut{color:var(--mut);font-size:13.5px}'
       . '.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;background:var(--b);color:#fff;border:0;border-radius:12px;padding:11px 18px;font-size:15px;font-weight:800;cursor:pointer;text-decoration:none;font-family:inherit;-webkit-appearance:none}'
       . '.btn.ghost{background:#fff;color:var(--bd);border:2px solid var(--b)}.btn.gray{background:#fff;color:var(--mut);border:2px solid #ccd7de}.btn.sm{font-size:13px;padding:6px 12px;border-radius:9px;white-space:nowrap}'
       . '.lv{display:inline-block;border-radius:7px;padding:1px 9px;font-size:12.5px;font-weight:900;white-space:nowrap}.lv.over,.lv.leak,.lv.trouble,.lv.notfixed,.lv.ng{background:#fdeaea;color:#a11d1d;border:1px solid #eab6b6}.lv.near,.lv.draft,.lv.unknown,.lv.hold{background:#fff4d6;color:#7a5200;border:1px solid #ecd08a}.lv.ok,.lv.fixed{background:#e7f5ea;color:#1c5e2c;border:1px solid #addcb7}.lv.gray,.lv.na{background:#eef0f2;color:#4b5563;border:1px solid #d1d5db}'
       . 'input[type=text],input[type=password],input[type=search],input[type=file],select,textarea{width:100%;font-size:16px;font-family:inherit;border:2px solid var(--line);border-radius:11px;padding:9px 12px;background:#fff;color:var(--ink)}textarea{min-height:80px;line-height:1.7}'
       . 'label.f{display:block;font-size:13px;font-weight:800;margin:10px 0 4px}label.c{display:inline-flex;gap:6px;align-items:flex-start;margin:10px 12px 2px 0;font-size:14.5px;font-weight:700}label.c input{margin-top:6px}.req{color:#b42318}'
       . '.fg{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:0 12px}.fg>*{min-width:0}.w1{grid-column:span 6}.w2{grid-column:span 3}.w3{grid-column:span 2}.fg h3.g{grid-column:span 6;border-top:1px dashed var(--line);padding-top:10px;margin:14px 0 0;color:var(--bd)}'
       . '.grid2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px}.grid2>*{min-width:0}.grid4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.grid4>*{min-width:0}'
       . '.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%}table{border-collapse:collapse;width:100%;font-size:13.5px}th,td{border-bottom:1px solid var(--line);padding:7px 9px;text-align:left;vertical-align:top;word-break:break-word}th{background:#edf4e5;white-space:nowrap;font-size:12.5px}td.n,th.n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}td.d{white-space:nowrap}'
       . 'dl.meta{display:grid;grid-template-columns:max-content minmax(0,1fr);gap:3px 14px;margin:0;font-size:13.5px}dl.meta dt{color:var(--mut)}dl.meta dd{margin:0;word-break:break-word}'
       . '.stat{background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 14px;min-width:0;display:block}.stat b{display:block;font-size:24px;line-height:1.2}.stat span{font-size:12.5px;color:var(--mut)}a.stat{text-decoration:none;color:var(--ink)}.stat b.ng{color:#a11d1d}'
       . '.note{background:#fff8e6;border:1px solid #e9c46a;color:#5e4500;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.info{background:#f0f6e9;border:1px solid #c5dab2;color:#2f5518;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}'
       . '.demo{background:#fff8e6;border:1px solid #e3b440;color:#6b4d00;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.err{background:#fdeaea;border:1px solid #eab6b6;color:#8a2f2f;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}.ok-msg{background:#e7f5ea;border:1px solid #addcb7;color:#1c5e2c;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}'
       . '.bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.bar select{width:auto;max-width:100%}.bar input[type=search]{max-width:320px}li{overflow-wrap:anywhere}'
       . '.photos{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px}.photos figure{margin:0;background:#f6f8f3;border:1px solid var(--line);border-radius:10px;padding:6px}.photos img{width:100%;height:130px;object-fit:cover;border-radius:6px;display:block}.photos figcaption{font-size:12.5px;color:var(--mut);margin-top:4px;word-break:break-all}.photos .pdf{display:flex;align-items:center;justify-content:center;height:130px;background:#fff;border:1px dashed var(--line);border-radius:6px;font-weight:900;color:var(--bd);text-decoration:none}'
       . 'details.box{background:#f9fbf5;border:1px solid var(--line);border-radius:12px;padding:10px 14px;margin:8px 0}'
       . '.nw{white-space:nowrap}.lnk{border:0;background:none;color:var(--mut);text-decoration:underline;font:inherit;cursor:pointer;padding:0}h3.g{color:var(--bd)}.map{position:relative;min-width:640px;border:1px solid var(--line);border-radius:10px;background:#fff}.map img,.map .blank{display:block;width:100%}.map .blank{aspect-ratio:3/2;background:linear-gradient(var(--line) 1px,transparent 1px) 0 0/100% 10%,linear-gradient(90deg,var(--line) 1px,transparent 1px) 0 0/6.666% 100%}.pin{position:absolute;transform:translate(-50%,-50%);min-width:26px;text-align:center;white-space:nowrap;font-size:12.5px;font-weight:900;line-height:1.3;padding:3px 7px;border-radius:99px;border:2px solid #7b8790;background:#fff;color:var(--ink);text-decoration:none}.pin.s-ok{border-color:#2f8a4a;background:#e7f5ea;color:#1c5e2c}.pin.s-near{border-color:#c79a2a;background:#fff4d6;color:#7a5200}.pin.s-ng,.pin.s-over{border-color:#c03b3b;background:#fdeaea;color:#a11d1d}.pin.s-unknown{background:#eef0f2;color:#4b5563}.pin.new{border-color:var(--bd);background:var(--bd);color:#fff;pointer-events:none}'
       . '[hidden]{display:none!important}footer{text-align:center;font-size:12px;color:var(--mut);padding:14px 0 calc(26px + env(safe-area-inset-bottom))}footer a{color:var(--mut)}'
       . '@media(max-width:760px){.grid2{grid-template-columns:minmax(0,1fr)}.grid4{grid-template-columns:repeat(2,minmax(0,1fr))}.w2,.w3{grid-column:span 6}nav.tabs{margin-left:0;width:100%}.scroll-x>table{min-width:680px}.scroll-x>table.stack{min-width:0}.stack,.stack tbody,.stack tr,.stack td{display:block}.stack tr:first-child{display:none}.stack tr{border-bottom:1px solid var(--line);padding:8px 0}.stack td{border:0;padding:3px 0}}'
       . '@media print{header.top,.noprint,footer,.demo,.owner-bar{display:none!important}body{background:#fff;font-size:10.5pt}.card{border:0;padding:0;margin:0 0 10px}.wrap{max-width:none;padding:0}th{background:#eee!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}.scroll-x{overflow:visible}}'
       . '</style></head><body>';
}
function jm_top(string $on = ''): void
{
    $tabs = jm_office() ? array('' => 'ホーム', 'sites' => '場所と木', 'clients' => 'お客様', 'due' => '期限', 'insps' => '点検の記録', 'works' => '手入れと対応', 'report' => '報告書') : array('' => 'きょうの点検', 'sites' => '場所と木', 'insps' => '点検の記録', 'works' => '手入れと対応'); $me = $on !== 'login' ? jm_me() : null;
    echo '<header class="top"><div class="wrap"><a class="brand" href="' . h(jm_u()) . '"><img src="kjumoku-mascot.png" width="32" height="36" alt="Kurage"><span>' . JM_NAME . '<small>' . h(JM_ORG_NAME) . ($me ? '・' . h($me['name'] . '（' . jm_roles()[$me['role']] . '）') : '') . '</small></span></a>';
    if ($me) { echo '<nav class="tabs">'; foreach ($tabs as $p => $t) echo '<a class="' . ($p === $on ? 'on' : '') . '" href="' . h(jm_u($p)) . '">' . h($t) . '</a>'; echo '</nav>'; }
    echo '</div></header><div class="wrap">';
    if (JM_DEMO) echo '<div class="demo bar" style="justify-content:space-between"><span>これはデモです。入っているのは架空の会社と敷地の木の見本で、あなた専用です（ほかの人には見えません）。2日たつと消えます。</span><form method="post" action="' . h(jm_u('role')) . '">' . jm_csrf() . '<button class="btn gray sm" name="role" value="' . (jm_office() ? 'field' : 'office') . '">' . (jm_office() ? '現場担当の画面にする' : '事務の画面に戻す') . '</button></form></div>';
}
/** 画面と印刷の下に必ず出す断り。 */
function jm_disclaimer(): string { return 'この台帳は、目で見て分かる範囲の点検の記録です。木が倒れないこと・枝が落ちないことの証明ではなく、樹木医などの専門家の診断の代わりにもなりません。「未確認」「見られない」は、変わったことが無いという意味ではありません。'; }
function jm_foot(): void
{
    $me = http_response_code() === 200 || jm_in() ? jm_me() : null;
    echo '<p class="mut noprint" style="margin-top:16px">' . h(jm_disclaimer()) . ($me ? '確かめる先は <a href="' . h(jm_u('rules')) . '">決まりと出どころ</a> に載せています。' : '') . '</p></div><footer>' . JM_NAME;
    if ($me) echo '　<a href="' . h(jm_u('rules')) . '">決まりと出どころ</a>';
    if (jm_office()) echo '　<a href="' . h(jm_u('users')) . '">使う人</a>　<a href="' . h(jm_u('settings')) . '">設定</a>';
    if (!JM_DEMO && $me) echo '　<a href="' . h(jm_u('password')) . '">自分の合言葉</a>　<form method="post" action="' . h(jm_u('logout')) . '" style="display:inline">' . jm_csrf() . '<button class="lnk">ログアウト</button></form>';
    if (JM_DEMO) echo '<p style="margin:6px 0">これはデモです。<a href="./#ref=kjumoku-demo-foot">製品の説明を見る</a></p>';
    echo '</footer></body></html>';
}
function jm_404(string $why = '見つかりません', int $code = 404): void { http_response_code($code); jm_head($why . '｜' . JM_NAME); jm_top('x'); echo '<div class="card"><h1>' . h($why) . '</h1><a class="btn" href="' . h(jm_u()) . '">はじめの画面へ</a></div>'; jm_foot(); }
function jm_msgs(string $msg, string $err): string { return ($msg !== '' ? '<div class="ok-msg">' . h($msg) . '</div>' : '') . ($err !== '' ? '<div class="err">' . nl2br(h($err)) . '</div>' : ''); }
function jm_tag(string $cls, string $text): string { return '<span class="lv ' . h($cls) . '">' . h($text) . '</span>'; }
function jm_flash(?string $s = null): string { if ($s !== null) { $_SESSION['jm_flash'] = $s; return ''; } $m = (string)($_SESSION['jm_flash'] ?? ''); unset($_SESSION['jm_flash']); return $m; }
/** 期限の文字（画面と印刷の両方で使う）。分からないものは「未確認」。 */
function jm_due_text(array $d): string
{
    if ($d['st'] === 'unknown') return '未確認'; if ($d['st'] === 'na') return $d['why'];
    $n = jm_days(jm_today(), $d['date']); return $d['date'] . '（' . ($n < 0 ? -$n . '日過ぎた' : 'あと' . $n . '日') . '）';
}
function jm_due_cell(array $d): string
{
    if ($d['st'] === 'na') return jm_tag('gray', $d['why']); $why = '<br><span class="mut">' . h($d['why']) . '</span>'; if ($d['st'] === 'unknown') return jm_tag('unknown', '未確認') . $why;
    $n = jm_days(jm_today(), $d['date']); return '<b class="nw">' . h($d['date']) . '</b> ' . jm_tag($d['st'], $n < 0 ? -$n . '日過ぎた' : 'あと' . $n . '日') . $why;
}
function jm_judge_tag(string $j): string { $x = jm_judges()[$j] ?? null; return $x ? jm_tag($x[1], $x[0]) : jm_tag('unknown', '未確認'); }
function jm_result_tag(array $v): string { $r = jm_result($v); return jm_tag($r['st'], $r['text']) . ($r['top'] !== '' ? ' ' . jm_tag($r['top'] === 'D' ? 'ng' : 'near', '参考の段階 ' . $r['top']) : ''); }
function jm_u_na(string $x): string { return $x !== '' ? h($x) : jm_tag('unknown', '未確認'); }
function jm_near_text(array $t): string { return implode('・', array_map(fn($k) => jm_near()[$k] ?? '', jm_json((string)$t['near']))); }
function jm_get_i(string $k): int { return is_scalar($_GET[$k] ?? 0) ? (int)($_GET[$k] ?? 0) : 0; }
function jm_get_s(string $k): string { return is_string($_GET[$k] ?? '') ? ($_GET[$k] ?? '') : ''; }
function jm_post_s(string $k, int $n = 300): string { return is_string($_POST[$k] ?? '') ? mb_substr(trim(mb_scrub($_POST[$k] ?? '', 'UTF-8')), 0, $n) : ''; }
function jm_once(): string { return is_string($_POST['once'] ?? null) && preg_match('/^[a-f0-9]{24}$/', $_POST['once']) ? $_POST['once'] : bin2hex(random_bytes(12)); }
function jm_once_js(): string { return '<script>(function(){var f=document.querySelector("form[data-once]");if(!f)return;f.addEventListener("submit",function(e){if(f.dataset.sent){e.preventDefault();return}f.dataset.sent=1});addEventListener("pageshow",function(){delete f.dataset.sent})})()</script>'; }
function jm_begin(string $title, string $tab, string $btn = '', string $err = ''): void { jm_head($title . '｜' . JM_NAME); jm_top($tab); echo jm_msgs(jm_flash(), $err) . jm_h1($title, $btn); }
function jm_card(string $h, string $body): string { return '<div class="card"><h2>' . h($h) . '</h2>' . $body . '</div>'; }

function jm_fields(array $spec, array $v): string
{
    $o = '<div class="fg">';
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text'; $val = (string)($v[$k] ?? ''); $w = 'w' . ($f['w'] ?? 2);
        if (!empty($f['g'])) $o .= '<h3 class="g" data-g="' . h($k) . '">' . h($f['g']) . '</h3>';
        $lab = h($f['l']) . (!empty($f['req']) ? ' <span class="req">*</span>' : ''); $help = !empty($f['help']) ? '<p class="mut" style="margin:2px 0 0">' . h($f['help']) . '</p>' : '';
        if ($t === 'check') { $o .= '<div class="' . $w . '" data-f="' . h($k) . '"><label class="c"><input type="checkbox" id="f_' . h($k) . '" name="' . h($k) . '" value="1"' . ((int)$val ? ' checked' : '') . '> <span>' . $lab . '</span></label>' . $help . '</div>'; continue; }
        $o .= '<div class="' . $w . '" data-f="' . h($k) . '"><label class="f" for="f_' . h($k) . '">' . $lab . '</label>';
        if ($t === 'select' || $t === 'ref') { $o .= '<select id="f_' . h($k) . '" name="' . h($k) . '">'; foreach ($f['o'] ?? array('' => '（なし）') as $ok => $ot) $o .= '<option value="' . h($ok) . '"' . ((string)$ok === $val ? ' selected' : '') . '>' . h($ot) . '</option>'; $o .= '</select>'; }
        elseif ($t === 'textarea') $o .= '<textarea id="f_' . h($k) . '" name="' . h($k) . '">' . h($val) . '</textarea>';
        else $o .= '<input type="text" id="f_' . h($k) . '" name="' . h($k) . '" value="' . h($val) . '" placeholder="' . h($f['ph'] ?? ($t === 'date' ? '2026-04-01' : '')) . '"' . ($t === 'num' ? ' inputmode="decimal"' : '') . ($t === 'date' ? ' autocomplete="off"' : '') . '>';
        $o .= $help . '</div>';
    }
    return $o . '</div>';
}
/** 送られた値を欄の決まりで読む。戻り値は [値, エラー]。読めない値は、黙って空にしない。 */
function jm_read(array $spec, array $src): array
{
    $v = array(); $err = '';
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text'; $in = $src[$k] ?? ''; $in = is_scalar($in) ? (string)$in : '';
        if ($t === 'check') { $v[$k] = $in !== '' && $in !== '0' ? 1 : 0; continue; }
        $raw = trim(mb_scrub($in, 'UTF-8')); $e = '';
        if (!empty($f['req']) && $raw === '') $e = $f['l'] . ($t === 'select' ? 'を選んでください。' : 'を入れてください。');
        if ($t === 'date' && $raw !== '') { $d = jm_date($raw); if ($d === '') $e = $f['l'] . '「' . mb_substr($raw, 0, 30) . '」は、暦に無いか読めない日付です。2026-04-01 のように入れてください。'; $raw = $d ?: $raw; }
        if ($t === 'num' && $raw !== '') { $x = jm_num($raw, (float)$f['max']); if ($x === null) $e = $f['l'] . '「' . mb_substr($raw, 0, 30) . '」は、' . $f['max'] . ' までの数（小数は1けた）で入れてください。'; $raw = $x ?? $raw; }
        if ($t === 'select' && !array_key_exists($raw, $f['o'])) { $e = $f['l'] . 'の値が選ぶ欄にありません。'; $raw = ''; }
        if ($e !== '' && $err === '') $err = $e;
        $v[$k] = mb_substr((string)$raw, 0, $t === 'textarea' ? 4000 : 300);
    }
    return array($v, $err);
}
function jm_h1(string $t, string $btn = ''): string { return '<div class="bar" style="justify-content:space-between"><h1>' . h($t) . '</h1><div class="bar noprint">' . $btn . '</div></div>'; }
function jm_a(string $label, string $p, array $q = array(), string $cls = 'btn ghost sm'): string { return '<a class="' . $cls . '" href="' . h(jm_u($p, $q)) . '">' . h($label) . '</a>'; }
/** $stack=true は、スマホで1行ずつ縦に並べる（押す所が画面の外に出ないように）。 */
function jm_table(array $head, array $rows, string $empty, bool $stack = false): string
{
    if (!$rows) return '<p class="mut">' . h($empty) . '</p>';
    $o = '<div class="scroll-x"><table' . ($stack ? ' class="stack"' : '') . '><tr>'; foreach ($head as $x) $o .= '<th>' . h($x) . '</th>'; $o .= '</tr>';
    foreach ($rows as $r) { $o .= '<tr>'; foreach ($r as $c) $o .= '<td>' . $c . '</td>'; $o .= '</tr>'; }
    return $o . '</table></div>';
}
/** 登録と直しの共通の形。 */
function jm_edit_form(string $title, array $spec, array $v, string $err, string $del, string $tab, string $lead = ''): void
{
    jm_head($title . '｜' . JM_NAME); jm_top($tab);
    echo '<div class="card"><h1>' . h($title) . '</h1>' . ($lead !== '' ? '<p class="mut">' . h($lead) . '</p>' : '') . jm_msgs('', $err) . '<form method="post">' . jm_csrf() . jm_fields($spec, $v) . '<p style="margin-top:14px"><button class="btn" name="save" value="1">保存する</button></p></form>'
       . ($del !== '' ? '<form method="post" onsubmit="return confirm(\'消します。元に戻せません。よろしいですか？\')">' . jm_csrf() . '<button class="btn gray sm" name="del" value="1">' . h($del) . '</button></form>' : '') . '</div>';
    jm_foot();
}
/* ----- 写真・書類 ----- */
function jm_files(string $owner, int $id, bool $pub = false): array { return jm_all('SELECT * FROM files WHERE owner = ? AND owner_id = ?' . ($pub ? ' AND pub = 1' : '') . ' ORDER BY id', array($owner, $id)); }
/** 写真を読み直して書き出す。スマホの写真に入っている撮影の場所（GPS）などの情報は、ここで落ちる。長い辺は 1600px まで。戻り値はエラーの言葉。 */
function jm_photo_write(string $src, string $mime, string $dst): string
{
    $s = @getimagesize($src); if (!$s || $s[0] < 1 || $s[1] < 1) return '写真を読めませんでした。';
    if ($s[0] * $s[1] > 50000000) return '写真の画素数が大きすぎます（5,000万画素まで）。';
    @ini_set('memory_limit', '512M'); $im = $mime === 'image/png' ? @imagecreatefrompng($src) : @imagecreatefromjpeg($src); if (!$im) return '写真を読めませんでした。';
    $o = 1; if ($mime === 'image/jpeg' && function_exists('exif_read_data')) $o = (int)((@exif_read_data($src) ?: array())['Orientation'] ?? 1);
    $k = min(1, 1600 / max($s[0], $s[1])); $w = max(1, (int)round($s[0] * $k)); $h = max(1, (int)round($s[1] * $k));
    $n = imagecreatetruecolor($w, $h); imagefill($n, 0, 0, imagecolorallocate($n, 255, 255, 255)); imagecopyresampled($n, $im, 0, 0, 0, 0, $w, $h, $s[0], $s[1]); imagedestroy($im);
    $deg = array(3 => 180, 6 => -90, 8 => 90)[$o] ?? 0; if ($deg) { $r = imagerotate($n, $deg, 0); if ($r) $n = $r; }
    return imagejpeg($n, $dst, 82) ? '' : '写真を置けませんでした。';
}
/** アップロードされたファイルを置く。写真は JPEG に書き直す。PDF は図面と、診断の報告書などの書類だけ。戻り値はエラーの言葉（'' なら置けた・送られていない）。 */
function jm_save_file(string $owner, int $id, array $f, string $caption = '', int $pub = 0): string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
    if ($f['error'] !== UPLOAD_ERR_OK) return 'ファイルを受け取れませんでした（大きすぎる可能性があります）。';
    $max = (JM_DEMO ? 3 : (int)JM_FILE_MAX_MB) * 1024 * 1024; if ($f['size'] > $max) return 'ファイルは ' . ($max / 1048576) . 'MB までです。';
    $w = $pub ? jm_overclaim($caption) : ''; if ($w !== '') return '写真の説明に、約束と受け取られる言葉（' . $w . '）があります。写真は置いていません。';
    $pdf = in_array($owner, array('site', 'work'), true); $head = (string)file_get_contents($f['tmp_name'], false, null, 0, 8); $dir = jm_dir() . '/files'; if (!is_dir($dir)) mkdir($dir, 0700, true);
    $mime = str_starts_with($head, "\xFF\xD8\xFF") ? 'image/jpeg' : ($head === "\x89PNG\r\n\x1A\n" ? 'image/png' : ($pdf && str_starts_with($head, '%PDF-') ? 'application/pdf' : ''));
    if ($mime === '') return $pdf ? 'ファイルは PDF・JPEG・PNG を選んでください。' : '写真は JPEG か PNG を選んでください。';
    $name = bin2hex(random_bytes(12)) . ($mime === 'application/pdf' ? '.pdf' : '.jpg');
    if ($mime === 'application/pdf') { if (!copy($f['tmp_name'], $dir . '/' . $name)) return 'ファイルを置けませんでした。'; }
    else { $e = jm_photo_write($f['tmp_name'], $mime, $dir . '/' . $name); if ($e !== '') return $e; $mime = 'image/jpeg'; }
    jm_insert('files', array('owner' => $owner, 'owner_id' => $id, 'name' => mb_substr(basename((string)$f['name']), 0, 120), 'path' => $name, 'mime' => $mime, 'size' => (int)filesize($dir . '/' . $name), 'caption' => mb_substr(trim(mb_scrub($caption, 'UTF-8')), 0, 120), 'pub' => $pub));
    return '';
}
/** 複数のファイル（name="photo[]"）をまとめて置く。 */
function jm_save_files(string $owner, int $id, array $files, string $cap, int $pub): string
{
    if (!isset($files['name']) || !is_array($files['name'])) return ''; $errs = array();
    foreach (array_keys($files['name']) as $i) { $e = jm_save_file($owner, $id, array('name' => $files['name'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]), $cap, $pub); if ($e !== '') $errs[] = $e; }
    return implode(' ', array_unique($errs));
}
function jm_files_block(string $owner, int $id): string
{
    $fs = jm_files($owner, $id); if (!$fs) return '<p class="mut">まだありません。</p>'; $o = '<div class="photos">';
    foreach ($fs as $f) {
        $u = h(jm_u('file', array('id' => $f['id']))); $n = h($f['caption'] !== '' ? $f['caption'] : ($f['mime'] === 'application/pdf' ? $f['name'] : '写真 ' . $f['id']));
        $o .= '<figure><a ' . ($f['mime'] === 'application/pdf' ? 'class="pdf" ' : '') . 'href="' . $u . '" target="_blank" rel="noopener">' . ($f['mime'] === 'application/pdf' ? 'PDF' : '<img src="' . $u . '" alt="' . $n . '" loading="lazy">') . '</a><figcaption>' . $n . (in_array($owner, array('insp', 'work', 'tree'), true) && $f['mime'] !== 'application/pdf' ? '<br>' . jm_tag((int)$f['pub'] ? 'ok' : 'gray', (int)$f['pub'] ? '報告書に載せる' : '社内だけ') : '') . '</figcaption>';
        if (jm_office()) $o .= '<form method="post" class="bar" action="' . h(jm_u('file_edit', array('id' => $f['id']))) . '">' . jm_csrf() . (in_array($owner, array('insp', 'work', 'tree'), true) && $f['mime'] !== 'application/pdf' ? '<button class="btn gray sm" name="pub" value="' . ((int)$f['pub'] ? 0 : 1) . '">' . ((int)$f['pub'] ? '社内だけにする' : '報告書に載せる') . '</button>' : '') . '<button class="btn gray sm" name="del" value="1" onclick="return confirm(\'このファイルを消します。元に戻せません。\')">消す</button></form>';
        $o .= '</figure>';
    }
    return $o . '</div>';
}
function jm_delete_files(string $owner, int $id): void { foreach (jm_files($owner, $id) as $f) @unlink(jm_dir() . '/files/' . basename((string)$f['path'])); jm_exec('DELETE FROM files WHERE owner = ? AND owner_id = ?', array($owner, $id)); }
/** 送る前に、スマホの中で写真を小さくする（電波の弱い所でも送れるように）。できない端末では、そのまま送る。 */
function jm_shrink_js(): string
{
    return '<script>document.querySelectorAll("input[type=file][data-shrink]").forEach(function(el){el.addEventListener("change",async function(){if(el.dataset.busy||!window.createImageBitmap||!window.DataTransfer)return;var f=el.closest("form"),bs=f.querySelectorAll("button"),n=el.parentNode.querySelector(".shr");el.dataset.busy=1;bs.forEach(function(b){b.disabled=true});n.textContent="写真を準備しています…";try{var dt=new DataTransfer();for(var x of el.files){if(!/^image\/(jpeg|png)$/.test(x.type)){dt.items.add(x);continue}try{var b=await createImageBitmap(x,{imageOrientation:"from-image"}),k=Math.min(1,1600/Math.max(b.width,b.height)),c=document.createElement("canvas");c.width=Math.round(b.width*k);c.height=Math.round(b.height*k);var g=c.getContext("2d");g.fillStyle="#fff";g.fillRect(0,0,c.width,c.height);g.drawImage(b,0,0,c.width,c.height);var y=await new Promise(function(r){c.toBlob(r,"image/jpeg",0.82)});dt.items.add(y?new File([y],x.name.replace(/\.\w+$/,"")+".jpg",{type:"image/jpeg"}):x)}catch(e){dt.items.add(x)}}el.files=dt.files}catch(e){}n.textContent=el.files.length+" 枚";bs.forEach(function(b){b.disabled=false});delete el.dataset.busy})})</script>';
}
/* ================= 入口 ================= */
/** 現場担当が開ける画面。ここに無い画面（お客様・報告書・CSV・使う人・設定など）は、サーバー側で断る。 */
function jm_field_pages(): array { return array('', 'sites', 'site', 'walk', 'tree', 'insps', 'insp_edit', 'works', 'work_done', 'file', 'print', 'rules', 'role', 'password', 'logout'); }
if (PHP_SAPI !== 'cli' || getenv('JM_WEB_TEST')) {
    if (($_GET['api'] ?? '') === 'mcp') { jm_api_mcp(); exit; }
    jm_session_start();
    $p = jm_get_s('p'); $id = jm_get_i('id');
    if ($p === 'login' || !jm_in()) { jm_page_login(); exit; }
    if (jm_post() && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { jm_404('送った写真が大きすぎて、受け取れませんでした。枚数を減らして、もう一度送ってください（記録は保存されていません）', 413); exit; }
    if (jm_post() && !jm_csrf_ok()) { jm_404('画面が古くなっています。前の画面を開き直して、もう一度送ってください', 400); exit; }
    $pages = array('' => 'home') + array_combine($x = array('clients', 'client', 'client_edit', 'sites', 'site', 'site_edit', 'map', 'walk', 'tree', 'tree_edit', 'insps', 'insp_edit', 'works', 'work_edit', 'work_done', 'due', 'report', 'users', 'user_edit', 'password', 'import', 'csv', 'print', 'file', 'file_edit', 'file_add', 'settings', 'rules', 'role', 'logout'), $x);
    if (!isset($pages[$p]) || ($p === 'role' && !JM_DEMO) || (JM_DEMO && in_array($p, array('user_edit', 'password', 'logout'), true))) jm_404();
    elseif (!jm_office() && !in_array($p, jm_field_pages(), true)) jm_404('この画面は、事務の人だけが開けます', 403);
    else ('jm_page_' . $pages[$p])($id);
    exit;
}

function jm_page_role(): void { if (jm_post()) $_SESSION['jm_demo_role'] = ($_POST['role'] ?? '') === 'field' ? 'field' : 'office'; jm_go(jm_u()); }
function jm_page_logout(): void { if (jm_post()) { $_SESSION = array(); session_regenerate_id(true); } jm_go(jm_u()); }
/** ログイン。使う人がまだ1人もいないときだけ、設定の合言葉で最初の事務の人を登録する。 */
function jm_page_login(): void
{
    if (JM_DEMO) { jm_go(jm_u()); return; }
    $err = ''; $first = jm_count('SELECT COUNT(*) FROM users') === 0; $login = jm_post_s('login', 40); $name = jm_post_s('name', 60); $pass = is_string($_POST['pass'] ?? null) ? $_POST['pass'] : '';
    if (jm_post() && !isset($_POST['enter'])) { http_response_code(401); $err = '入り直しが必要です。送った内容は保存されていません（使う人の停止・合言葉の変更・時間切れのときに出ます）。'; }
    elseif (jm_post()) {
        if (!jm_gate('login_fail.json', $first ? '' : $login)) { http_response_code(429); $err = '間違いが続いたため、しばらく止めています。10分ほどたってから入ってください。'; }
        elseif ($first) {
            if (JM_SETUP_PASS === '') $err = '最初の登録の合言葉（JM_SETUP_PASS）が設定されていません。kjumoku_config.php に書いてください。';
            elseif (!hash_equals((string)JM_SETUP_PASS, is_string($_POST['setup'] ?? null) ? $_POST['setup'] : '')) { $err = '最初の登録の合言葉が違います。'; usleep(400000); }
            elseif (!preg_match('/^[A-Za-z0-9._@-]{2,40}$/', $login) || $name === '') $err = '入るときの名前（半角の英数字 2文字以上）と、表示する名前を入れてください。';
            elseif (($e = jm_pass_check($pass, $login)) !== '') $err = $e;
            else { jm_exec("INSERT INTO users (login, name, role, hash, stamp, created_at, updated_at) SELECT ?, ?, 'office', ?, ?, ?, ? WHERE NOT EXISTS (SELECT 1 FROM users)", array($login, $name, password_hash($pass, PASSWORD_DEFAULT), jm_new_stamp(), jm_now(), jm_now())); $u = jm_one('SELECT * FROM users WHERE login = ?', array($login)); if ($u && password_verify($pass, $u['hash'])) { jm_gate('login_fail.json', '', true); jm_enter($u); jm_flash('最初の人を登録しました。JM_SETUP_PASS は、もう使いません。設定ファイルから消してかまいません。'); jm_go(jm_u()); return; } $err = 'もう登録されています。入り直してください。'; }
        } else {
            $u = jm_one('SELECT * FROM users WHERE login = ? COLLATE NOCASE', array($login)); $ok = password_verify($pass, $u['hash'] ?? '$2y$10$abcdefghijklmnopqrstuuW5p4y0G5C1xqGq9N0S7b0m2QkL5xj6K') && $u;   // 名前が無いときも同じだけ計算する
            if ($ok && (int)$u['active'] === 1) { jm_gate('login_fail.json', $login, true); if (password_needs_rehash($u['hash'], PASSWORD_DEFAULT)) { $u['hash'] = password_hash($pass, PASSWORD_DEFAULT); jm_exec('UPDATE users SET hash = ? WHERE id = ?', array($u['hash'], (int)$u['id'])); } jm_exec('UPDATE users SET last_at = ? WHERE id = ?', array(jm_now(), (int)$u['id'])); jm_enter($u); jm_go(jm_u()); return; }
            $err = '名前か合言葉が違うか、いまは使えない人です。'; usleep(400000);
        }
    }
    jm_head(($first ? '最初の登録' : 'ログイン') . '｜' . JM_NAME); jm_top('login');
    echo '<div class="card" style="max-width:460px;margin:30px auto"><h1>' . ($first ? '最初の人を登録する' : 'ログイン') . '</h1>' . jm_msgs('', $err) . '<form method="post" action="' . h(jm_u('login')) . '">' . ($first ? '<p class="mut">まだ誰も登録されていません。設定ファイルの JM_SETUP_PASS を入れて、事務の人を1人登録します。</p><label class="f" for="setup">最初の登録の合言葉（JM_SETUP_PASS）</label><input type="password" id="setup" name="setup" autocomplete="off"><label class="f" for="name">表示する名前</label><input type="text" id="name" name="name" value="' . h($name) . '">' : '')
       . '<label class="f" for="login">入るときの名前</label><input type="text" id="login" name="login" value="' . h($login) . '" autocomplete="username" autocapitalize="none"><label class="f" for="pass">合言葉' . ($first ? '（' . JM_PASS_MIN . '文字以上）' : '') . '</label><input type="password" id="pass" name="pass" autocomplete="' . ($first ? 'new' : 'current') . '-password"><p style="margin-top:12px"><button class="btn" name="enter" value="1">' . ($first ? '登録して入る' : '入る') . '</button></p></form></div>'; jm_foot();
}

/* ----- 使う人 ----- */
function jm_page_users(): void
{
    jm_begin('使う人', 'x', JM_DEMO ? '' : jm_a('人を足す', 'user_edit', array(), 'btn sm'));
    echo '<div class="card">' . jm_table(array('名前', '入るときの名前', '役割', 'いま', '最後に入った時', ''), array_map(fn($u) => array('<b>' . h($u['name']) . '</b>', h($u['login']), h(jm_roles()[$u['role']]), (int)$u['active'] ? jm_tag('ok', '使える') : jm_tag('gray', '停止'), h(substr($u['last_at'], 0, 16)) ?: '—', JM_DEMO ? '' : jm_a('直す・停止する', 'user_edit', array('id' => $u['id']))), jm_all('SELECT * FROM users ORDER BY active DESC, role DESC, id')), 'まだいません。', true)
       . '<p class="mut">停止した人、合言葉や役割を変えた人は、開いたままの画面でも次の操作から入り直しになります。点検の記録には、入った人の名前が残ります。</p><p class="mut">事務は全部の画面、現場担当は場所と木を見ること・点検を入れること・決まった手入れを済みにすることができます。</p></div>'; jm_foot();
}
function jm_page_user_edit(int $id): void
{
    $u = $id ? jm_get('users', $id) : array('login' => '', 'name' => '', 'role' => 'field', 'active' => 1); if (!$u) { jm_404('人が見つかりません'); return; } $err = '';
    if (jm_post()) {
        $n = array('login' => jm_post_s('login', 40), 'name' => jm_post_s('name', 60), 'role' => jm_post_s('role') === 'office' ? 'office' : 'field', 'active' => isset($_POST['active']) ? 1 : 0); $pass = is_string($_POST['pass'] ?? null) ? $_POST['pass'] : '';
        if (!preg_match('/^[A-Za-z0-9._@-]{2,40}$/', $n['login'])) $err = '入るときの名前は、半角の英数字と . _ @ - で、2〜40文字にしてください。'; elseif ($n['name'] === '') $err = '表示する名前を入れてください。';
        elseif (jm_one('SELECT id FROM users WHERE login = ? COLLATE NOCASE AND id <> ?', array($n['login'], $id))) $err = '同じ「入るときの名前」の人がいます。';
        elseif (!$id && $pass === '') $err = '最初の合言葉を入れてください。'; elseif ($pass !== '' && ($e = jm_pass_check($pass, $n['login'])) !== '') $err = $e;
        elseif ($id && $u['role'] === 'office' && (int)$u['active'] && ($n['role'] !== 'office' || !$n['active']) && !jm_other_office($id)) $err = '入れる事務の人が、ほかにいません。先に別の事務の人を足してください。';
        if ($err === '') {
            if ($pass !== '') $n['hash'] = password_hash($pass, PASSWORD_DEFAULT); if (!$id || $pass !== '' || $n['role'] !== $u['role'] || $n['active'] !== (int)$u['active']) $n['stamp'] = jm_new_stamp();
            if ($id) jm_update('users', $id, $n); else $id = jm_insert('users', $n); if ($id === (int)jm_me()['id'] && isset($n['stamp']) && $n['active']) $_SESSION['jm_in']['fp'] = jm_fp(jm_get('users', $id));
            jm_flash('保存しました。' . (isset($n['stamp']) ? '前の画面が開いたままでも、入り直しになります。' : '')); jm_go(jm_u('users')); return;
        }
        $u = $n + $u;
    }
    jm_begin($id ? '使う人を直す' : '使う人を足す', 'x', '', $err);
    echo '<div class="card"><form method="post">' . jm_csrf() . '<div class="fg"><div class="w2"><label class="f" for="name">表示する名前（点検の記録と報告に出ます）</label><input type="text" id="name" name="name" value="' . h($u['name']) . '"></div><div class="w2"><label class="f" for="login">入るときの名前（半角の英数字）</label><input type="text" id="login" name="login" value="' . h($u['login']) . '" autocomplete="off" autocapitalize="none"></div><div class="w2"><label class="f" for="role">役割</label><select id="role" name="role">';
    foreach (jm_roles() as $k => $l) echo '<option value="' . $k . '"' . ($u['role'] === $k ? ' selected' : '') . '>' . h($l) . '</option>';
    echo '</select></div><div class="w2"><label class="f" for="pass">' . ($id ? '新しい合言葉（変えるときだけ）' : '最初の合言葉') . '</label><input type="password" id="pass" name="pass" autocomplete="new-password"><p class="mut" style="margin:2px 0 0">' . JM_PASS_MIN . '文字以上。本人は、あとから「自分の合言葉」で変えられます</p></div><div class="w1"><label class="c"><input type="checkbox" name="active" value="1"' . ((int)$u['active'] ? ' checked' : '') . '> <span>使える（印を外すと停止。開いたままの画面も止まります）</span></label></div></div><p style="margin-top:14px"><button class="btn">保存する</button></p></form><p class="mut">点検の記録に名前が残るので、人は消せません。辞めた人は停止にします。</p></div>'; jm_foot();
}
function jm_page_password(): void
{
    $err = ''; $u = jm_me(); $g = fn(string $k) => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    if (jm_post()) {
        if (!jm_gate('login_fail.json', $u['login'])) { http_response_code(429); $err = '間違いが続いたため、しばらく止めています。10分ほどたってからやり直してください。'; }
        elseif (!password_verify($g('old'), $u['hash'])) { $err = 'いまの合言葉が違います。'; usleep(400000); }
        else { jm_gate('login_fail.json', $u['login'], true); if ($g('new') !== $g('new2')) $err = '新しい合言葉の2つの欄が違います。'; else $err = jm_pass_check($g('new'), $u['login']); if ($err === '') { jm_update('users', (int)$u['id'], array('hash' => password_hash($g('new'), PASSWORD_DEFAULT), 'stamp' => jm_new_stamp())); jm_enter(jm_get('users', (int)$u['id'])); jm_flash('合言葉を変えました。ほかの端末で開いている画面は、入り直しになります。'); jm_go(jm_u()); return; } }
    }
    jm_begin('自分の合言葉を変える', 'x', '', $err); echo '<div class="card" style="max-width:460px"><form method="post">' . jm_csrf(); foreach (array('old' => 'いまの合言葉', 'new' => '新しい合言葉（' . JM_PASS_MIN . '文字以上）', 'new2' => '新しい合言葉（もう一度）') as $k => $l) echo '<label class="f" for="' . $k . '">' . $l . '</label><input type="password" id="' . $k . '" name="' . $k . '" autocomplete="' . ($k === 'old' ? 'current' : 'new') . '-password">'; echo '<p style="margin-top:12px"><button class="btn">変える</button></p></form></div>'; jm_foot();
}

/* ----- ホーム ----- */
function jm_tlink(array $t, string $id = 'id'): string { return '<a href="' . h(jm_u('tree', array('id' => $t[$id]))) . '"><b>' . h(jm_tname($t)) . '</b></a>'; }
function jm_site_stat(int $site): array { $o = array('n' => 0, 'over' => 0, 'near' => 0, 'unknown' => 0, 'ok' => 0); foreach (jm_trees($site, true) as $t) { $o['n']++; $o[jm_due($t)['st']]++; } return $o; }
function jm_stat_tags(array $s): string { return trim(($s['over'] ? jm_tag('over', '過ぎた ' . $s['over']) . ' ' : '') . ($s['near'] ? jm_tag('near', '近い ' . $s['near']) . ' ' : '') . ($s['unknown'] ? jm_tag('unknown', '未確認 ' . $s['unknown']) : '')) ?: ($s['n'] ? jm_tag('ok', 'まだ先') : '—'); }
function jm_site_rows(string $w = "s.state = 'use'"): array { return jm_all("SELECT s.*, c.name cname, c.kind ckind FROM sites s JOIN clients c ON c.id = s.client_id WHERE $w ORDER BY c.kana, c.name, s.name"); }
function jm_page_home(): void
{
    $of = jm_office(); $ss = jm_site_rows(); $sum = array('n' => 0, 'over' => 0, 'near' => 0, 'unknown' => 0, 'ok' => 0); $st = array(); foreach ($ss as $s) { $st[$s['id']] = $x = jm_site_stat((int)$s['id']); foreach ($x as $k => $v) $sum[$k] += $v; } $w = jm_works(); $hot = array_values(array_filter($w, fn($x) => in_array($x['kind'], array('oukyu', 'shindan'), true))); $ask = count(array_filter($w, fn($x) => $x['state'] === 'asked')); $go = array_values(array_filter($w, fn($x) => $x['state'] === 'ok'));
    jm_begin($of ? 'ホーム' : 'きょうの点検　' . jm_today(), '', $of ? jm_a('木を CSV で入れる', 'import') : '');
    $b = fn(string $p, int $n, string $l, bool $ng) => ($of || $p === 'works' ? '<a class="stat" href="' . h(jm_u($p)) . '">' : '<span class="stat">') . '<b' . ($ng && $n ? ' class="ng"' : '') . '>' . $n . '</b><span>' . h($l) . '</span>' . ($of || $p === 'works' ? '</a>' : '</span>');
    echo '<div class="grid4">' . $b('due', $sum['over'], '点検の期限を過ぎた木', true) . $b('due', $sum['near'], '期限が近い木', false) . $b('works', count($hot), '急ぎの対応・専門家の診断（まだ）', true) . ($of ? $b('works', $ask, 'お客様の返事待ち', false) : $b('works', count($go), 'することが決まった手入れ', false)) . '</div>';
    if (!$ss) echo '<div class="info">はじめに、' . ($of ? 'お客様 → 場所 → 木の順に入れます。木が多いときは CSV でまとめて入れられます。' : '事務の人に、場所と木を入れてもらってください。') . '</div>';
    if ($hot) echo jm_card('急ぎの対応・専門家の診断（まだ終わっていない）', jm_work_table($hot, true));
    echo jm_card('場所ごとの点検', jm_table(array('場所', '木', '期限', ''), array_map(fn($s) => array('<a href="' . h(jm_u('site', array('id' => $s['id']))) . '"><b>' . h($s['name']) . '</b></a><br><span class="mut">' . h($s['cname']) . '</span>', $st[$s['id']]['n'] . ' 本', jm_stat_tags($st[$s['id']]), jm_a('順に点検する', 'walk', array('site' => $s['id']), 'btn sm')), $ss), '点検中の場所はまだありません。', true));
    if (!$of) { echo jm_card('することが決まった手入れ', jm_work_table($go, true)); jm_foot(); return; }
    $dr = jm_all("SELECT i.id, i.done_on, i.draft_by, t.no, t.species FROM insps i JOIN trees t ON t.id = i.tree_id WHERE i.status = 'draft' ORDER BY i.id DESC"); $rd = jm_all("SELECT r.*, s.name sname FROM reports r JOIN sites s ON s.id = r.site_id WHERE r.draft <> '' ORDER BY r.id DESC");
    if ($dr || $rd) { $l = ''; foreach ($dr as $r) $l .= '<li><a href="' . h(jm_u('insp_edit', array('id' => $r['id']))) . '">' . h($r['done_on'] . ' 点検の記録：' . jm_tname($r)) . '</a> <span class="mut">' . h($r['draft_by']) . '</span></li>'; foreach ($rd as $r) $l .= '<li><a href="' . h(jm_u('report', array('site' => $r['site_id'], 'from' => $r['d_from'], 'to' => $r['d_to']))) . '">' . h('報告書のまとめ：' . $r['sname'] . '（' . $r['d_from'] . '〜' . $r['d_to'] . '）') . '</a> <span class="mut">' . h($r['draft_by']) . '</span></li>'; echo jm_card('AI の下書き（まだ記録になっていません）', '<ul>' . $l . '</ul>'); }
    $al = array(); $t = jm_today();
    foreach ($w as $x) { if ($x['state'] === 'plan') $al[] = array('お客様にまだ伝えていません：' . $x['sname'] . ' ' . jm_tname($x) . ' ' . jm_work_kinds()[$x['kind']][0], 'work_edit', array('id' => $x['id'])); elseif ($x['state'] === 'asked' && ($n = jm_days($x['told_on'], $t)) >= jm_soon('reply')) $al[] = array('返事を ' . $n . '日 待っています：' . $x['sname'] . ' ' . jm_tname($x), 'work_edit', array('id' => $x['id'])); elseif ($x['state'] === 'ok' && $x['plan_on'] !== '' && $x['plan_on'] < $t) $al[] = array('予定の日（' . $x['plan_on'] . '）を過ぎています：' . $x['sname'] . ' ' . jm_tname($x) . ' ' . jm_work_kinds()[$x['kind']][0], 'work_edit', array('id' => $x['id'])); }
    foreach (jm_all("SELECT c.* FROM clients c WHERE c.contract_to <> '' AND EXISTS (SELECT 1 FROM sites s WHERE s.client_id = c.id AND s.state = 'use')") as $c) { $x = jm_days($t, $c['contract_to']); if ($x <= jm_soon('contract')) $al[] = array('契約の終わり ' . $c['contract_to'] . ($x < 0 ? '（過ぎています）' : '（あと' . $x . '日）') . '：' . $c['name'], 'client', array('id' => $c['id'])); }
    if ($al) { $l = ''; foreach (array_slice($al, 0, 15) as $x) $l .= '<li><a href="' . h(jm_u($x[1], $x[2])) . '">' . h($x[0]) . '</a></li>'; echo jm_card('確かめること', '<ul>' . $l . '</ul>' . (count($al) > 15 ? '<p class="mut">ほか ' . (count($al) - 15) . ' 件</p>' : '')); } jm_foot();
}

/* ----- お客様 ----- */
function jm_page_clients(): void
{
    jm_begin('お客様', 'clients', jm_a('お客様を足す', 'client_edit', array(), 'btn sm'));
    echo '<div class="card">' . jm_table(array('お客様', '場所', '期限', '契約の終わり'), array_map(function ($c) { $ss = jm_all('SELECT * FROM sites WHERE client_id = ? ORDER BY name', array((int)$c['id'])); $x = array('n' => 0, 'over' => 0, 'near' => 0, 'unknown' => 0, 'ok' => 0); foreach ($ss as $s) foreach (jm_site_stat((int)$s['id']) as $k => $n) $x[$k] += $n; return array('<a href="' . h(jm_u('client', array('id' => $c['id']))) . '"><b>' . h($c['name']) . '</b></a><br><span class="mut">' . h(jm_client_kinds()[$c['kind']] ?? '') . '</span>', h(implode('・', array_column($ss, 'name'))) . '（木 ' . $x['n'] . ' 本）', jm_stat_tags($x), jm_u_na($c['contract_to'])); }, jm_all('SELECT * FROM clients ORDER BY kana, name')), 'お客様はまだありません。', true) . '</div>'; jm_foot();
}
function jm_page_client(int $id): void
{
    $c = jm_get('clients', $id); if (!$c) { jm_404('お客様が見つかりません'); return; }
    jm_begin($c['name'], 'clients', jm_a('直す', 'client_edit', array('id' => $id)) . jm_a('場所を足す', 'site_edit', array('client' => $id), 'btn sm'));
    echo '<div class="card"><dl class="meta"><dt>種類</dt><dd>' . jm_u_na(jm_client_kinds()[$c['kind']] ?? '') . '</dd><dt>窓口</dt><dd>' . jm_u_na($c['person']) . '</dd><dt>連絡先</dt><dd>' . jm_u_na(implode('　', array_filter(array($c['tel'], $c['email'], $c['address']), 'strlen'))) . '</dd><dt>契約の中身</dt><dd>' . jm_u_na($c['contract']) . '</dd><dt>契約の期間</dt><dd>' . jm_u_na($c['contract_from']) . ' 〜 ' . jm_u_na($c['contract_to']) . '</dd><dt>社内のメモ</dt><dd>' . (nl2br(h($c['note'])) ?: '—') . '</dd></dl></div>';
    echo jm_card('場所', jm_site_table(jm_site_rows('s.client_id = ' . $id))); jm_foot();
}
function jm_page_client_edit(int $id): void
{
    $v = $id ? jm_get('clients', $id) : array(); if ($v === null) { jm_404('お客様が見つかりません'); return; } $err = ''; $sp = jm_spec('client');
    if (jm_post() && isset($_POST['del']) && $id) { if (jm_one('SELECT id FROM sites WHERE client_id = ?', array($id))) $err = '場所のあるお客様は消せません。先に場所を消してください。'; else { jm_exec('DELETE FROM clients WHERE id = ?', array($id)); jm_flash('お客様を消しました。'); jm_go(jm_u('clients')); return; } }
    elseif (jm_post()) { [$n, $err] = jm_read($sp, $_POST); if ($err === '' && $n['contract_from'] !== '' && $n['contract_to'] !== '' && $n['contract_to'] < $n['contract_from']) $err = '契約の終わりが、始まりより前になっています。'; if ($err === '') { if ($id) jm_update('clients', $id, $n); else $id = jm_insert('clients', $n); jm_flash('保存しました。'); jm_go(jm_u('client', array('id' => $id))); return; } $v = $n + $v; }
    jm_edit_form($id ? 'お客様を直す' : 'お客様を足す', $sp, $v, $err, $id ? 'このお客様を消す' : '', 'clients');
}

/* ----- 場所・図面 ----- */
function jm_site_table(array $ss): string
{
    return jm_table(array('場所', '木', '期限', ''), array_map(function ($s) { $x = jm_site_stat((int)$s['id']); return array('<a href="' . h(jm_u('site', array('id' => $s['id']))) . '"><b>' . h($s['name']) . '</b></a><br><span class="mut">' . h($s['cname']) . '</span>', $x['n'] . ' 本', $s['state'] === 'end' ? jm_tag('gray', '終わった') : jm_stat_tags($x), $s['state'] === 'use' ? jm_a('順に点検する', 'walk', array('site' => $s['id']), 'btn sm') : ''); }, $ss), '場所はまだありません。', true);
}
function jm_page_sites(): void { jm_begin('場所と木', 'sites', jm_office() ? jm_a('木を CSV で入れる', 'import') . jm_a('CSV に書き出す', 'csv', array('t' => 'trees')) : ''); echo '<div class="card">' . jm_site_table(jm_site_rows('1=1')) . (jm_office() ? '<p class="mut">場所は、お客様の画面の「場所を足す」から足します。</p>' : '') . '</div>'; jm_foot(); }
function jm_map_file(int $site): ?array { return jm_one("SELECT * FROM files WHERE owner = 'site' AND owner_id = ? AND mime = 'image/jpeg' ORDER BY id DESC LIMIT 1", array($site)); }
/** 図面。画像があればその上に、無ければ方眼の上に、木の印（番号）を置く。色は、最後の点検の判定。 */
function jm_map_html(int $site, bool $link): string
{
    $f = jm_map_file($site); $o = '<div class="scroll-x"><div class="map" id="map">' . ($f ? '<img src="' . h(jm_u('file', array('id' => $f['id']))) . '" alt="敷地の図面">' : '<div class="blank"></div>');
    foreach (jm_trees($site) as $t) { if ($t['x'] === null || $t['state'] !== 'live') continue; $v = jm_last_insp((int)$t['id']); $c = $v ? (jm_judges()[$v['judge']][1] ?? 'unknown') : 'unknown'; $o .= ($link ? '<a href="' . h(jm_u('tree', array('id' => $t['id']))) . '"' : '<span') . ' class="pin s-' . $c . '" title="' . h(jm_tname($t)) . '" style="left:' . (float)$t['x'] . '%;top:' . (float)$t['y'] . '%">' . h($t['no']) . '</' . ($link ? 'a' : 'span') . '>'; }
    return $o . '</div></div><p class="mut">' . jm_tag('ok', '1') . ' いまの手入れを続ける　' . jm_tag('near', '1') . ' 経過を見る・手入れを提案　' . jm_tag('ng', '1') . ' 専門家の診断・急ぎ　' . jm_tag('gray', '1') . ' まだ点検していない' . ($f ? '' : '　図面の画像がまだ無いので、方眼に置いています。') . '</p>';
}
function jm_page_site(int $id): void
{
    $s = jm_site_rows('s.id = ' . $id)[0] ?? null; if (!$s) { jm_404('場所が見つかりません'); return; } $of = jm_office(); $ts = jm_trees($id); $live = array_values(array_filter($ts, fn($t) => $t['state'] === 'live')); $gone = array_values(array_filter($ts, fn($t) => $t['state'] !== 'live'));
    jm_begin($s['name'], 'sites', ($s['state'] === 'use' ? jm_a('順に点検する', 'walk', array('site' => $id), 'btn sm') : '') . jm_a('点検の用紙', 'print', array('f' => 'walk', 'site' => $id)) . ($of ? jm_a('木を足す', 'tree_edit', array('site' => $id)) . jm_a('報告書', 'report', array('site' => $id)) . jm_a('場所を直す', 'site_edit', array('id' => $id)) : ''));
    echo '<div class="card"><dl class="meta"><dt>お客様</dt><dd>' . ($of ? '<a href="' . h(jm_u('client', array('id' => $s['client_id']))) . '">' . h($s['cname']) . '</a>' : h($s['cname'])) . '</dd><dt>住所</dt><dd>' . jm_u_na($s['address']) . '</dd><dt>点検の間隔</dt><dd>' . jm_u_na(jm_every()[$s['every']][0] ?? '') . '</dd></dl>' . ($s['note'] !== '' ? '<div class="info">' . nl2br(h($s['note'])) . '</div>' : '') . '</div>';
    $nx = count(array_filter($live, fn($t) => $t['x'] === null)); echo '<div class="card"><h2>図面' . ($of ? '　' . jm_a('図面と木の位置を直す', 'map', array('id' => $id)) : '') . '</h2>' . jm_map_html($id, true) . ($nx ? '<p class="mut">図面に位置を入れていない木：' . $nx . ' 本</p>' : '') . '</div>';
    $w = jm_works($id); if ($w) echo jm_card('まだ終わっていない手入れと対応', jm_work_table($w, true)); echo jm_card('木の一覧（' . count($live) . ' 本）', jm_tree_table($live)); if ($gone) echo '<details class="box"><summary>伐採などで無くなった木（' . count($gone) . ' 本）</summary>' . jm_tree_table($gone) . '</details>'; jm_foot();
}
function jm_tree_table(array $ts): string
{
    return jm_table(array('木', '大きさ', '最後の判定', '次の期限'), array_map(function ($t) { $v = jm_last_insp((int)$t['id']); return array(jm_tlink($t) . ((int)$t['heavy'] ? ' ' . jm_tag('near', '重点') : '') . '<br><span class="mut">' . h($t['place']) . '</span>', ($t['girth'] !== '' ? '幹周 ' . h($t['girth']) . 'cm' : jm_tag('unknown', '幹周は未確認')) . ($t['height'] !== '' ? '・高さ ' . h($t['height']) . 'm' : ''), $v ? jm_judge_tag($v['judge']) . '<br><span class="mut">' . h($v['done_on'] . '　' . jm_result($v)['text']) . '</span>' : jm_tag('unknown', 'まだ点検していない'), jm_due_cell(jm_due($t))); }, $ts), '木はまだありません。', true);
}
function jm_page_site_edit(int $id): void
{
    $v = $id ? jm_get('sites', $id) : array('client_id' => jm_get_i('client'), 'state' => 'use'); if (!$v || !jm_get('clients', (int)$v['client_id'])) { jm_404('お客様か場所が見つかりません'); return; } $err = ''; $sp = jm_spec('site'); $cid = (int)$v['client_id'];
    if (jm_post() && isset($_POST['del']) && $id) { if (jm_one('SELECT id FROM trees WHERE site_id = ?', array($id))) $err = '木のある場所は消せません。点検が終わった場所は、「いま」を「終わった」にしてください。'; else { jm_delete_files('site', $id); jm_exec('DELETE FROM reports WHERE site_id = ?', array($id)); jm_exec('DELETE FROM sites WHERE id = ?', array($id)); jm_flash('場所を消しました。'); jm_go(jm_u('client', array('id' => $cid))); return; } }
    elseif (jm_post()) { [$n, $err] = jm_read($sp, $_POST); if ($err === '' && jm_one('SELECT id FROM sites WHERE client_id = ? AND name = ? AND id <> ?', array($cid, $n['name'], $id))) $err = 'このお客様に、同じ名前の場所があります。'; if ($err === '') { if ($id) jm_update('sites', $id, $n); else $id = jm_insert('sites', $n + array('client_id' => $cid)); jm_flash('保存しました。'); jm_go(jm_u('site', array('id' => $id))); return; } $v = $n + $v; }
    jm_edit_form($id ? '場所を直す' : '場所を足す', $sp, $v, $err, $id ? 'この場所を消す' : '', 'sites', (string)jm_get('clients', $cid)['name']);
}
function jm_page_map(int $id): void
{
    $s = jm_get('sites', $id); if (!$s) { jm_404('場所が見つかりません'); return; }
    if (jm_post()) {
        $t = jm_tree((int)jm_post_s('tree')); $x = jm_post_s('x'); $y = jm_post_s('y'); $q = array('id' => $id);
        if (!$t || (int)$t['site_id'] !== $id) jm_flash('木を選んでください。'); elseif (isset($_POST['off'])) { jm_update('trees', (int)$t['id'], array('x' => null, 'y' => null)); jm_flash(jm_tname($t) . ' の印を外しました。'); }
        elseif (!is_numeric($x) || !is_numeric($y) || $x < 0 || $x > 100 || $y < 0 || $y > 100) jm_flash('図面の上の場所を押してから、保存してください。');
        else { jm_update('trees', (int)$t['id'], array('x' => round((float)$x, 3), 'y' => round((float)$y, 3))); jm_flash(jm_tname($t) . ' の位置を保存しました。'); $nx = array_values(array_filter(jm_trees($id, false), fn($z) => $z['x'] === null && $z['state'] === 'live')); if ($nx) $q['tree'] = $nx[0]['id']; }
        jm_go(jm_u('map', $q)); return;
    }
    jm_begin($s['name'] . ' の図面', 'sites', jm_a('場所に戻る', 'site', array('id' => $id))); $o = '<option value="0">（木を選ぶ）</option>'; foreach (jm_trees($id) as $t) if ($t['state'] === 'live') $o .= '<option value="' . $t['id'] . '"' . (jm_get_i('tree') === (int)$t['id'] ? ' selected' : '') . '>' . h(jm_tname($t) . ($t['x'] === null ? '（位置なし）' : '')) . '</option>';
    echo '<div class="card">' . jm_map_html($id, false) . '<form method="post" class="bar">' . jm_csrf() . '<label class="mut">木を選び、図面の上を押す <select name="tree" id="mtree">' . $o . '</select></label><input type="hidden" name="x" id="mx"><input type="hidden" name="y" id="my"><button class="btn sm">位置を保存</button><button class="btn gray sm" name="off" value="1">印を外す</button></form><script>(function(){var m=document.getElementById("map"),d;m.addEventListener("click",function(e){if(document.getElementById("mtree").value==="0")return;var r=m.getBoundingClientRect(),x=(e.clientX-r.left)/r.width*100,y=(e.clientY-r.top)/r.height*100;document.getElementById("mx").value=x.toFixed(3);document.getElementById("my").value=y.toFixed(3);if(!d){d=document.createElement("span");d.className="pin new";d.textContent="ここ";m.appendChild(d)}d.style.left=x+"%";d.style.top=y+"%"})})()</script></div>';
    echo jm_card('図面のファイル（いちばん新しい画像を、上に出します。報告書にも載ります）', jm_files_block('site', $id) . jm_upload_form('site', $id, '例：配置図 2026年4月')); jm_foot();
}

/* ----- 順に点検する ----- */
/** この回の始まりの日。何日かに分けて回るときは、始めた日を入れる。 */
function jm_since(): string { $s = jm_date(jm_get_s('since')); return $s !== '' && $s <= jm_today() ? $s : jm_today(); }
/** この回でまだ点検していない木。 */
function jm_walk_left(int $site, string $since, int $after = 0): array
{
    $a = array(); $b = array(); $pass = $after === 0; foreach (jm_trees($site, true) as $t) { if ((int)$t['id'] === $after) { $pass = true; continue; } if (jm_one("SELECT id FROM insps WHERE tree_id = ? AND status = '' AND done_on >= ?", array((int)$t['id'], $since))) continue; if ($pass) $a[] = $t; else $b[] = $t; } return array_merge($a, $b);
}
function jm_page_walk(): void
{
    $id = jm_get_i('site'); $s = jm_site_rows('s.id = ' . $id)[0] ?? null; if (!$s) { jm_404('場所が見つかりません'); return; } $since = jm_since(); $left = jm_walk_left($id, $since); $all = jm_trees($id, true); $ids = array_column($left, 'id'); $q = array('site' => $id, 'since' => $since);
    jm_begin('順に点検する　' . $s['name'], '', jm_a('場所を見る', 'site', array('id' => $id))); if ($s['note'] !== '') echo '<div class="info">' . nl2br(h($s['note'])) . '</div>';
    echo '<div class="card"><p><b style="font-size:20px">残り ' . count($left) . ' 本</b>　<span class="mut">全部で ' . count($all) . ' 本</span></p>' . ($left ? '<p>' . jm_a('次の木を点検する（' . jm_tname($left[0]) . '）', 'insp_edit', array('tree' => $left[0]['id'], 'walk' => $since), 'btn') . '</p>' : ($all ? '<div class="ok-msg">この回の点検が全部入りました。</div>' : '')) . '<form class="bar"><input type="hidden" name="p" value="walk"><input type="hidden" name="site" value="' . $id . '"><label class="mut">この回を始めた日 <input type="text" name="since" value="' . h($since) . '" style="width:150px"></label><button class="btn gray sm">変える</button></form></div>';
    echo '<div class="card">' . jm_table(array('木', '前の判定', 'この回', ''), array_map(function ($t) use ($ids, $since) { $on = !in_array($t['id'], $ids); $v = jm_last_insp((int)$t['id']); return array(jm_tlink($t) . ((int)$t['heavy'] ? ' ' . jm_tag('near', '重点') : '') . '<br><span class="mut">' . h($t['place']) . '</span>', $v ? jm_judge_tag($v['judge']) . '<br><span class="mut">' . h($v['done_on']) . '</span>' : '—', $on ? jm_tag('ok', '点検した') : jm_tag('unknown', 'まだ'), $on ? '' : jm_a('点検する', 'insp_edit', array('tree' => $t['id'], 'walk' => $since), 'btn sm')); }, $all), '木はまだありません。', true) . '</div>'; jm_foot();
}

/* ----- 木 ----- */
function jm_page_tree(int $id): void
{
    $t = jm_tree($id); if (!$t) { jm_404('木が見つかりません'); return; } $of = jm_office(); $live = $t['state'] === 'live'; $v = jm_last_insp($id); $vs = jm_all('SELECT * FROM insps WHERE tree_id = ? ORDER BY done_on DESC, id DESC', array($id)); $w = jm_works(0, $id, false);
    jm_begin(jm_tname($t), 'sites', ($live ? jm_a('点検を入れる', 'insp_edit', array('tree' => $id), 'btn sm') : '') . ($of ? jm_a('手入れ・対応を足す', 'work_edit', array('tree' => $id)) . jm_a('木の台帳を印刷', 'print', array('f' => 'tree', 'id' => $id)) . jm_a('直す', 'tree_edit', array('id' => $id)) : ''));
    echo '<div class="grid2"><div class="card"><dl class="meta"><dt>場所</dt><dd><a href="' . h(jm_u('site', array('id' => $t['site_id']))) . '">' . h($t['sname']) . '</a>' . ($t['place'] !== '' ? '　' . h($t['place']) : '') . '</dd><dt>樹種</dt><dd>' . jm_u_na($t['species']) . '</dd><dt>高さの区分</dt><dd>' . jm_u_na(jm_sizes()[$t['size']] ?? '') . '</dd><dt>幹周</dt><dd>' . jm_u_na($t['girth'] !== '' ? $t['girth'] . ' cm（地上1.2m）' : '') . '</dd><dt>樹高・枝張り</dt><dd>' . jm_u_na($t['height'] !== '' ? $t['height'] . ' m' : '') . '・' . jm_u_na($t['spread'] !== '' ? $t['spread'] . ' m' : '') . '</dd><dt>植えた年</dt><dd>' . jm_u_na($t['planted']) . '</dd><dt>近くにあるもの</dt><dd>' . jm_u_na(jm_near_text($t)) . '</dd><dt>保存樹など</dt><dd>' . jm_u_na(jm_hozon()[$t['hozon']] ?? '') . '</dd><dt>重点の木</dt><dd>' . ((int)$t['heavy'] ? 'はい' : 'いいえ') . '</dd></dl>' . ($t['note'] !== '' ? '<div class="info">' . nl2br(h($t['note'])) . '</div>' : '') . '</div><div class="card"><h2>いま</h2>';
    if (!$live) echo '<p>' . jm_tag('gray', jm_states()[$t['state']]) . ' ' . h($t['removed_on']) . '<br>' . h($t['removed_why']) . '</p>'; elseif ($v) echo '<p>' . jm_judge_tag($v['judge']) . '<br>' . jm_result_tag($v) . '</p><p>' . nl2br(h($v['findings'])) . '</p><p class="mut">' . h($v['done_on'] . '　' . $v['person']) . '</p>'; else echo '<p>' . jm_tag('unknown', 'まだ点検していません') . '</p>';
    if ($live) echo '<h3>次の期限</h3><p>' . jm_due_cell(jm_due($t)) . '</p>'; echo '</div></div>';
    echo jm_card('手入れ・診断・経過の履歴', jm_work_table($w, false)) . jm_card('点検の記録', jm_insp_table($vs, false));
    $g = array_values(array_filter($vs, fn($x) => $x['girth'] !== '' && $x['status'] === '')); if (count($g) > 1) { $l = array(); foreach (array_reverse($g) as $x) $l[] = h($x['done_on']) . '　<b>' . h($x['girth']) . ' cm</b>'; echo jm_card('幹周の変わり方', '<p>' . implode(' → ', $l) . '</p>'); }
    echo jm_card('木の写真', jm_files_block('tree', $id) . ($of ? jm_upload_form('tree', $id, '例：全体・南から') : '')); jm_foot();
}
function jm_check_tree(array $v, int $site, int $id = 0): string
{
    if (jm_one('SELECT id FROM trees WHERE site_id = ? AND no = ? AND id <> ?', array($site, $v['no'], $id))) return 'この場所に、同じ番号の木があります。';
    if ($v['state'] !== 'live' && $v['removed_on'] === '') return '無くなった木には、その日を入れてください。'; if ($v['state'] === 'live' && $v['removed_on'] !== '') return '伐採などの日が入っています。「木の状態」を確かめてください。'; if ($v['removed_on'] > jm_today()) return '伐採などの日が、今日より後になっています。';
    if ($v['removed_on'] !== '' && $id && ($m = jm_one("SELECT MAX(done_on) d FROM insps WHERE tree_id = ? AND status = ''", array($id))['d'] ?? '') && $m > $v['removed_on']) return 'この日より後（' . $m . '）に、点検の記録があります。日付を確かめてください。'; return '';
}
function jm_page_tree_edit(int $id): void
{
    $v = $id ? jm_get('trees', $id) : array('site_id' => jm_get_i('site'), 'state' => 'live', 'near' => '[]'); $s = $v ? jm_get('sites', (int)$v['site_id']) : null; if (!$s) { jm_404('木か場所が見つかりません'); return; } $err = ''; $sp = jm_spec('tree'); $sid = (int)$s['id'];
    if (jm_post() && isset($_POST['del']) && $id) { if (jm_count('SELECT (SELECT COUNT(*) FROM insps WHERE tree_id = ?) + (SELECT COUNT(*) FROM works WHERE tree_id = ?)', array($id, $id))) $err = '点検や手入れの記録がある木は消せません。無くなった木は「木の状態」を変えてください（記録は残ります）。'; else { jm_delete_files('tree', $id); jm_exec('DELETE FROM trees WHERE id = ?', array($id)); jm_flash('木を消しました。'); jm_go(jm_u('site', array('id' => $sid))); return; } }
    elseif (jm_post()) {
        [$n, $err] = jm_read($sp, $_POST); $n['near'] = (string)json_encode(array_values(array_intersect(array_keys(jm_near()), is_array($_POST['near'] ?? null) ? array_filter($_POST['near'], 'is_string') : array()))); if ($err === '') $err = jm_check_tree($n, $sid, $id);
        if ($err === '') { if ($id) jm_update('trees', $id, $n); else $id = jm_insert('trees', $n + array('site_id' => $sid)); jm_flash('保存しました。'); jm_go(isset($_POST['more']) ? jm_u('tree_edit', array('site' => $sid)) : jm_u('tree', array('id' => $id))); return; } $v = $n + $v;
    }
    jm_begin($id ? '木を直す' : '木を足す', 'sites', '', $err); $near = jm_json((string)$v['near']);
    echo '<div class="card"><p class="mut">' . h($s['name']) . '</p><form method="post">' . jm_csrf() . jm_fields($sp, $v) . '<h3 class="g" style="margin-top:12px">近くにあるもの（枝や幹が届く所）</h3>'; foreach (jm_near() as $k => $l) echo '<label class="c"><input type="checkbox" name="near[]" value="' . $k . '"' . (in_array($k, $near, true) ? ' checked' : '') . '> <span>' . h($l) . '</span></label>';
    echo '<p class="bar" style="margin-top:14px"><button class="btn" name="save" value="1">保存する</button>' . ($id ? '' : '<button class="btn gray" name="more" value="1">保存して次の木を足す</button>') . '</p></form>' . ($id ? '<form method="post" onsubmit="return confirm(\'消します。元に戻せません。よろしいですか？\')">' . jm_csrf() . '<button class="btn gray sm" name="del" value="1">この木を消す</button></form>' : '') . '</div>'; jm_foot();
}

/* ----- 点検の記録 ----- */
function jm_can_edit(array $v): bool { return jm_office() || ($v['status'] === '' && (int)$v['user_id'] === (int)jm_me()['id'] && $v['done_on'] >= jm_add_days(jm_today(), -JM_FIELD_EDIT_DAYS)); }
function jm_insp_table(array $vs, bool $who): string
{
    return jm_table(array_merge(array('点検した日'), $who ? array('木') : array(), array('判定', '所見', '点検した人')), array_map(function ($v) use ($who) {
        $t = jm_tree((int)$v['tree_id']); $r = jm_result($v); $nf = count(jm_files('insp', (int)$v['id'])); $d = '<b class="nw">' . h($v['done_on']) . '</b>';
        return array_merge(array((jm_can_edit($v) ? '<a href="' . h(jm_u('insp_edit', array('id' => $v['id']))) . '">' . $d . '</a>' : $d) . '<br><span class="mut">' . h(jm_insp_kinds()[$v['kind']] ?? '') . '</span>' . ($v['status'] === 'draft' ? '<br>' . jm_tag('draft', 'AI の下書き') : '')), $who ? array(jm_tlink($t) . '<br><span class="mut">' . h($t['sname']) . '</span>') : array(), array(jm_judge_tag($v['judge']) . ($v['next_on'] !== '' ? '<br><span class="mut">次 ' . h($v['next_on']) . '</span>' : ''), jm_result_tag($v) . ($r['found'] ? '<br>' . h(implode('、', $r['found'])) : '') . ($nf ? '<br><span class="mut">写真 ' . $nf . '</span>' : ''), h($v['person']))); }, $vs), '点検の記録はまだありません。', true);
}
function jm_page_insps(): void
{
    $ym = jm_ym(jm_get_s('ym')); $sid = jm_get_i('site'); $w = '1=1'; $a = array(); if ($ym !== '') { $w .= ' AND substr(i.done_on, 1, 7) = ?'; $a[] = $ym; } if ($sid) { $w .= ' AND t.site_id = ?'; $a[] = $sid; } $vs = jm_all("SELECT i.* FROM insps i JOIN trees t ON t.id = i.tree_id WHERE $w ORDER BY i.done_on DESC, i.id DESC LIMIT 300", $a);
    jm_begin('点検の記録', 'insps', jm_office() ? jm_a('CSV に書き出す', 'csv', array('t' => 'insps')) : ''); echo '<form class="bar"><input type="hidden" name="p" value="insps"><select name="site" aria-label="場所"><option value="0">すべての場所</option>'; foreach (jm_site_rows('1=1') as $s) echo '<option value="' . $s['id'] . '"' . ((int)$s['id'] === $sid ? ' selected' : '') . '>' . h($s['name']) . '</option>'; echo '</select><input type="text" name="ym" value="' . h($ym) . '" placeholder="年月（2026-04）" aria-label="年月" style="max-width:170px"><button class="btn sm">しぼる</button></form><div class="card">' . jm_insp_table($vs, true) . (count($vs) === 300 ? '<p class="mut">新しい 300 件までを出しています。場所か年月でしぼってください。</p>' : '') . '</div>'; jm_foot();
}
function jm_page_insp_edit(int $id): void
{
    $v0 = $id ? jm_get('insps', $id) : null; $t = $id && !$v0 ? null : jm_tree($v0 ? (int)$v0['tree_id'] : jm_get_i('tree')); if (!$t) { jm_404($id ? '記録が見つかりません' : '木が見つかりません'); return; } $tid = (int)$t['id']; $of = jm_office(); $err = ''; $draft = $v0 && $v0['status'] === 'draft'; $walk = jm_date(jm_get_s('walk')); $me = jm_me();
    if ($v0 && !jm_can_edit($v0)) { jm_404('この記録は、事務の人だけが直せます（現場担当が直せるのは、自分が入れた ' . JM_FIELD_EDIT_DAYS . '日以内の記録です）', 403); return; } if (!$v0 && $t['state'] !== 'live') { jm_404('この木は「' . jm_states()[$t['state']] . '」なので、点検を入れられません', 409); return; }
    $prev = jm_last_insp($tid, '', $id); $v = $v0 ?? array('done_on' => jm_today(), 'kind' => 'teiki', 'checks' => '{}', 'notes' => '{}'); $once = jm_once(); $back = fn() => jm_u('tree', array('id' => $tid)); $sp = array_merge(jm_spec('insp'), jm_spec('insp2'));
    if (jm_post() && isset($_POST['del']) && $v0) {
        if (!$of) { jm_404('記録を消せるのは、事務の人だけです', 403); return; } $w = jm_all('SELECT * FROM works WHERE insp_id = ?', array($id));
        if (array_filter($w, 'jm_work_touched')) $err = 'この点検から作った手入れ・対応に、やりとりの記録が入っているので消せません。'; else { jm_db()->beginTransaction(); jm_exec('DELETE FROM works WHERE insp_id = ?', array($id)); jm_delete_files('insp', $id); jm_exec('DELETE FROM insps WHERE id = ?', array($id)); jm_db()->commit(); jm_flash('記録を消しました。'); jm_go($back()); return; }
    } elseif (jm_post()) {
        if (!$v0 && jm_one('SELECT id FROM insps WHERE once = ?', array($once))) { jm_flash('この記録は、もう保存されています。'); jm_go($back()); return; }   // 同じ画面から2回送られた
        [$n, $err] = jm_read($sp, $_POST); $n += jm_read_checks($_POST['ck'] ?? null, $_POST['nt'] ?? null); if ($err === '') $err = jm_check_insp($n, $t);
        if ($err === '') {
            $n['status'] = ''; if (!$v0 || $draft) { $n['user_id'] = (int)$me['id']; $n['person'] = $draft && $v0['person'] !== '' ? $v0['person'] : $me['name']; } $db = jm_db(); $db->beginTransaction();
            try { if ($v0) jm_update('insps', $id, $n); else $id = jm_insert('insps', $n + array('tree_id' => $tid, 'once' => $once)); jm_girth_sync($tid); $msg = jm_sync_work($id); $db->commit(); }
            catch (PDOException $e) { $db->rollBack(); if (!$v0 && jm_one('SELECT id FROM insps WHERE once = ?', array($once))) { jm_flash('この記録は、もう保存されています。'); jm_go($back()); return; } throw $e; }
            $fe = jm_save_files('insp', $id, $_FILES['photo'] ?? array(), jm_post_s('cap', 120), isset($_POST['pub']) ? 1 : 0); $flash = trim(jm_tname($t) . ' の点検を保存しました。' . jm_result(jm_get('insps', $id))['text'] . '。' . ($fe !== '' ? '【写真】' . $fe . ' ' : '') . $msg); $to = $back();
            if ($walk !== '') { $l = jm_walk_left((int)$t['site_id'], $walk, $tid); $to = $l && isset($_POST['next']) ? jm_u('insp_edit', array('tree' => $l[0]['id'], 'walk' => $walk)) : jm_u('walk', array('site' => $t['site_id'], 'since' => $walk)); } jm_flash($flash); jm_go($to); return;
        }
        $v = $n + $v;
    }
    $ck = jm_json((string)$v['checks']); $nt = jm_json((string)$v['notes']); $pc = $prev ? jm_json((string)$prev['checks']) : array(); $pn = $prev ? jm_json((string)$prev['notes']) : array(); jm_head('点検の記録｜' . JM_NAME); jm_top('insps'); echo jm_msgs(jm_flash(), '');
    echo '<style>.it{border-top:1px solid var(--line);padding:10px 0}.it>b{display:block;margin-bottom:6px}.seg{display:grid;grid-template-columns:repeat(auto-fit,minmax(118px,1fr));gap:6px}.seg label{position:relative;display:block}.seg input{position:absolute;opacity:0;width:100%;height:100%;margin:0;cursor:pointer}.seg span{display:flex;align-items:center;justify-content:center;text-align:center;min-height:46px;border:2px solid var(--line);border-radius:11px;padding:6px 5px;font-size:13.5px;font-weight:800;line-height:1.35;background:#fff;color:var(--mut)}.seg input:focus-visible+span{outline:3px solid #9cc27f}.seg input:checked+span{border-color:#8a949b;background:#eef0f2;color:var(--ink)}.seg input[data-k=none]:checked+span{border-color:#2f8a4a;background:#e7f5ea;color:#1c5e2c}.seg input[data-k=c]:checked+span{border-color:#c79a2a;background:#fff4d6;color:#7a5200}.seg input[data-k=d]:checked+span{border-color:#c03b3b;background:#fdeaea;color:#a11d1d}.it textarea{min-height:54px;margin-top:8px}@media(max-width:760px){.seg{grid-template-columns:repeat(2,minmax(0,1fr))}.save{position:sticky;bottom:0;background:#fff;padding:10px 0;margin:0;border-top:1px solid var(--line);z-index:3}.save .btn{flex:1}}</style>';
    echo '<p class="mut"><a href="' . h($back()) . '">' . h($t['sname'] . '　' . jm_tname($t)) . '</a>　' . h($t['place']) . ($walk !== '' ? '　残り ' . count(jm_walk_left((int)$t['site_id'], $walk)) . ' 本' : '') . '</p><div class="card"><h1>' . h(jm_tname($t)) . '　' . ($v0 ? '点検の記録を直す' : '点検を入れる') . '</h1>' . jm_msgs('', $err);
    if ($draft) echo '<div class="note">これは AI の下書き（' . h($v0['draft_by']) . '）です。中身を確かめて「確かめて記録にする」を押すまで、期限・報告・手入れの一覧に入りません。</div>'; if ($t['note'] !== '') echo '<div class="info">' . nl2br(h($t['note'])) . '</div>';
    if ($prev) echo '<div class="info">前の点検（' . h($prev['done_on']) . '）：' . h(jm_judges()[$prev['judge']][0] ?? '') . '・' . h(jm_result($prev)['text']) . ($prev['findings'] !== '' ? '<br>' . nl2br(h($prev['findings'])) : '') . '</div>';
    echo '<form method="post" enctype="multipart/form-data" data-once>' . jm_csrf() . '<input type="hidden" name="once" value="' . h($once) . '">' . jm_fields(jm_spec('insp'), $v) . '<p class="mut" style="margin-top:10px">押していない項目は「未確認」のまま残り、「なし」には数えません。幹を押すのは、枝が落ちてこないかを見てからにします。傾いた木・割れた木は押さずに離れます。</p>';
    foreach (jm_groups() as $g => $gl) {
        echo '<h3 class="g" style="margin-top:14px">' . $gl . '</h3>';
        foreach (jm_items() as $k => $x) {
            if ($x['g'] !== $g) continue; $cur = (string)($ck[$k] ?? ''); $pm = (string)($pc[$k] ?? ''); $op = array('none' => array('なし', '')) + $x['c'] + array('na' => array('見られない', ''), '' => array('未確認', ''));
            echo '<div class="it" data-k="' . $k . '"><b id="l_' . $k . '">' . h($x['t']) . '</b>' . (isset($x['c'][$pm]) ? '<p class="mut">前の点検：' . h($x['c'][$pm][0] . (isset($pn[$k]) ? '（' . $pn[$k] . '）' : '')) . '</p>' : '') . '<div class="seg" role="radiogroup" aria-labelledby="l_' . $k . '">';
            foreach ($op as $m => $z) echo '<label><input type="radio" name="ck[' . $k . ']" value="' . h($m) . '" data-k="' . (isset($x['c'][$m]) ? ($z[1] === 'D' || $m === 'danger' ? 'd' : 'c') : ($m === 'none' ? 'none' : 'na')) . '"' . ($cur === (string)$m ? ' checked' : '') . '><span>' . h($z[0]) . '</span></label>';
            echo '</div><textarea name="nt[' . $k . ']" aria-label="' . h($x['t']) . 'のようす" placeholder="どこに・どのくらい（見られなかったときは理由）"' . (isset($x['c'][$cur]) || $cur === 'na' || isset($nt[$k]) ? '' : ' hidden') . '>' . h($nt[$k] ?? '') . '</textarea></div>';
        }
    }
    echo jm_fields(jm_spec('insp2'), $v) . '<h3 class="g" style="margin-top:14px">写真</h3><div><input type="file" name="photo[]" multiple accept="image/jpeg,image/png" data-shrink aria-label="写真"><p class="mut shr" style="margin:4px 0"></p></div><p class="mut">人の顔・車の番号・表札が写っていないか確かめてください。撮った場所の情報（GPS）は、保存のときに落とします。</p><input type="text" name="cap" value="' . h(jm_post_s('cap', 120)) . '" placeholder="写真の説明（例：根元の北側）" aria-label="写真の説明"><label class="c"><input type="checkbox" name="pub" value="1" checked> <span>この写真を報告書に載せる</span></label>';
    echo '<p class="save bar" style="margin-top:14px">' . ($walk !== '' && !$v0 ? '<button class="btn" name="next" value="1">保存して次の木へ</button><button class="btn gray" name="save" value="1">保存して一覧へ</button>' : '<button class="btn" name="save" value="1">' . ($draft ? '確かめて記録にする' : '保存する') . '</button>') . '</p></form>';
    if ($v0) { echo '<h3>付いている写真</h3>' . jm_files_block('insp', $id); if ($of) echo '<form method="post" onsubmit="return confirm(\'この記録と写真を消します。元に戻せません。\')" style="margin-top:14px">' . jm_csrf() . '<button class="btn gray sm" name="del" value="1">' . ($draft ? 'この下書きを捨てる' : 'この記録を消す') . '</button></form>'; }
    echo '</div>' . jm_shrink_js() . jm_once_js() . '<script>document.querySelectorAll(".it").forEach(function(d){d.addEventListener("change",function(e){if(e.target.type!=="radio")return;var t=d.querySelector("textarea"),k=e.target.dataset.k;t.hidden=!(k==="c"||k==="d"||e.target.value==="na"||t.value!=="")})})</script>'; jm_foot();
}
/** 木の幹周を、いちばん新しい点検で測った値にする。 */
function jm_girth_sync(int $tid): void { $g = jm_one("SELECT girth FROM insps WHERE tree_id = ? AND status = '' AND girth <> '' ORDER BY done_on DESC, id DESC LIMIT 1", array($tid)); if ($g) jm_exec('UPDATE trees SET girth = ? WHERE id = ?', array($g['girth'], $tid)); }

/* ----- 手入れと対応・期限 ----- */
function jm_work_table(array $a, bool $who): string
{
    $c = array('plan' => 'near', 'asked' => 'near', 'ok' => 'near', 'done' => 'ok', 'no' => 'gray');
    return jm_table(array_merge($who ? array('木') : array(), array('種類', 'すること・したこと', '進み具合', '')), array_map(function ($w) use ($who, $c) {
        $act = jm_office() ? jm_a('開く', 'work_edit', array('id' => $w['id'])) : ($w['state'] === 'ok' && $w['kind'] !== 'shindan' ? jm_a('済みにする', 'work_done', array('id' => $w['id']), 'btn sm') : ''); $day = $w['state'] === 'done' ? $w['done_on'] : ($w['plan_on'] !== '' ? '予定 ' . $w['plan_on'] : ($w['told_on'] !== '' ? '伝えた ' . $w['told_on'] : ''));
        return array_merge($who ? array(jm_tlink($w, 'tree_id') . '<br><span class="mut">' . h($w['sname'] . ' ' . $w['place']) . '</span>') : array(), array(jm_tag(in_array($w['kind'], array('oukyu', 'shindan'), true) && jm_work_open($w) ? 'ng' : 'gray', jm_work_kinds()[$w['kind']][0] ?? '') . ($w['grade'] !== '' ? '<br><span class="mut">診断：' . h(jm_grades()[$w['grade']]) . '</span>' : ''), h(mb_strimwidth($w['what'], 0, 160, '…')) . ($w['result'] !== '' ? '<br><span class="mut">結果：' . h(mb_strimwidth($w['result'], 0, 160, '…')) . '</span>' : ''), jm_tag($c[$w['state']] ?? 'gray', jm_work_states()[$w['state']] ?? '') . '<br><span class="mut nw">' . h($day) . '</span>', $act)); }, $a), '手入れと対応の記録はありません。', true);
}
function jm_page_works(): void
{
    $all = jm_get_s('all') === '1'; $a = jm_works(jm_get_i('site'), 0, !$all); jm_begin('手入れと対応', 'works', jm_a($all ? '終わっていないものだけ' : '終わったものも出す', 'works', $all ? array() : array('all' => 1)) . (jm_office() ? jm_a('CSV に書き出す', 'csv', array('t' => 'works')) : '')); echo '<div class="card">' . jm_work_table(array_slice($a, 0, 300), true) . (count($a) > 300 ? '<p class="mut">300 件までを出しています。</p>' : '') . '</div>'; jm_foot();
}
function jm_page_work_edit(int $id): void
{
    $w0 = $id ? jm_get('works', $id) : null; $t = $id && !$w0 ? null : jm_tree($w0 ? (int)$w0['tree_id'] : jm_get_i('tree')); if (!$t) { jm_404($id ? '記録が見つかりません' : '木が見つかりません'); return; } $v = $w0 ?? array('state' => 'plan'); $err = ''; $sp = jm_spec('work'); $tid = (int)$t['id']; $once = jm_once();
    if (jm_post() && isset($_POST['del']) && $w0) { jm_delete_files('work', $id); jm_exec('DELETE FROM works WHERE id = ?', array($id)); jm_flash('消しました。'); jm_go(jm_u('tree', array('id' => $tid))); return; }
    if (jm_post()) {
        if (!$w0 && jm_one('SELECT id FROM works WHERE once = ?', array($once))) { jm_flash('もう保存されています。'); jm_go(jm_u('tree', array('id' => $tid))); return; }
        [$n, $err] = jm_read($sp, $_POST); if ($err === '') $err = jm_check_work($n);
        if ($err === '') { if ($w0) jm_update('works', $id, $n); else $id = jm_insert('works', $n + array('tree_id' => $tid, 'once' => $once)); $fe = jm_save_files('work', $id, $_FILES['photo'] ?? array(), jm_post_s('cap', 120), isset($_POST['pub']) ? 1 : 0); jm_flash('保存しました。' . ($fe !== '' ? '【ファイル】' . $fe : '') . ($n['kind'] === 'bassai' && $n['state'] === 'done' && $t['state'] === 'live' ? '木の状態がまだ「ある」です。「直す」で「伐採した」にしてください。' : '')); jm_go(jm_u('tree', array('id' => $tid))); return; } $v = $n + $v;
    }
    jm_begin($w0 ? '手入れ・対応を直す' : '手入れ・対応を足す', 'works', '', $err); $lic = array(); foreach (jm_work_kinds() as $k => $x) if ($x[1] !== '') $lic[$k] = $x[1];
    echo '<p class="mut"><a href="' . h(jm_u('tree', array('id' => $tid))) . '">' . h($t['sname'] . '　' . jm_tname($t)) . '</a>' . ($t['hozon'] === 'yes' ? '　' . jm_tag('ng', '保存樹などの指定あり') : ($t['hozon'] === '' ? '　' . jm_tag('unknown', '保存樹の指定は未確認') : '')) . '</p><div class="card"><form method="post" enctype="multipart/form-data" data-once>' . jm_csrf() . '<input type="hidden" name="once" value="' . h($once) . '"><div class="note" id="lic" hidden></div>' . jm_fields($sp, $v) . '<h3 class="g" style="margin-top:14px">写真・書類（診断の報告書の PDF など）</h3><div><input type="file" name="photo[]" multiple accept="image/jpeg,image/png,application/pdf" data-shrink aria-label="写真・書類"><p class="mut shr" style="margin:4px 0"></p></div><input type="text" name="cap" placeholder="説明（例：剪定のあと）" aria-label="写真の説明"><label class="c"><input type="checkbox" name="pub" value="1" checked> <span>この写真を報告書に載せる</span></label><p style="margin-top:14px"><button class="btn" name="save" value="1">保存する</button></p></form>';
    if ($w0) echo '<h3>付いているファイル</h3>' . jm_files_block('work', $id) . '<form method="post" onsubmit="return confirm(\'消します。元に戻せません。\')" style="margin-top:12px">' . jm_csrf() . '<button class="btn gray sm" name="del" value="1">この行を消す</button></form>';
    echo '</div>' . jm_shrink_js() . jm_once_js() . '<script>(function(){var L=' . json_encode($lic, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ',s=document.getElementById("f_kind"),b=document.getElementById("lic");function go(){b.hidden=!L[s.value];b.textContent=L[s.value]||""}s.addEventListener("change",go);go()})()</script>'; jm_foot();
}
/** 現場担当が、することの決まった手入れを済みにする。 */
function jm_page_work_done(int $id): void
{
    $w = jm_get('works', $id); if (!$w || $w['state'] !== 'ok' || $w['kind'] === 'shindan') { jm_404('することが決まった手入れだけを、済みにできます', $w ? 409 : 404); return; } $t = jm_tree((int)$w['tree_id']); $err = ''; $d = jm_today(); $x = '';
    if (jm_post()) { $d = jm_date(jm_post_s('done_on')); $x = jm_post_s('result', 4000); $n = array('state' => 'done', 'done_on' => $d, 'result' => $x, 'vendor' => $w['vendor'] !== '' ? $w['vendor'] : jm_me()['name'], 'open_ok' => isset($_POST['open_ok']) ? 1 : (int)$w['open_ok']); $err = jm_check_work($n + $w); if ($err === '') { jm_update('works', $id, $n); $fe = jm_save_files('work', $id, $_FILES['photo'] ?? array(), jm_post_s('cap', 120), 1); jm_flash('済みにしました。' . ($fe !== '' ? '【写真】' . $fe : '')); jm_go(jm_u('tree', array('id' => $t['id']))); return; } }
    jm_begin(jm_work_kinds()[$w['kind']][0] . ' を済みにする', 'works', '', $err); echo '<div class="card"><p><b>' . h($t['sname'] . '　' . jm_tname($t)) . '</b><br>' . nl2br(h($w['what'])) . '</p><form method="post" enctype="multipart/form-data" data-once>' . jm_csrf() . '<label class="f" for="done_on">終わった日</label><input type="text" id="done_on" name="done_on" value="' . h($d ?: jm_post_s('done_on')) . '" style="max-width:200px"><label class="f" for="result">したこと・結果（報告に載ります）</label><textarea id="result" name="result">' . h($x) . '</textarea><label class="c"><input type="checkbox" name="open_ok" value="1"> <span>「倒れない」「安全」などの約束になる言葉を読み直した</span></label><h3>写真</h3><div><input type="file" name="photo[]" multiple accept="image/jpeg,image/png" data-shrink aria-label="写真"><p class="mut shr" style="margin:4px 0"></p></div><input type="text" name="cap" placeholder="説明（例：剪定のあと）" aria-label="写真の説明"><p style="margin-top:14px"><button class="btn">済みにする</button></p></form></div>' . jm_shrink_js() . jm_once_js(); jm_foot();
}
function jm_due_rows(): array { $o = array(); $ord = array('over' => 0, 'near' => 1, 'unknown' => 2, 'ok' => 3); foreach (jm_trees(0, true) as $t) { $d = jm_due($t); $o[] = array($ord[$d['st']] ?? 9, $d['date'], $t, $d); } usort($o, fn($a, $b) => array($a[0], $a[1], $a[2]['sname']) <=> array($b[0], $b[1], $b[2]['sname'])); return $o; }
function jm_page_due(): void
{
    $r = jm_due_rows(); jm_begin('点検の期限', 'due', jm_a('CSV に書き出す', 'csv', array('t' => 'due'))); echo '<div class="card">' . jm_table(array('木', '場所', '期限', ''), array_map(fn($x) => array(jm_tlink($x[2]) . ((int)$x[2]['heavy'] ? ' ' . jm_tag('near', '重点') : ''), h($x[2]['sname']) . '<br><span class="mut">' . h($x[2]['cname']) . '</span>', jm_due_cell($x[3]), jm_a('点検を入れる', 'insp_edit', array('tree' => $x[2]['id']))), array_slice($r, 0, 400)), '点検中の木はありません。', true) . (count($r) > 400 ? '<p class="mut">400 本までを出しています。全部は CSV で書き出せます。</p>' : '') . '</div>'; jm_foot();
}

/* ----- 報告書 ----- */
function jm_page_report(): void
{
    $sid = jm_get_i('site'); $s = $sid ? (jm_site_rows('s.id = ' . $sid)[0] ?? null) : null; $err = '';
    if (!$s) { jm_begin('報告書', 'report'); echo '<div class="card"><p>場所を選びます。</p>' . jm_table(array('場所', '最後の点検', '最後に送った報告', ''), array_map(function ($x) { $m = jm_one("SELECT MAX(i.done_on) d FROM insps i JOIN trees t ON t.id = i.tree_id WHERE t.site_id = ? AND i.status = ''", array((int)$x['id'])); $r = jm_one("SELECT MAX(sent_on) d FROM reports WHERE site_id = ?", array((int)$x['id'])); return array('<b>' . h($x['name']) . '</b><br><span class="mut">' . h($x['cname']) . '</span>', h((string)($m['d'] ?? '')) ?: '—', h((string)($r['d'] ?? '')) ?: '—', jm_a('報告書を作る', 'report', array('site' => $x['id']), 'btn sm')); }, jm_site_rows('1=1')), '場所はまだありません。', true) . '</div>'; jm_foot(); return; }
    [$f, $to] = jm_report_range($sid); $q = array('site' => $sid, 'from' => $f, 'to' => $to); $m = jm_report_data($sid, $f, $to); $r = $m['report']; $cm = (string)($r['comment'] ?? ''); $df = (string)($r['draft'] ?? ''); $sent = (string)($r['sent_on'] ?? '');
    if (jm_post()) {
        $t = jm_post_s('comment', 4000);
        if (isset($_POST['drop'])) { jm_report_save($sid, $f, $to, array('draft' => '', 'draft_by' => '')); jm_flash('下書きを捨てました。'); }
        elseif (isset($_POST['sent'])) { $x = jm_post_s('sent_on'); $d = jm_date($x); if ($x !== '' && ($d === '' || $d > jm_today() || $d < $f)) $err = '送った日「' . mb_substr($x, 0, 30) . '」は、報告の期間の始まりから今日までの日付で入れてください。'; else { jm_report_save($sid, $f, $to, array('sent_on' => $d)); jm_flash('送った日を保存しました。'); } }
        else { $err = jm_guard(array('まとめ' => $t), isset($_POST['open_ok'])); if ($err === '') { jm_report_save($sid, $f, $to, array('comment' => $t) + (isset($_POST['adopt']) ? array('draft' => '', 'draft_by' => '') : array())); jm_flash(isset($_POST['adopt']) ? '下書きを確かめて、報告書のまとめにしました。' : 'まとめを保存しました。'); } elseif (isset($_POST['adopt'])) $df = $t; else $cm = $t; }
        if ($err === '') { jm_go(jm_u('report', $q)); return; }
    }
    jm_begin('報告書　' . $s['name'], 'report', jm_a('報告書を印刷する', 'print', array('f' => 'report') + $q, 'btn sm'), $err); $ok = '<label class="c"><input type="checkbox" name="open_ok" value="1"> <span>「倒れない」「安全」などの約束になる言葉を読み直した</span></label>';
    echo '<form class="bar noprint"><input type="hidden" name="p" value="report"><input type="hidden" name="site" value="' . $sid . '"><label class="mut">期間 <input type="text" name="from" value="' . h($f) . '" style="width:140px" aria-label="期間の始まり"></label><span>〜</span><input type="text" name="to" value="' . h($to) . '" style="width:140px" aria-label="期間の終わり"><button class="btn sm">見る</button></form>';
    $j = array(); foreach ($m['judge'] as $k => $n) if ($n) $j[] = jm_judge_tag($k) . ' ' . $n . ' 本'; $nt = count(array_filter($m['trees'], fn($x) => !$x['v'] && $x['t']['state'] === 'live')); echo jm_card('この期間の中身', '<p>点検した木 <b>' . $m['seen'] . ' 本</b>' . ($nt ? '　' . jm_tag('unknown', 'この期間に点検していない木 ' . $nt . ' 本') : '') . '</p><p>' . (implode('　', $j) ?: 'この期間の点検の記録はありません。') . '</p>' . ($m['blank'] ? '<p class="mut">未確認・見られなかった項目が、のべ ' . $m['blank'] . ' あります（報告書にもそう出ます）。</p>' : ''));
    if ($df !== '') echo jm_card('AI の下書き', '<div class="note">' . h($r['draft_by'] ?? '') . ' の下書きです。確かめて直し、押すまで報告書に入りません。</div><form method="post">' . jm_csrf() . '<textarea name="comment" aria-label="AI の下書き" style="min-height:120px">' . h($df) . '</textarea>' . $ok . '<p class="bar" style="margin-top:8px"><button class="btn sm" name="adopt" value="1">確かめて報告書に入れる</button><button class="btn gray sm" name="drop" value="1">捨てる</button></p></form>');
    echo jm_card('まとめと送った日', '<form method="post">' . jm_csrf() . '<label class="f" for="cm">お客様へのまとめ（報告書のはじめに載ります）</label><textarea id="cm" name="comment" style="min-height:110px">' . h($cm) . '</textarea>' . $ok . '<p style="margin-top:8px"><button class="btn sm">保存する</button></p></form><form method="post" class="bar">' . jm_csrf() . '<label class="mut">送った日 <input type="text" name="sent_on" value="' . h($sent) . '" placeholder="' . h(jm_today()) . '" style="width:140px"></label><button class="btn gray sm" name="sent" value="1">送った日を保存</button></form>');
    echo jm_card('木ごとの中身', jm_table(array('木', '判定', '所見', '載る写真'), array_map(fn($x) => array(jm_tlink($x['t']), $x['v'] ? jm_judge_tag($x['v']['judge']) : ($x['t']['state'] === 'live' ? jm_tag('unknown', '点検していない') : jm_tag('gray', jm_states()[$x['t']['state']])), $x['v'] ? h(implode('、', $x['r']['found']) ?: $x['r']['text']) : '—', $x['v'] ? count(jm_files('insp', (int)$x['v']['id'], true)) . ' 枚' : '—'), $m['trees']), '木はまだありません。', true)); jm_foot();
}

/* ----- 決まり・設定 ----- */
function jm_page_rules(): void
{
    jm_begin('決まりと出どころ', 'x'); echo '<div class="card"><div class="note">' . h(jm_disclaimer()) . '</div>' . jm_table(array('決まり', '中身', '出どころ'), array_map(fn($r) => array('<b>' . h($r[0]) . '</b>', h($r[1]), '<span class="mut">' . h($r[2]) . '</span>'), jm_rule_rows()), '') . '</div>' . jm_card('この台帳では決められないこと（確かめる先）', jm_table(array('確かめること', '確かめる先'), array_map(fn($r) => array(h($r[0]), h($r[1])), jm_ask_rows()), ''));
    echo jm_card('点検の項目と、もとにしたところ', jm_table(array('項目', '選ぶ所見（参考の段階）', 'もとにしたところ'), array_map(fn($x) => array(h($x['t']), h(implode('／', array_map(fn($c) => $c[0] . ($c[1] !== '' ? '（' . $c[1] . '）' : ''), $x['c']))), h($x['b'])), array_values(jm_items())), ''));
    $l = ''; foreach (jm_laws() as $x) $l .= '<li><a href="https://laws.e-gov.go.jp/law/' . h($x['id']) . '" rel="noopener">' . h($x['name']) . '</a>（' . h($x['num']) . '）<br><span class="mut">' . h($x['ver']) . '</span></li>'; $s = ''; foreach (jm_sources() as $x) $s .= '<li><a href="' . h($x[1]) . '" rel="noopener">' . h($x[0]) . '</a></li>'; echo jm_card('確かめた法令の版（' . JM_CHECKED_ON . '）', '<ul>' . $l . '</ul>') . jm_card('指針・公表物', '<ul>' . $s . '</ul>'); jm_foot();
}
function jm_page_settings(): void
{
    $err = ''; if (jm_post()) { $n = array(); foreach (jm_soon_spec() as $k => [$d, $lo, $hi, $l]) { $x = jm_int(jm_post_s($k)); if ($x === null || $x < $lo || $x > $hi) { $err = $l . 'は ' . $lo . '〜' . $hi . ' の整数で入れてください。'; break; } $n[$k] = $x; } if ($err === '') { foreach ($n as $k => $x) jm_set('soon_' . $k, (string)$x); jm_flash('保存しました。'); jm_go(jm_u('settings')); return; } }
    jm_begin('設定', 'x', '', $err); echo '<div class="card"><p class="mut">会社で決める値です（法令や指針の値ではありません）。</p><form method="post">' . jm_csrf(); foreach (jm_soon_spec() as $k => [$d, $lo, $hi, $l]) echo '<label class="f" for="s_' . $k . '">' . h($l) . '（' . $lo . '〜' . $hi . '）</label><input type="text" id="s_' . $k . '" name="' . $k . '" value="' . h(jm_post() ? jm_post_s($k) : (string)jm_soon($k)) . '" inputmode="numeric" style="max-width:140px">';
    echo '<p style="margin-top:14px"><button class="btn">保存する</button></p></form></div>' . jm_card('会社の名前など', '<p>サーバーの kjumoku_config.php で決めます：JM_ORG_NAME（会社の名前）・JM_ORG_TEL（電話）・JM_ORG_NOTE（報告書に出す許可や資格）・JM_API_TOKEN（AI の窓口）・JM_FILE_MAX_MB・JM_DATA_DIR・JM_BRAND_COLOR。使う人は「使う人」で足します。</p>'); $b = ''; foreach (jm_csv_names() as $t => $l) if ($t !== 'template') $b .= jm_a($l, 'csv', array('t' => $t)); echo jm_card('CSV', '<p class="mut">社内のメモと現場への連絡は、どの CSV にも出しません。</p><p class="bar">' . $b . jm_a('木を CSV で入れる', 'import') . '</p>'); jm_foot();
}

function jm_csv_out(string $name) { header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name . '_' . date('Ymd') . '.csv')); $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); return $o; }
/** 表計算で式として動く頭の文字（前に空白や改行があっても、全角でも）には ' を付ける。数だけの値はそのまま。 */
function jm_csv_cell($x): string { $x = (string)$x; return preg_match('/^[\s\x{3000}\x00-\x1F]*[=+\-@＝＋－＠|%]/u', $x) && !preg_match('/^-?\d+(\.\d+)?$/D', $x) || preg_match('/^[\t\r\n]/', $x) ? "'" . $x : $x; }
function jm_put($o, array $row): void { fputcsv($o, array_map('jm_csv_cell', $row), ',', '"', ''); }
function jm_csv_names(): array { return array('trees' => '木の台帳', 'insps' => '点検の記録', 'works' => '手入れと対応', 'due' => '点検の期限', 'clients' => 'お客様', 'template' => '木の取り込みの見本'); }
function jm_import_cols(): array { return array('cname' => 'お客様', 'sname' => '場所', 'no' => '木の番号', 'species' => '樹種', 'size' => '高さの区分', 'place' => '場所の目印', 'planted' => '植えた年', 'girth' => '幹周cm', 'height' => '樹高m', 'spread' => '枝張りm', 'every' => '点検の間隔', 'heavy' => '重点の木'); }
function jm_page_csv(): void { $t = jm_get_s('t'); if (!isset(jm_csv_names()[$t])) { jm_404(); return; } $o = jm_csv_out(jm_csv_names()[$t]); jm_csv_rows($t, function (array $r) use ($o) { jm_put($o, $r); }); fclose($o); }
/** CSV の中身。社内のメモ・現場への連絡は読まない。 */
function jm_csv_rows(string $t, callable $put): void
{
    $every = fn($k) => jm_every()[$k][0] ?? ''; $nx = fn($a, $k) => $a[$k] ?? '未確認';
    if ($t === 'template') { $put(array_values(jm_import_cols())); $put(array('見本台マンション管理組合', '見本台マンション 敷地', '1', 'ケヤキ', '高木（3m以上）', '正門の右', '1985年ごろ', '182', '12', '8', '1年に1回', 'はい')); }
    elseif ($t === 'clients') { $put(array('お客様', 'ふりがな', '種類', '窓口', '電話番号', 'メール', '住所', '契約の始まり', '契約の終わり', '木の数')); foreach (jm_all('SELECT * FROM clients ORDER BY kana, name') as $c) $put(array($c['name'], $c['kana'], $nx(jm_client_kinds(), $c['kind']), $c['person'], $c['tel'], $c['email'], $c['address'], $c['contract_from'], $c['contract_to'], jm_count("SELECT COUNT(*) FROM trees t JOIN sites s ON s.id = t.site_id WHERE s.client_id = ? AND t.state = 'live'", array((int)$c['id'])))); }
    elseif ($t === 'trees') { $put(array_merge(array_values(jm_import_cols()), array('近くにあるもの', '保存樹など', '木の状態', '無くなった日', '最後の点検', '最後の判定', '次の期限'))); foreach (jm_trees() as $x) { $v = jm_last_insp((int)$x['id']); $put(array($x['cname'], $x['sname'], $x['no'], $x['species'], jm_sizes()[$x['size']] ?? '', $x['place'], $x['planted'], $x['girth'], $x['height'], $x['spread'], $every($x['every']), (int)$x['heavy'] ? 'はい' : '', jm_near_text($x), $nx(jm_hozon(), $x['hozon']), jm_states()[$x['state']], $x['removed_on'], $v['done_on'] ?? '', $v ? jm_judges()[$v['judge']][0] : 'まだ点検していない', jm_due_text(jm_due($x)))); } }
    elseif ($t === 'insps') { $it = jm_items(); $put(array_merge(array('場所', '木の番号', '樹種', '点検した日', '種類', '点検した人', '幹周cm', '結果', '参考の段階（いちばん重いもの）'), array_column($it, 't'), array('ようす', '樹勢', '樹形', '判定', '判定の理由', '次に見る日', '説明', '状態')));
        foreach (jm_all('SELECT * FROM insps ORDER BY done_on, id') as $v) { $x = jm_tree((int)$v['tree_id']); $ck = jm_json($v['checks']); $nt = jm_json($v['notes']); $r = jm_result($v); $m = array(); $n = array(); foreach ($it as $k => $i) { $z = (string)($ck[$k] ?? ''); $m[] = $i['c'][$z][0] ?? array('none' => 'なし', 'na' => '見られない')[$z] ?? '未確認'; if (isset($nt[$k])) $n[] = $i['t'] . '：' . $nt[$k]; } $put(array_merge(array($x['sname'], $x['no'], $x['species'], $v['done_on'], jm_insp_kinds()[$v['kind']] ?? '', $v['person'], $v['girth'], $r['text'], $r['top']), $m, array(implode('／', $n), $nx(jm_vigor(), $v['vigor']), $nx(jm_form(), $v['form']), jm_judges()[$v['judge']][0] ?? '', $v['why'], $v['next_on'], $v['findings'], $v['status'] === 'draft' ? 'AI の下書き' : ''))); } }
    elseif ($t === 'works') { $put(array('場所', '木の番号', '樹種', '種類', 'すること', '進み具合', 'お客様に伝えた日', 'お客様の返事', '資格・届出の確かめ', '予定の日', '終わった日', 'した人・頼んだ先', '診断の区分', 'したこと・結果')); foreach (jm_works(0, 0, false) as $w) $put(array($w['sname'], $w['no'], $w['species'], jm_work_kinds()[$w['kind']][0] ?? '', $w['what'], jm_work_states()[$w['state']] ?? '', $w['told_on'], $w['reply'], $w['lic'], $w['plan_on'], $w['done_on'], $w['vendor'], jm_grades()[$w['grade']] ?? '', $w['result'])); }
    elseif ($t === 'due') { $put(array('お客様', '場所', '木の番号', '樹種', '重点', '期限', '残りの日数', '状態', '理由')); foreach (jm_due_rows() as $r) { $d = $r[3]; $put(array($r[2]['cname'], $r[2]['sname'], $r[2]['no'], $r[2]['species'], (int)$r[2]['heavy'] ? 'はい' : '', $d['date'], $d['date'] !== '' ? jm_days(jm_today(), $d['date']) : '', array('over' => '過ぎた', 'near' => '近い', 'ok' => 'まだ先', 'unknown' => '未確認')[$d['st']] ?? '', $d['why'])); } }
}
/** 木の CSV を読む。1行でも読めなければ何も入れない。戻り値 [足した数, 直した数, エラーの配列, 読まなかった見出し]。空の欄は、前の値を消さない。 */
function jm_import(string $csv): array
{
    if (str_starts_with($csv, "\xEF\xBB\xBF")) $csv = substr($csv, 3); if (!mb_check_encoding($csv, 'UTF-8')) { if (!mb_check_encoding($csv, 'SJIS-win')) return array(0, 0, array('文字コードを読めません。UTF-8 か Shift_JIS で保存してください。'), array()); $csv = mb_convert_encoding($csv, 'UTF-8', 'SJIS-win'); }
    $f = fopen('php://temp', 'r+'); fwrite($f, $csv); rewind($f); $cols = jm_import_cols(); $head = array_map(fn($x) => trim((string)$x), fgetcsv($f, 0, ',', '"', '') ?: array()); $at = array(); foreach ($cols as $k => $l) { $i = array_search($l, $head, true); if ($i !== false) $at[$k] = $i; } $skip = array_values(array_filter(array_diff($head, $cols), 'strlen'));
    foreach (array('cname', 'sname', 'no') as $k) if (!isset($at[$k])) return array(0, 0, array('見出しの行に「' . $cols[$k] . '」がありません。'), $skip);
    $names = array('size' => jm_sizes(), 'every' => array_map(fn($e) => $e[0], jm_every())); $max = array('girth' => 2000, 'height' => 100, 'spread' => 100); $err = array(); $add = 0; $upd = 0; $line = 1; $seen = array(); $db = jm_db(); $db->beginTransaction();
    while (($r = fgetcsv($f, 0, ',', '"', '')) !== false) {
        $line++; if (count($r) === 1 && trim((string)$r[0]) === '') continue; if ($line > 5001) { $err[] = '1度に入れられるのは 5,000 行までです。'; break; }
        $v = array(); foreach ($at as $k => $i) { $x = trim((string)($r[$i] ?? '')); $v[$k] = mb_substr(preg_match("/^'[\s\x{3000}]*[=+\-@＝＋－＠|%]/u", $x) ? substr($x, 1) : $x, 0, 300); } $e = '';
        foreach (array('cname', 'sname', 'no') as $k) if ($v[$k] === '' && !$e) $e = '「' . $cols[$k] . '」が空です';
        foreach ($names as $k => $o) if (!$e && ($v[$k] ?? '') !== '') { $x = array_search($v[$k], $o, true); if ($x === false) $e = $cols[$k] . '「' . $v[$k] . '」は、' . implode('・', $o) . ' のどれかにしてください'; else $v[$k] = $x; }
        foreach ($max as $k => $m) if (!$e && ($v[$k] ?? '') !== '') { $x = jm_num($v[$k], $m); if ($x === null) $e = $cols[$k] . '「' . $v[$k] . '」は、' . $m . ' までの数で入れてください'; else $v[$k] = $x; }
        if (!$e && ($v['heavy'] ?? '') !== '') { if (!in_array($v['heavy'], array('はい', 'いいえ'), true)) $e = '重点の木「' . $v['heavy'] . '」は、はい・いいえ・空 のどれかにしてください'; else $v['heavy'] = $v['heavy'] === 'はい' ? 1 : 0; }
        $key = $v['cname'] . "\0" . $v['sname'] . "\0" . $v['no']; if (!$e && isset($seen[$key])) $e = $seen[$key] . ' 行目と同じ場所・番号です'; $seen[$key] = $line;
        if (!$e) {
            $c = jm_all('SELECT id FROM clients WHERE name = ?', array($v['cname'])); $n = array_filter(array_diff_key($v, array('cname' => 1, 'sname' => 1, 'no' => 1)), fn($x) => $x !== '');
            if (count($c) > 1) $e = '同じ名前のお客様が2つあります。画面から入れてください';
            else { $cid = $c ? (int)$c[0]['id'] : jm_insert('clients', array('name' => $v['cname'])); $s = jm_one('SELECT id FROM sites WHERE client_id = ? AND name = ?', array($cid, $v['sname'])); $sid = $s ? (int)$s['id'] : jm_insert('sites', array('client_id' => $cid, 'name' => $v['sname'], 'state' => 'use')); $t = jm_one('SELECT id FROM trees WHERE site_id = ? AND no = ?', array($sid, $v['no'])); if ($t) { if ($n) jm_update('trees', (int)$t['id'], $n); $upd++; } else { jm_insert('trees', $n + array('site_id' => $sid, 'no' => $v['no'], 'state' => 'live')); $add++; } }
        }
        if ($e) { $err[] = $line . ' 行目：' . $e; if (count($err) >= 20) break; }
    }
    if ($line === 1) $err[] = '中身の行がありません。'; if ($err) { $db->rollBack(); return array(0, 0, $err, $skip); } $db->commit(); return array($add, $upd, array(), $skip);
}
function jm_page_import(): void
{
    $err = '';
    if (jm_post()) { $f = $_FILES['csv'] ?? array(); if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || $f['size'] > 5 * 1048576) $err = 'CSV ファイル（5MB まで）を選んでください。'; else { [$a, $u, $e, $sk] = jm_import((string)file_get_contents($f['tmp_name'])); if ($e) $err = "読めない行があるので、何も入れていません。\n" . implode("\n", $e); else { jm_flash('木を ' . $a . ' 本足し、' . $u . ' 本を直しました。' . ($sk ? '読まなかった列：' . mb_strimwidth(implode('・', $sk), 0, 120, '…') . '。' : '')); jm_go(jm_u('sites')); return; } } }
    jm_begin('木を CSV で入れる', 'sites', '', $err); echo '<div class="card"><p>見出しの行は、見本のとおりにしてください。お客様と場所が無ければ作ります。同じ場所・同じ番号の木があれば、入っている欄だけを直します（空の欄は前の値を残します）。1行でも読めなければ、何も入れません。UTF-8 と Shift_JIS を読めます。</p><p>' . jm_a('見本の CSV', 'csv', array('t' => 'template')) . '</p><form method="post" enctype="multipart/form-data">' . jm_csrf() . '<input type="file" name="csv" accept=".csv,text/csv" aria-label="CSV"><p style="margin-top:12px"><button class="btn">読み込む</button></p></form></div>'; jm_foot();
}

/* ----- ファイル ----- */
function jm_page_file(int $id): void
{
    $f = jm_get('files', $id); $path = $f ? jm_dir() . '/files/' . basename((string)$f['path']) : ''; if (!$f || !is_file($path)) { jm_404('ファイルが見つかりません'); return; }
    header('Content-Type: ' . (in_array($f['mime'], array('image/jpeg', 'application/pdf'), true) ? $f['mime'] : 'application/octet-stream')); header('X-Content-Type-Options: nosniff'); header('X-Robots-Tag: noindex'); header('Cache-Control: private, no-store'); header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($f['mime'] === 'application/pdf' ? 'document_' . $id . '.pdf' : 'photo_' . $id . '.jpg')); readfile($path);
}
function jm_owner_url(string $o, int $id): string { return jm_u(array('site' => 'map', 'tree' => 'tree', 'insp' => 'insp_edit', 'work' => 'work_edit')[$o] ?? '', array('id' => $id)); }
function jm_page_file_edit(int $id): void
{
    $f = jm_get('files', $id); if (!$f || !jm_post()) { jm_404(); return; }
    if (isset($_POST['del'])) { @unlink(jm_dir() . '/files/' . basename((string)$f['path'])); jm_exec('DELETE FROM files WHERE id = ?', array($id)); } else jm_update('files', $id, array('pub' => ($_POST['pub'] ?? '') === '1' ? 1 : 0)); jm_go(jm_owner_url($f['owner'], (int)$f['owner_id']));
}
function jm_page_file_add(int $id): void
{
    $o = jm_get_s('o'); if (!jm_post() || !in_array($o, array('site', 'tree'), true) || !jm_get($o === 'site' ? 'sites' : 'trees', $id)) { jm_404(); return; } $e = jm_save_files($o, $id, $_FILES['photo'] ?? array(), jm_post_s('cap', 120), 1); jm_flash($e !== '' ? $e : 'ファイルを置きました。'); jm_go(jm_owner_url($o, $id));
}
function jm_upload_form(string $o, int $id, string $ph): string { return '<form method="post" enctype="multipart/form-data" action="' . h(jm_u('file_add', array('o' => $o, 'id' => $id))) . '">' . jm_csrf() . '<div><input type="file" name="photo[]" multiple accept="image/jpeg,image/png' . ($o === 'site' ? ',application/pdf' : '') . '" data-shrink aria-label="ファイル"><p class="mut shr" style="margin:4px 0"></p></div><div class="bar"><input type="text" name="cap" placeholder="' . h($ph) . '" aria-label="説明" style="max-width:320px"><button class="btn sm">ファイルを足す</button></div></form>' . jm_shrink_js(); }

/* ================= AI（MCP）の窓口 ================= */
// 読むだけ＋下書きだけ。連絡先・住所・社内のメモ・現場への連絡・写真・使う人の一覧は、ここから出さない。
function jm_api_mcp(): void
{
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
    $out = function (int $c, array $a): void { http_response_code($c); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); }; $tok = (string)JM_API_TOKEN;
    if ($tok === '' || JM_DEMO) { $out(404, array('ok' => false, 'error' => 'AI の窓口は閉じています（JM_API_TOKEN が空）')); return; }
    if (!jm_post()) { $out(405, array('ok' => false, 'error' => 'POST で呼んでください')); return; }
    if (!jm_gate('mcp_fail.json')) { $out(429, array('ok' => false, 'error' => '合言葉の間違いが続いたため、しばらく止めています')); return; }
    if (!hash_equals($tok, (string)($_SERVER['HTTP_X_KJUMOKU_TOKEN'] ?? ''))) { usleep(300000); $out(401, array('ok' => false, 'error' => '合言葉（トークン）が違います')); return; }
    jm_gate('mcp_fail.json', '', true); $in = json_decode((string)file_get_contents('php://input'), true); if (!is_array($in)) { $out(400, array('ok' => false, 'error' => '本文は JSON で送ってください')); return; }
    $res = jm_mcp_cmd(is_string($in['cmd'] ?? null) ? $in['cmd'] : '', is_array($in['args'] ?? null) ? $in['args'] : array());
    if (isset($res['_error'])) { $out($res['_code'], array('ok' => false, 'error' => $res['_error'])); return; } $out(200, array('ok' => true, 'result' => $res));
}
function jm_mcp_tree(array $t): array
{
    $d = jm_due($t); $v = jm_last_insp((int)$t['id']); return array('id' => (int)$t['id'], 'site_id' => (int)$t['site_id'], 'site' => $t['sname'], 'no' => $t['no'], 'species' => $t['species'] ?: null, 'place' => $t['place'], 'girth_cm' => $t['girth'] ?: null, 'height_m' => $t['height'] ?: null, 'near' => jm_near_text($t) ?: null, 'heavy' => (bool)(int)$t['heavy'], 'protected' => jm_hozon()[$t['hozon']] ?? '未確認', 'state' => jm_states()[$t['state']], 'last_judgement' => $v ? jm_judges()[$v['judge']][0] : null, 'last_inspected_on' => $v['done_on'] ?? null, 'due' => array('text' => jm_due_text($d), 'state' => $d['st'], 'date' => $d['date'] ?: null, 'why' => $d['why']));
}
function jm_mcp_insp(array $v): array
{
    $ck = jm_json($v['checks']); $nt = jm_json($v['notes']); $r = jm_result($v); $c = array(); foreach (jm_items() as $k => $x) { $m = (string)($ck[$k] ?? ''); $c[$x['t']] = array_filter(array('finding' => $x['c'][$m][0] ?? array('none' => 'なし', 'na' => '見られない')[$m] ?? '未確認', 'reference_grade' => $x['c'][$m][1] ?? '', 'note' => $nt[$k] ?? ''), 'strlen'); }
    return array('id' => (int)$v['id'], 'tree_id' => (int)$v['tree_id'], 'done_on' => $v['done_on'], 'kind' => jm_insp_kinds()[$v['kind']] ?? null, 'person' => $v['person'], 'girth_cm' => $v['girth'] ?: null, 'result' => $r['text'], 'checks' => $c, 'vigor' => jm_vigor()[$v['vigor']] ?? '未確認', 'form' => jm_form()[$v['form']] ?? '未確認', 'judgement' => jm_judges()[$v['judge']][0] ?? null, 'reason' => $v['why'], 'next_on' => $v['next_on'] ?: null, 'findings' => $v['findings'], 'is_ai_draft' => $v['status'] === 'draft');
}
function jm_mcp_work(array $w): array { return array('id' => (int)$w['id'], 'tree_id' => (int)$w['tree_id'], 'tree' => jm_tname($w), 'site' => $w['sname'], 'kind' => jm_work_kinds()[$w['kind']][0] ?? null, 'state' => jm_work_states()[$w['state']] ?? null, 'what' => $w['what'], 'told_on' => $w['told_on'] ?: null, 'reply' => $w['reply'], 'planned_on' => $w['plan_on'] ?: null, 'done_on' => $w['done_on'] ?: null, 'result' => $w['result'], 'expert_grade' => jm_grades()[$w['grade']] ?? null); }
/** MCP の命令（試験から直接呼べるように分けてある）。 */
function jm_mcp_cmd(string $cmd, array $a): array
{
    $note = jm_disclaimer() . '「参考の段階」は国の指針の参考資料の外観の基準を写したもので、木の総合判定ではない。倒れない・安全とは書かないこと。'; $int = fn(string $k) => is_numeric($a[$k] ?? null) ? (int)$a[$k] : 0; $str = fn(string $k, int $n = 300) => is_scalar($a[$k] ?? null) ? mb_substr(trim(mb_scrub((string)$a[$k], 'UTF-8')), 0, $n) : ''; $bad = fn(string $e, int $c = 400) => array('_error' => $e, '_code' => $c);
    if ($cmd === 'summary') { $n = array('n' => 0, 'over' => 0, 'near' => 0, 'unknown' => 0, 'ok' => 0); $ss = jm_site_rows(); foreach ($ss as $s) foreach (jm_site_stat((int)$s['id']) as $k => $x) $n[$k] += $x; $w = jm_works(); return array('today' => jm_today(), 'org' => JM_ORG_NAME, 'sites' => count($ss), 'trees' => $n['n'], 'overdue' => $n['over'], 'soon' => $n['near'], 'unknown' => $n['unknown'], 'open_works' => count($w), 'urgent_or_expert' => count(array_filter($w, fn($x) => in_array($x['kind'], array('oukyu', 'shindan'), true))), 'waiting_reply' => count(array_filter($w, fn($x) => $x['state'] === 'asked')), 'ai_drafts_waiting' => jm_count("SELECT COUNT(*) FROM insps WHERE status = 'draft'") + jm_count("SELECT COUNT(*) FROM reports WHERE draft <> ''"), 'note' => $note); }
    if ($cmd === 'sites') return array('sites' => array_map(fn($s) => array('id' => (int)$s['id'], 'client' => $s['cname'], 'client_kind' => jm_client_kinds()[$s['ckind']] ?? null, 'name' => $s['name'], 'every' => jm_every()[$s['every']][0] ?? null, 'state' => $s['state'] === 'use' ? '点検中' : '終わった') + array('counts' => jm_site_stat((int)$s['id'])), jm_site_rows('1=1')), 'note' => $note);
    if ($cmd === 'trees') { if (!jm_get('sites', $int('site_id'))) return $bad('site_id の場所が見つかりません', 404); return array('trees' => array_map('jm_mcp_tree', jm_trees($int('site_id'))), 'note' => $note); }
    if ($cmd === 'tree') { $t = jm_tree($int('tree_id')); return $t ? array('tree' => jm_mcp_tree($t), 'inspections' => array_map('jm_mcp_insp', jm_all('SELECT * FROM insps WHERE tree_id = ? ORDER BY done_on DESC, id DESC LIMIT 40', array((int)$t['id']))), 'works' => array_map('jm_mcp_work', jm_works(0, (int)$t['id'], false)), 'note' => $note) : $bad('tree_id の木が見つかりません', 404); }
    if ($cmd === 'due') return array('today' => jm_today(), 'trees' => array_values(array_map(fn($x) => jm_mcp_tree($x[2]), array_filter(jm_due_rows(), fn($x) => $x[0] < 3 && (!$int('site_id') || (int)$x[2]['site_id'] === $int('site_id'))))), 'note' => $note);
    if ($cmd === 'works') return array('works' => array_map('jm_mcp_work', jm_works($int('site_id'), 0, empty($a['include_done']))), 'note' => $note);
    if ($cmd === 'report' || $cmd === 'draft_report') {
        $s = jm_get('sites', $int('site_id')); if (!$s) return $bad('site_id の場所が見つかりません', 404); $f = jm_date($str('from')); $t = jm_date($str('to')); if ($f === '' || $t === '' || $f > $t) return $bad('from と to は 2026-04-01 の形で、期間の始まりと終わりを入れてください');
        if ($cmd === 'report') { $m = jm_report_data((int)$s['id'], $f, $t); return array('site' => $s['name'], 'from' => $f, 'to' => $t, 'inspected' => $m['seen'], 'not_inspected' => count(array_filter($m['trees'], fn($x) => !$x['v'] && $x['t']['state'] === 'live')), 'judgements' => array_combine(array_map(fn($k) => jm_judges()[$k][0], array_keys($m['judge'])), array_values($m['judge'])), 'trees' => array_map(fn($x) => array('tree' => jm_mcp_tree($x['t']), 'inspection' => $x['v'] ? jm_mcp_insp($x['v']) : null, 'done_works' => array_map('jm_mcp_work', $x['done']), 'open_works' => array_map('jm_mcp_work', $x['open'])), $m['trees']), 'comment' => $m['report']['comment'] ?? '', 'sent_on' => ($m['report']['sent_on'] ?? '') ?: null, 'note' => $note); }
        $c = $str('comment', 4000); if ($c === '') return $bad('comment を入れてください'); $e = jm_guard(array('まとめ' => $c), false); if ($e !== '') return $bad($e); jm_report_save((int)$s['id'], $f, $t, array('draft' => $c, 'draft_by' => $str('by', 60) ?: 'AI の窓口')); return array('review' => '「報告書」で人が「確かめて報告書に入れる」を押すまで、報告書に入りません。', 'path' => '?p=report&site=' . $s['id'] . '&from=' . $f . '&to=' . $t);
    }
    if ($cmd === 'draft_inspection') {
        $t = jm_tree($int('tree_id')); if (!$t) return $bad('tree_id の木が見つかりません', 404); if ($t['state'] !== 'live') return $bad('この木は「' . jm_states()[$t['state']] . '」なので、点検を入れられません'); $sp = array_merge(jm_spec('insp'), jm_spec('insp2')); $in = array(); foreach ($sp as $f) if (isset($a[$f['k']]) && !in_array($f['k'], array('open_ok', 'memo'), true)) $in[$f['k']] = $a[$f['k']]; [$v, $e] = jm_read($sp, $in); if ($e !== '') return $bad($e);
        $v += jm_read_checks($a['checks'] ?? null, $a['notes'] ?? null); $e = jm_check_insp($v, $t); if ($e !== '') return $bad($e); $id = jm_insert('insps', $v + array('tree_id' => (int)$t['id'], 'person' => $str('person', 60), 'status' => 'draft', 'draft_by' => $str('by', 60) ?: 'AI の窓口')); return array('draft_id' => $id, 'result' => jm_result($v)['text'], 'review' => '台帳のホームの「AI の下書き」で、人が中身を確かめて「確かめて記録にする」を押すまで、期限・報告・手入れの一覧に入りません。', 'path' => '?p=insp_edit&id=' . $id, 'note' => $note);
    }
    if ($cmd === 'rules') return array('rules' => array_map(fn($r) => array('title' => $r[0], 'text' => $r[1], 'basis' => $r[2]), jm_rule_rows()), 'ask' => array_map(fn($r) => array('what' => $r[0], 'where' => $r[1]), jm_ask_rows()), 'laws' => jm_laws(), 'sources' => jm_sources(), 'checked_on' => JM_CHECKED_ON, 'note' => $note);
    return $bad('知らない cmd です: ' . mb_substr($cmd, 0, 40));
}

/* ================= デモの見本 ================= */
function jm_demo_seed(PDO $db): void { $f = JM_HOME . '/demo_seed/seed.php'; if (is_file($f)) { require $f; jm_demo_seed_run($db); } }
