<?php
/**
 * Kurage 社用車台帳（ksharyo）
 *
 * 自動車整備工場が、取引先の会社の車（社用車）をまとめて預かって管理するための台帳システム。
 * 取引先（会社）ごとに、使用の本拠・車両（登録番号・車検の満了日・定期点検・任意保険・リース）・運転者（免許の有効期限）・
 * 安全運転管理者と副安全運転管理者（選任と届出）・アルコール検知器・酒気帯びの確認の記録（アルコールチェック）を持ち、
 * 期限の近いものの一覧、会社ごとの月次の報告、CSV、印刷を出す。取引先の担当者は、自分の会社の合言葉でスマホから確認の記録を入れる。
 * 期限と台数の表示は条文で確かめた日数・台数から出した目安で、最終判断は車の使用者（取引先の会社）が行う。
 *
 *   ?p=            ホーム          ?p=companies 取引先     ?p=company&id= 取引先（本拠・車両・運転者・管理者・検知器）
 *   ?p=vehicles    車両            ?p=vehicle&id= 車両（点検・整備の記録）   ?p=drivers 運転者
 *   ?p=checks      アルコールチェックの記録   ?p=rec  スマホで記録   ?p=due 期限の一覧   ?p=report 月次の報告   ?p=rules 決まりと出どころ
 *
 * 置くもの: ksharyo.php / ksharyo_seido.php / ksharyo_print.php / ksharyo-mascot.png / ksharyo_config.php
 * データ : ksharyo_data/（SQLite。初回に .htaccess で外から読めないようにする）
 * 必要  : PHP 8.1 以上・PDO SQLite・mbstring
 *
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
require __DIR__ . '/ksharyo_seido.php';
require __DIR__ . '/ksharyo_print.php';
define('SY_HOME', PHP_SAPI === 'cli' && !getenv('SY_WEB_TEST') ? __DIR__ : dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? __FILE__)));
if (is_file(SY_HOME . '/ksharyo_config.php')) require SY_HOME . '/ksharyo_config.php';
function sy_def(string $k, $v): void { if (!defined($k)) define($k, $v); }
sy_def('SY_ORG_NAME', 'サンプル自動車整備');   // 画面と印刷に出す整備工場の名前
sy_def('SY_PASS', '');                          // 整備工場の人が入る合言葉（空のままでは入れない。デモを除く）
sy_def('SY_DATA_DIR', SY_HOME . '/ksharyo_data');
sy_def('SY_DEMO', false);                       // デモ（訪問者ごとに別のデータを作り、2日で消す）
sy_def('SY_API_TOKEN', '');                     // AI（MCP）の窓口の合言葉（空なら窓口は閉じている）
sy_def('SY_BRAND_COLOR', '#1d5fa8');
const SY_NAME = 'Kurage 社用車台帳';

/* ================= 共通 ================= */
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function sy_self(): string { return strtok((string)($_SERVER['REQUEST_URI'] ?? '/ksharyo.php'), '?'); }
function sy_u(string $p = '', array $q = array()): string { $q = ($p !== '' ? array('p' => $p) : array()) + $q; return sy_self() . ($q ? '?' . http_build_query($q) : ''); }
function sy_https(): bool { return isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'; }
function sy_now(): string { return date('Y-m-d H:i:s'); }
function sy_today(): string { return defined('SY_TODAY') ? SY_TODAY : date('Y-m-d'); }
/** 日付の入力を Y-m-d にする（2026-04-01・2026/4/1・2026年4月1日・令和8年4月1日・R8.4.1・20260401）。読めなければ ''。 */
function sy_date(string $s): string
{
    $s = trim(mb_convert_kana($s, 'as', 'UTF-8'));
    if ($s === '') return '';
    $era = array('令和' => 2018, 'R' => 2018, '平成' => 1988, 'H' => 1988, '昭和' => 1925, 'S' => 1925);
    if (preg_match('/^(令和|平成|昭和|R|H|S)\s*(\d{1,2}|元)\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})/u', $s, $m)) { $y = ($m[2] === '元' ? 1 : (int)$m[2]) + $era[$m[1]]; $mo = (int)$m[3]; $d = (int)$m[4]; }
    elseif (preg_match('/^(\d{4})\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})/u', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    elseif (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    else return '';
    return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : '';
}
/** 時刻の入力を H:i にする（7:05・0705・7時5分）。読めなければ ''。 */
function sy_time(string $s): string
{
    $s = trim(mb_convert_kana($s, 'as', 'UTF-8'));
    if (preg_match('/^(\d{1,2})\s*[:時]\s*(\d{1,2})?\s*分?$/u', $s, $m) || preg_match('/^(\d{2})(\d{2})$/', $s, $m)) { $hh = (int)$m[1]; $mm = (int)($m[2] ?? 0); if ($hh < 24 && $mm < 60) return sprintf('%02d:%02d', $hh, $mm); }
    return '';
}
function sy_wareki(string $ymd): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return $ymd;
    $y = (int)$m[1]; $md = (int)$m[2] . '月' . (int)$m[3] . '日';
    if ($ymd >= '2019-05-01') return '令和' . ($y - 2018 === 1 ? '元' : $y - 2018) . '年' . $md;
    return '平成' . ($y - 1988 === 1 ? '元' : $y - 1988) . '年' . $md;
}
function sy_days(string $from, string $to): int { return (int)round((strtotime($to . ' 12:00') - strtotime($from . ' 12:00')) / 86400); }
function sy_add_days(string $ymd, int $n): string { return $ymd === '' ? '' : date('Y-m-d', strtotime($ymd . ' 12:00 ' . ($n >= 0 ? '+' : '') . $n . ' days')); }
/** 月を足す。足した先の月に同じ日が無ければ、その月の最後の日にする。 */
function sy_add_months(string $ymd, int $months): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return '';
    $t = (int)$m[2] - 1 + $months; $y = (int)$m[1] + intdiv($t, 12); $t %= 12; if ($t < 0) { $t += 12; $y--; }
    $mo = $t + 1; $d = min((int)$m[3], (int)date('t', mktime(0, 0, 0, $mo, 1, $y)));
    return sprintf('%04d-%02d-%02d', $y, $mo, $d);
}
/** 年月（2026-12）。読めなければ今月。 */
function sy_month(string $s): string { return preg_match('/^(\d{4})-(\d{2})$/', $s, $m) && (int)$m[2] >= 1 && (int)$m[2] <= 12 ? $s : substr(sy_today(), 0, 7); }
function sy_month_label(string $ym): string { return (int)substr($ym, 0, 4) . '年' . (int)substr($ym, 5, 2) . '月'; }
function sy_month_end(string $ym): string { return $ym . '-' . date('t', strtotime($ym . '-01 12:00')); }

/* ================= 入力欄の決まり ================= */
/** k=列 l=見出し t=text|date|time|select|textarea|check|company|base|driver|vehicle|detector o=選ぶ欄 ph=例 w=幅（1=全幅・2=半分・3=3分の1） req=必須 help=説明 */
function sy_spec(string $t): array
{
    $kinds = array('' => '（選ぶ）'); foreach (sy_kinds() as $k => $v) $kinds[$k] = $v['name'];
    $S = array(
        'company' => array(
            array('k' => 'name', 'l' => '会社の名前', 'req' => 1, 'ph' => '例：株式会社〇〇商事', 'w' => 2), array('k' => 'tel', 'l' => '電話番号', 'w' => 3), array('k' => 'contact', 'l' => '担当者', 'w' => 3),
            array('k' => 'address', 'l' => '所在地', 'w' => 2), array('k' => 'email', 'l' => 'メール', 'w' => 2),
            array('k' => 'contract', 'l' => '預かっている業務（契約の中身）', 'ph' => '例：車検・点検の手配と期限の管理、月次の報告', 'w' => 1), array('k' => 'note', 'l' => 'メモ', 'w' => 1),
        ),
        'base' => array(
            array('k' => 'name', 'l' => '使用の本拠の名前', 'req' => 1, 'ph' => '例：本社・〇〇営業所', 'w' => 2), array('k' => 'address', 'l' => '所在地', 'w' => 2),
            array('k' => 'police', 'l' => '届出先（所在地を管轄する警察署）', 'ph' => '例：〇〇警察署', 'w' => 2, 'help' => '安全運転管理者の選任・解任は、使用の本拠の位置を管轄する公安委員会に届け出ます（道路交通法 第74条の3第5項）。窓口は警察署です'),
            array('k' => 'note', 'l' => 'メモ', 'w' => 2),
        ),
        'vehicle' => array(
            array('k' => 'company_id', 'l' => '取引先', 't' => 'company', 'req' => 1, 'w' => 3), array('k' => 'base_id', 'l' => '使用の本拠', 't' => 'base', 'w' => 3), array('k' => 'plate', 'l' => '登録番号（ナンバー）', 'req' => 1, 'ph' => '例：名古屋 300 あ 12-34', 'w' => 3),
            array('k' => 'kind', 'l' => '区分', 't' => 'select', 'o' => $kinds, 'req' => 1, 'w' => 2, 'help' => '車検の有効期間と定期点検の間隔の目安に使います。区分が当てはまらない車は「その他」にして、車検証と点検整備記録簿のとおりに入れてください'),
            array('k' => 'model', 'l' => '車名・型式', 'ph' => '例：〇〇 5BA-XXX', 'w' => 3), array('k' => 'capacity', 'l' => '乗車定員', 'ph' => '例：5', 'w' => 3),
            array('k' => 'first_reg', 'l' => '初度登録年月', 'ph' => '例：2023-04', 'w' => 3), array('k' => 'shaken_until', 'l' => '車検証の有効期間の満了する日', 't' => 'date', 'w' => 3), array('k' => 'odometer', 'l' => '走行距離（km・最後に見た値）', 'w' => 3),
            array('k' => 'tenken_last', 'l' => '前回の定期点検の日', 't' => 'date', 'w' => 3), array('k' => 'tenken_next', 'l' => '次の定期点検の日（決めてあれば）', 't' => 'date', 'w' => 3, 'help' => '空なら、前回の日に区分の間隔を足した日を目安にします'), array('k' => 'user_name', 'l' => '使う部署・人', 'w' => 3),
            array('k' => 'ins_company', 'l' => '任意保険の会社', 'w' => 3), array('k' => 'ins_no', 'l' => '証券番号', 'w' => 3), array('k' => 'ins_until', 'l' => '任意保険の満期日', 't' => 'date', 'w' => 3),
            array('k' => 'lease_company', 'l' => 'リース会社（リースのとき）', 'w' => 3), array('k' => 'lease_until', 'l' => 'リースの満了日', 't' => 'date', 'w' => 3), array('k' => 'retired_on', 'l' => '使わなくなった日（売却・返却・廃車）', 't' => 'date', 'w' => 3),
            array('k' => 'note', 'l' => 'メモ', 'w' => 1),
        ),
        'driver' => array(
            array('k' => 'company_id', 'l' => '取引先', 't' => 'company', 'req' => 1, 'w' => 3), array('k' => 'base_id', 'l' => '使用の本拠', 't' => 'base', 'w' => 3), array('k' => 'name', 'l' => '氏名', 'req' => 1, 'w' => 3),
            array('k' => 'license_kind', 'l' => '免許の種類', 'ph' => '例：普通・準中型', 'w' => 3), array('k' => 'license_until', 'l' => '免許証の有効期限', 't' => 'date', 'w' => 3, 'help' => '免許証の「〇年〇月〇日まで有効」の日'), array('k' => 'tel', 'l' => '電話番号', 'w' => 3),
            array('k' => 'left_on', 'l' => '運転をやめた日（退職・異動）', 't' => 'date', 'w' => 3), array('k' => 'note', 'l' => 'メモ', 'w' => 2),
        ),
        'manager' => array(
            array('k' => 'base_id', 'l' => '使用の本拠', 't' => 'base', 'req' => 1, 'w' => 3), array('k' => 'role', 'l' => '役目', 't' => 'select', 'o' => array('' => '（選ぶ）', 'main' => '安全運転管理者', 'sub' => '副安全運転管理者'), 'req' => 1, 'w' => 3), array('k' => 'name', 'l' => '氏名', 'req' => 1, 'w' => 3),
            array('k' => 'appointed_on', 'l' => '選任した日', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'notified_on', 'l' => '選任の届出をした日', 't' => 'date', 'w' => 3, 'help' => '選任した日から15日以内（道路交通法 第74条の3第5項）'), array('k' => 'course_on', 'l' => '講習を受けた日（最近）', 't' => 'date', 'w' => 3, 'help' => '公安委員会から講習の通知が来たら受けさせます（同 第9項）'),
            array('k' => 'dismissed_on', 'l' => '解任した日', 't' => 'date', 'w' => 3), array('k' => 'dismiss_notified_on', 'l' => '解任の届出をした日', 't' => 'date', 'w' => 3, 'help' => '解任したときも15日以内に届け出ます（同 第5項）'), array('k' => 'note', 'l' => 'メモ', 'w' => 3),
        ),
        'detector' => array(
            array('k' => 'base_id', 'l' => '使用の本拠', 't' => 'base', 'w' => 3), array('k' => 'name', 'l' => '検知器の名前・型番', 'req' => 1, 'ph' => '例：〇〇 AL-100', 'w' => 3), array('k' => 'serial', 'l' => '製造番号・社内の番号', 'w' => 3),
            array('k' => 'start_on', 'l' => '使い始めた日', 't' => 'date', 'w' => 3), array('k' => 'replace_on', 'l' => '交換・校正の目安の日', 't' => 'date', 'w' => 3, 'help' => '取扱説明書の使用期限・使用回数から決めた日。検知器は常に有効に保ちます（道路交通法施行規則 第9条の10第7号）'), array('k' => 'checked_on', 'l' => '最後に動作を確かめた日', 't' => 'date', 'w' => 3),
            array('k' => 'retired_on', 'l' => '使うのをやめた日', 't' => 'date', 'w' => 3), array('k' => 'note', 'l' => 'メモ', 'w' => 2),
        ),
        'check' => array(
            array('k' => 'check_date', 'l' => '確認した日', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'check_time', 'l' => '時刻', 't' => 'time', 'req' => 1, 'ph' => '例：08:10', 'w' => 3), array('k' => 'timing', 'l' => '運転の前か後か', 't' => 'select', 'o' => array('' => '（選ぶ）', 'before' => '運転の前', 'after' => '運転を終えたあと'), 'req' => 1, 'w' => 3),
            array('k' => 'driver_id', 'l' => '運転者', 't' => 'driver', 'req' => 1, 'w' => 3), array('k' => 'vehicle_id', 'l' => '車両', 't' => 'vehicle', 'w' => 3), array('k' => 'plate_other', 'l' => '台帳に無い車の登録番号（レンタカーなど）', 'w' => 3),
            array('k' => 'checker', 'l' => '確認した人（安全運転管理者など）', 'req' => 1, 'w' => 3), array('k' => 'method', 'l' => '確認の方法', 't' => 'select', 'o' => array('' => '（選ぶ）') + sy_methods(), 'req' => 1, 'w' => 3), array('k' => 'method_note', 'l' => '方法の中身（対面でないとき）', 'ph' => '例：ビデオ通話で顔色と測定値を確認', 'w' => 3),
            array('k' => 'detector_used', 'l' => 'アルコール検知器を使った', 't' => 'check', 'w' => 3), array('k' => 'detector_id', 'l' => '使った検知器', 't' => 'detector', 'w' => 3), array('k' => 'value', 'l' => '検知器の表示（数値など）', 'ph' => '例：0.00 mg/L', 'w' => 3),
            array('k' => 'result', 'l' => '酒気帯びの有無', 't' => 'select', 'o' => array('' => '（選ぶ）', 'none' => 'なし', 'yes' => 'あり'), 'req' => 1, 'w' => 3), array('k' => 'instruction', 'l' => '指示事項', 'ph' => '例：運転させず、交替の運転者を手配', 'w' => 3), array('k' => 'note', 'l' => 'その他必要な事項', 'w' => 3),
        ),
        'work' => array(
            array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => array('' => '（選ぶ）') + sy_work_kinds(), 'req' => 1, 'w' => 3), array('k' => 'done_on', 'l' => '実施した日', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'odometer', 'l' => '走行距離（km）', 'w' => 3),
            array('k' => 'new_shaken_until', 'l' => '新しい車検証の満了する日（車検のとき）', 't' => 'date', 'w' => 2, 'help' => '入れると車両の「車検証の有効期間の満了する日」も直します。満了日の2か月前から満了日までに受けた継続検査は、新しい有効期間が満了日の翌日から始まります（道路運送車両法施行規則 第44条）'),
            array('k' => 'next_tenken', 'l' => '次の定期点検の日（決めてあれば）', 't' => 'date', 'w' => 2),
            array('k' => 'note', 'l' => '中身（点検整備記録簿の要点・交換した部品など）', 't' => 'textarea', 'w' => 1),
        ),
    );
    return $S[$t];
}

/* ================= データの置き場 ================= */
function sy_sandbox(): string
{
    static $id = null;
    if ($id !== null) return $id;
    $id = '';
    if (!SY_DEMO) return $id;
    $c = (string)($_COOKIE['sy_d'] ?? '');
    if (preg_match('/^[a-f0-9]{16}$/', $c) && is_dir(SY_DATA_DIR . '/demo/' . $c)) $id = $c;
    elseif (preg_match('/bot|crawl|spider|slurp|preview|fetch|curl|python|http|monitor/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot'))) return $id = '0000000000000000';
    else $id = bin2hex(random_bytes(8));
    if ($id !== $c && PHP_SAPI !== 'cli') setcookie('sy_d', $id, array('expires' => time() + 86400 * 2, 'path' => rtrim(str_replace('\\', '/', dirname(sy_self())), '/') . '/', 'secure' => sy_https(), 'httponly' => true, 'samesite' => 'Lax'));
    return $id;
}
function sy_dir(): string
{
    $d = SY_DATA_DIR . (SY_DEMO ? '/demo/' . sy_sandbox() : '');
    if (!is_dir($d)) {
        mkdir($d, 0700, true);
        if (SY_DEMO) sy_demo_sweep();
    }
    if (!is_file(SY_DATA_DIR . '/.htaccess')) @file_put_contents(SY_DATA_DIR . '/.htaccess', "Require all denied\n");
    return $d;
}
function sy_rmtree(string $d): void
{
    foreach (glob($d . '/{,.}[!.,!..]*', GLOB_BRACE) ?: array() as $f) is_dir($f) ? sy_rmtree($f) : @unlink($f);
    @rmdir($d);
}
function sy_demo_sweep(): void { foreach (glob(SY_DATA_DIR . '/demo/*', GLOB_ONLYDIR) ?: array() as $d) if (filemtime($d) < time() - 86400 * 2) sy_rmtree($d); }
/** 欄の決まりから列を作る（足りない列は足す）。 */
function sy_ensure_table(PDO $db, string $table, array $spec, string $extra): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS ' . $table . ' (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT, updated_at TEXT' . ($extra !== '' ? ', ' . $extra : '') . ')');
    $have = array_column($db->query('PRAGMA table_info(' . $table . ')')->fetchAll(), 'name');
    foreach ($spec as $f) {
        if (in_array($f['k'], $have, true)) continue;
        $t = $f['t'] ?? 'text';
        $db->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $f['k'] . ' ' . (in_array($t, array('check', 'company', 'base', 'driver', 'vehicle', 'detector'), true) ? 'INTEGER' : "TEXT NOT NULL DEFAULT ''"));
    }
}
function sy_db(): PDO
{
    static $db = null;
    if ($db) return $db;
    $path = sy_dir() . '/ksharyo.sqlite'; $new = !is_file($path);
    $db = new PDO('sqlite:' . $path, null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));
    $db->exec('PRAGMA journal_mode=' . (SY_DEMO ? 'DELETE' : 'WAL') . '; PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON;');
    $db->exec('CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)');
    sy_ensure_table($db, 'companies', sy_spec('company'), "rec_hash TEXT NOT NULL DEFAULT ''");
    sy_ensure_table($db, 'bases', sy_spec('base'), 'company_id INTEGER NOT NULL REFERENCES companies(id) ON DELETE CASCADE');
    sy_ensure_table($db, 'vehicles', sy_spec('vehicle'), '');
    sy_ensure_table($db, 'drivers', sy_spec('driver'), '');
    sy_ensure_table($db, 'managers', sy_spec('manager'), 'company_id INTEGER NOT NULL REFERENCES companies(id) ON DELETE CASCADE');
    sy_ensure_table($db, 'detectors', sy_spec('detector'), 'company_id INTEGER NOT NULL REFERENCES companies(id) ON DELETE CASCADE');
    sy_ensure_table($db, 'checks', sy_spec('check'), "company_id INTEGER NOT NULL REFERENCES companies(id) ON DELETE CASCADE, rec_by TEXT NOT NULL DEFAULT ''");
    sy_ensure_table($db, 'works', sy_spec('work'), 'vehicle_id INTEGER NOT NULL REFERENCES vehicles(id) ON DELETE CASCADE');
    $db->exec('CREATE INDEX IF NOT EXISTS v_c ON vehicles(company_id); CREATE INDEX IF NOT EXISTS d_c ON drivers(company_id); CREATE INDEX IF NOT EXISTS k_c ON checks(company_id, check_date); CREATE INDEX IF NOT EXISTS w_v ON works(vehicle_id, done_on)');
    if ($new && SY_DEMO) sy_demo_seed($db);
    if (SY_DEMO) @touch(sy_dir());
    return $db;
}
function sy_one(string $sql, array $a = array()): ?array { $s = sy_db()->prepare($sql); $s->execute($a); return $s->fetch() ?: null; }
function sy_all(string $sql, array $a = array()): array { $s = sy_db()->prepare($sql); $s->execute($a); return $s->fetchAll(); }
function sy_exec(string $sql, array $a = array()): void { sy_db()->prepare($sql)->execute($a); }
function sy_set(string $k, ?string $v = null): string
{
    if ($v !== null) { sy_exec('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', array($k, $v)); return $v; }
    return (string)(sy_one('SELECT v FROM settings WHERE k = ?', array($k))['v'] ?? '');
}
/** 何日以内なら「近い」とみるか（設定で変えられる。法令の日数ではない）。 */
function sy_soon_defaults(): array { return array('shaken' => array(60, '車検の満了'), 'tenken' => array(30, '定期点検'), 'ins' => array(30, '任意保険の満期'), 'lease' => array(90, 'リースの満了'), 'license' => array(60, '免許証の有効期限'), 'detector' => array(30, '検知器の交換・校正')); }
function sy_soon(string $what): int { $v = (int)sy_set('soon_' . $what); return $v > 0 ? $v : sy_soon_defaults()[$what][0]; }
function sy_insert(string $table, array $v): int
{
    $v += array('created_at' => sy_now(), 'updated_at' => sy_now());
    sy_exec('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($v)) . ') VALUES (' . implode(', ', array_fill(0, count($v), '?')) . ')', array_values($v));
    return (int)sy_db()->lastInsertId();
}
function sy_update(string $table, int $id, array $v): void
{
    $v['updated_at'] = sy_now();
    sy_exec('UPDATE ' . $table . ' SET ' . implode(', ', array_map(fn($k) => $k . ' = ?', array_keys($v))) . ' WHERE id = ?', array_merge(array_values($v), array($id)));
}
function sy_get(string $table, int $id): ?array { return $id ? sy_one('SELECT * FROM ' . $table . ' WHERE id = ?', array($id)) : null; }
function sy_name(string $table, ?int $id, string $col = 'name'): string { static $c = array(); if (!$id) return ''; $k = $table . $id; if (!isset($c[$k])) $c[$k] = (string)(sy_get($table, $id)[$col] ?? ''); return $c[$k]; }
function sy_active(string $col): string { return "($col = '' OR $col > '" . sy_today() . "')"; }

/* ================= 期限と台数の目安 ================= */
function sy_level(string $date, int $soon): string { if ($date === '') return ''; $n = sy_days(sy_today(), $date); return $n < 0 ? 'over' : ($n <= $soon ? 'near' : 'ok'); }
/** 次の定期点検の目安：決めてある日、なければ前回の日に区分の間隔を足した日。分からなければ ''。 */
function sy_tenken_next(array $v): string
{
    if ($v['tenken_next'] !== '') return (string)$v['tenken_next'];
    $iv = sy_kinds()[$v['kind']]['tenken'] ?? null;
    return $iv && $v['tenken_last'] !== '' ? sy_add_months((string)$v['tenken_last'], $iv) : '';
}
/** 車検を受けたあとの次の満了日の目安：満了日の2か月前から満了日までに受けたら、満了日に有効期間を足した日（規則 第44条・民法 第143条）。それより前に受けたら受けた日から。区分の周期が無ければ ''。 */
function sy_shaken_next(array $v, string $done_on): string
{
    $m = sy_kinds()[$v['kind']]['shaken'] ?? null; $old = (string)$v['shaken_until'];
    if (!$m || $done_on === '') return '';
    if ($old !== '' && $done_on <= $old && $done_on >= sy_add_months($old, -SY_SHAKEN_EARLY_MONTHS)) return sy_add_months($old, $m);
    return sy_add_days(sy_add_months($done_on, $m), -1);
}
/** 車両の期限（車検・定期点検・任意保険・リース）。戻り値: [['what' => 'shaken', 'label' => '車検', 'date' => Y-m-d, 'lv' => over|near|ok|missing], ...] */
function sy_vehicle_dues(array $v): array
{
    $o = array();
    $o[] = array('what' => 'shaken', 'label' => '車検の満了', 'date' => (string)$v['shaken_until'], 'lv' => $v['shaken_until'] === '' ? (!empty(sy_kinds()[$v['kind']]['shaken']) ? 'missing' : '') : sy_level((string)$v['shaken_until'], sy_soon('shaken')));
    $tn = sy_tenken_next($v);
    $o[] = array('what' => 'tenken', 'label' => '定期点検', 'date' => $tn, 'lv' => $tn === '' ? (isset(sy_kinds()[$v['kind']]['tenken']) && sy_kinds()[$v['kind']]['tenken'] ? 'missing' : '') : sy_level($tn, sy_soon('tenken')));
    if ($v['ins_until'] !== '') $o[] = array('what' => 'ins', 'label' => '任意保険の満期', 'date' => (string)$v['ins_until'], 'lv' => sy_level((string)$v['ins_until'], sy_soon('ins')));
    if ($v['lease_until'] !== '') $o[] = array('what' => 'lease', 'label' => 'リースの満了', 'date' => (string)$v['lease_until'], 'lv' => sy_level((string)$v['lease_until'], sy_soon('lease')));
    return $o;
}
function sy_lv_label(string $lv): string { return array('over' => '過ぎた', 'near' => '近い', 'ok' => '先', 'missing' => '未記入')[$lv] ?? ''; }
/** 使用の本拠の台数（自動二輪は0.5台）と、安全運転管理者・副安全運転管理者が何人要るかの目安（規則 第9条の8・第9条の11）。 */
function sy_base_need(int $base_id): array
{
    $n = 0.0; $bus = 0; $cars = 0;
    foreach (sy_all('SELECT kind, capacity FROM vehicles WHERE base_id = ? AND ' . sy_active('retired_on'), array($base_id)) as $v) {
        $k = sy_kinds()[$v['kind']] ?? array('bike' => false);
        $n += $k['bike'] ? SY_BIKE_WEIGHT : 1; $cars++;
        if ((int)$v['capacity'] >= SY_MGR_BUS_CAPACITY || $v['kind'] === 'bus') $bus++;
    }
    return array('count' => $n, 'vehicles' => $cars, 'bus' => $bus, 'main' => ($bus > 0 || $n >= SY_MGR_CARS) ? 1 : 0, 'sub' => sy_sub_need($n));
}
/** 副安全運転管理者の人数：20台以上40台未満は1人、40台以上は20台ごとに1人を足す（規則 第9条の11）。 */
function sy_sub_need(float $n): int { return $n >= SY_SUB_CARS ? (int)floor($n / SY_SUB_CARS) : 0; }
/** 本拠ごとの安全運転管理者の状態。 */
function sy_base_status(array $b): array
{
    $need = sy_base_need((int)$b['id']);
    $ms = sy_all('SELECT * FROM managers WHERE base_id = ? AND ' . sy_active('dismissed_on'), array((int)$b['id']));
    $main = count(array_filter($ms, fn($m) => $m['role'] === 'main')); $sub = count(array_filter($ms, fn($m) => $m['role'] === 'sub'));
    $why = array();
    if ($need['main'] > $main) $why[] = '安全運転管理者が選ばれていない（' . ($need['bus'] ? '乗車定員11人以上の車がある' : '台数 ' . sy_fmt_n($need['count']) . '台') . '）';
    if ($need['sub'] > $sub) $why[] = '副安全運転管理者が ' . $need['sub'] . '人要る目安に ' . $sub . '人（台数 ' . sy_fmt_n($need['count']) . '台）';
    return array('need' => $need, 'main' => $main, 'sub' => $sub, 'why' => $why);
}
function sy_fmt_n(float $n): string { return rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.'); }
/** 選任・解任の届出の期限（その日から15日以内：法 第74条の3第5項）。届けていないものだけ。 */
function sy_notify_dues(?int $company = null): array
{
    $o = array();
    foreach (sy_all('SELECT * FROM managers' . ($company ? ' WHERE company_id = ' . (int)$company : '') . ' ORDER BY appointed_on') as $m) {
        if ($m['notified_on'] === '' && $m['appointed_on'] !== '') $o[] = array('m' => $m, 'what' => '選任の届出', 'due' => sy_add_days((string)$m['appointed_on'], SY_NOTIFY_DAYS));
        if ($m['dismissed_on'] !== '' && $m['dismiss_notified_on'] === '') $o[] = array('m' => $m, 'what' => '解任の届出', 'due' => sy_add_days((string)$m['dismissed_on'], SY_NOTIFY_DAYS));
    }
    foreach ($o as &$x) $x['lv'] = sy_level($x['due'], SY_NOTIFY_DAYS); unset($x);
    return $o;
}
/** 期限の一覧（車両・運転者・検知器・届出・本拠）。$all=false なら過ぎた・近い・未記入だけ。 */
function sy_dues(?int $company = null, bool $all = false): array
{
    $cw = $company ? ' AND company_id = ' . (int)$company : '';
    $out = array('vehicles' => array(), 'drivers' => array(), 'detectors' => array(), 'notify' => array(), 'bases' => array());
    foreach (sy_all('SELECT * FROM vehicles WHERE ' . sy_active('retired_on') . $cw . ' ORDER BY company_id, plate') as $v)
        foreach (sy_vehicle_dues($v) as $d) if ($all || in_array($d['lv'], array('over', 'near', 'missing'), true)) $out['vehicles'][] = $d + array('v' => $v);
    foreach (sy_all('SELECT * FROM drivers WHERE ' . sy_active('left_on') . $cw . ' ORDER BY company_id, name') as $d) {
        $lv = $d['license_until'] === '' ? 'missing' : sy_level((string)$d['license_until'], sy_soon('license'));
        if ($all || $lv !== 'ok') $out['drivers'][] = array('d' => $d, 'date' => (string)$d['license_until'], 'lv' => $lv);
    }
    foreach (sy_all('SELECT * FROM detectors WHERE ' . sy_active('retired_on') . $cw . ' ORDER BY company_id, name') as $k) {
        $lv = $k['replace_on'] === '' ? 'missing' : sy_level((string)$k['replace_on'], sy_soon('detector'));
        if ($all || $lv !== 'ok') $out['detectors'][] = array('k' => $k, 'date' => (string)$k['replace_on'], 'lv' => $lv);
    }
    foreach (sy_notify_dues($company) as $x) $out['notify'][] = $x;
    foreach (sy_all('SELECT * FROM bases WHERE 1' . $cw . ' ORDER BY company_id, id') as $b) { $s = sy_base_status($b); if ($all || $s['why']) $out['bases'][] = array('b' => $b, 's' => $s); }
    usort($out['vehicles'], fn($a, $b) => strcmp($a['date'] ?: '0000', $b['date'] ?: '0000'));
    return $out;
}
function sy_due_count(array $d, string $lv): int { $n = 0; foreach (array('vehicles', 'drivers', 'detectors', 'notify') as $k) foreach ($d[$k] as $x) if ($x['lv'] === $lv) $n++; return $n; }
/**
 * アルコールチェックの記録の点検（期間）。
 *   unpaired … 運転の前の記録はあるが、同じ日に同じ運転者の運転を終えたあとの記録が無い（今日の分と、酒気帯び「あり」で運転させなかった日は数えない）
 *   nodetector … 令和5年12月1日以後の記録で、検知器を使った印が無い
 *   positive … 酒気帯び「あり」
 */
function sy_check_issues(int $company, string $from, string $to): array
{
    $rows = sy_all('SELECT * FROM checks WHERE company_id = ? AND check_date >= ? AND check_date <= ? ORDER BY check_date, check_time', array($company, $from, $to));
    $by = array(); foreach ($rows as $r) $by[$r['check_date'] . '|' . $r['driver_id']][$r['timing']][] = $r;
    $un = array(); foreach ($by as $k => $x) if (!empty($x['before']) && empty($x['after']) && substr($k, 0, 10) < sy_today() && array_filter($x['before'], fn($r) => $r['result'] !== 'yes')) $un[] = $x['before'][0];   // 「あり」で運転させなかった日は数えない
    return array('rows' => $rows, 'unpaired' => $un,
        'nodetector' => array_values(array_filter($rows, fn($r) => !(int)$r['detector_used'] && $r['check_date'] >= SY_ALC_DETECTOR_FROM)),
        'positive' => array_values(array_filter($rows, fn($r) => $r['result'] === 'yes')));
}
/** 保存の目安：確認の日から1年（規則 第9条の10第7号）。この日を過ぎた記録は保存の期間が過ぎている。 */
function sy_check_keep(string $date): string { return sy_add_months($date, SY_ALC_KEEP_YEARS * 12); }

/* ================= 画面の共通部品 ================= */
function sy_head(string $title): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin');
    $robots = !SY_DEMO;   // 社内に置く前提なので、デモ以外は検索に出さない
    if ($robots) header('X-Robots-Tag: noindex');
    $c = h(SY_BRAND_COLOR);
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
       . ($robots ? '<meta name="robots" content="noindex">' : '') . '<meta name="color-scheme" content="light only"><meta name="theme-color" content="' . $c . '"><title>' . h($title) . '</title><style>'
       . ':root{--b:' . $c . ';--bd:#164a84;--ink:#16202b;--mut:#5a6676;--line:#dbe3ec;--paper:#f4f7fb;--soft:#e4edf8}'
       . '*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}'
       . 'body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.7;-webkit-text-size-adjust:100%}'
       . 'img{max-width:100%}.wrap{max-width:1140px;margin:0 auto;padding:14px}a{color:var(--bd)}'
       . 'header.top{background:#fff;border-bottom:3px solid var(--b)}header.top .wrap{display:flex;align-items:center;gap:10px;padding:9px 14px;flex-wrap:wrap}'
       . 'a.brand{display:flex;align-items:center;gap:8px;color:var(--ink);text-decoration:none;font-weight:900;font-size:16.5px;min-width:0}a.brand img{width:32px;height:36px;object-fit:contain;flex:0 0 auto}a.brand small{display:block;font-size:11px;font-weight:400;color:var(--mut);line-height:1.2}'
       . 'nav.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-left:auto;align-items:center}nav.tabs a{font-size:13px;padding:5px 11px;border:1px solid var(--line);border-radius:99px;text-decoration:none;color:var(--mut);background:#fff;white-space:nowrap}nav.tabs a.on{border-color:var(--b);color:var(--bd);font-weight:800}'
       . '.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px;margin:12px 0;min-width:0}'
       . 'h1{font-size:21px;margin:2px 0 8px;line-height:1.4;word-break:break-word}h2{font-size:16.5px;margin:0 0 8px}h3{font-size:15px;margin:12px 0 6px}p{margin:0 0 8px}.mut{color:var(--mut);font-size:13.5px}'
       . '.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;background:var(--b);color:#fff;border:0;border-radius:12px;padding:11px 18px;font-size:15px;font-weight:800;cursor:pointer;text-decoration:none;font-family:inherit;-webkit-appearance:none}'
       . '.btn.ghost{background:#fff;color:var(--bd);border:2px solid var(--b)}.btn.gray{background:#fff;color:var(--mut);border:2px solid #c9d3de}.btn.sm{font-size:13px;padding:6px 12px;border-radius:9px}.btn.big{font-size:18px;padding:15px 22px;width:100%}'
       . '.lv{display:inline-block;border-radius:7px;padding:1px 9px;font-size:12.5px;font-weight:900;white-space:nowrap}.lv.over,.lv.ng,.lv.yes{background:#fdeaea;color:#a11d1d;border:1px solid #eab6b6}.lv.near,.lv.missing,.lv.q{background:#fff4d6;color:#7a5200;border:1px solid #ecd08a}.lv.ok,.lv.none{background:#e4f0fb;color:#164a84;border:1px solid #a9c8e8}.lv.gray{background:#eef0f2;color:#4b5563;border:1px solid #d1d5db}'
       . 'input[type=text],input[type=password],input[type=search],select,textarea{width:100%;font-size:16px;font-family:inherit;border:2px solid var(--line);border-radius:11px;padding:9px 12px;background:#fff;color:var(--ink)}textarea{min-height:80px;line-height:1.7}'
       . 'label.f{display:block;font-size:13px;font-weight:800;margin:10px 0 4px}label.c{display:inline-flex;gap:6px;align-items:flex-start;margin:10px 12px 2px 0;font-size:14.5px;font-weight:700}label.c input{margin-top:6px}.req{color:#b42318}'
       . '.fg{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:0 12px}.fg>*{min-width:0}.w1{grid-column:span 6}.w2{grid-column:span 3}.w3{grid-column:span 2}'
       . '.grid2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px}.grid2>*{min-width:0}.grid4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.grid4>*{min-width:0}'
       . '.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%}table{border-collapse:collapse;width:100%;font-size:13.5px}th,td{border-bottom:1px solid var(--line);padding:7px 9px;text-align:left;vertical-align:top;word-break:break-word}th{background:#eaf1f8;white-space:nowrap;font-size:12.5px}td.n,th.n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}td.d{white-space:nowrap}'
       . 'dl.meta{display:grid;grid-template-columns:max-content minmax(0,1fr);gap:3px 14px;margin:0;font-size:13.5px}dl.meta dt{color:var(--mut)}dl.meta dd{margin:0;word-break:break-word}'
       . '.stat{background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 14px;min-width:0;display:block}.stat b{display:block;font-size:24px;line-height:1.2}.stat span{font-size:12.5px;color:var(--mut)}a.stat{text-decoration:none;color:var(--ink)}.stat b.ng{color:#a11d1d}'
       . '.note{background:#fff8e6;border:1px solid #e9c46a;color:#5e4500;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.info{background:#edf4fb;border:1px solid #b8d0ea;color:#123a63;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}'
       . '.demo{background:#fff8e6;border:1px solid #e3b440;color:#6b4d00;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.err{background:#fdeaea;border:1px solid #eab6b6;color:#8a2f2f;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}.ok-msg{background:#e4f0fb;border:1px solid #9dbfe3;color:#164a84;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}'
       . '.bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.bar select{width:auto;max-width:100%}.bar input[type=search]{max-width:280px}li{overflow-wrap:anywhere}ul.chk{margin:4px 0;padding-left:18px}'
       . '.choice{display:flex;gap:8px;flex-wrap:wrap}.choice label{flex:1 1 120px;border:2px solid var(--line);border-radius:12px;padding:12px;font-size:16px;font-weight:800;text-align:center;cursor:pointer;background:#fff}.choice input{margin-right:6px}.choice label:has(input:checked){border-color:var(--b);background:var(--soft)}'
       . '[hidden]{display:none!important}footer{text-align:center;font-size:12px;color:var(--mut);padding:14px 0 calc(26px + env(safe-area-inset-bottom))}footer a{color:var(--mut)}'
       . '@media(max-width:760px){.grid2{grid-template-columns:minmax(0,1fr)}.grid4{grid-template-columns:repeat(2,minmax(0,1fr))}.w2,.w3{grid-column:span 6}nav.tabs{margin-left:0;width:100%}.scroll-x>table{min-width:680px}}'
       . '@media print{header.top,.noprint,footer,.demo{display:none!important}body{background:#fff;font-size:10.5pt}.card{border:0;padding:0;margin:0 0 10px}.wrap{max-width:none;padding:0}th{background:#eee!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}.scroll-x{overflow:visible}}'
       . '</style></head><body>';
}
function sy_top(string $on = ''): void
{
    $tabs = sy_is_admin()
        ? array('' => 'ホーム', 'companies' => '取引先', 'vehicles' => '車両', 'drivers' => '運転者', 'checks' => 'アルコールチェック', 'due' => '期限の一覧', 'report' => '月次の報告', 'rec' => 'スマホで記録')
        : array('rec' => '記録する', 'rec_list' => 'この月の記録');
    $co = sy_co_user();
    echo '<header class="top"><div class="wrap"><a class="brand" href="' . h(sy_u(sy_is_admin() ? '' : 'rec')) . '"><img src="ksharyo-mascot.png" width="32" height="36" alt="Kurage"><span>' . SY_NAME . '<small>' . h($co ? $co['name'] . '（' . SY_ORG_NAME . ' が管理）' : SY_ORG_NAME) . '</small></span></a>';
    if ($on !== 'login') { echo '<nav class="tabs">'; foreach ($tabs as $p => $t) echo '<a class="' . ($p === $on ? 'on' : '') . '" href="' . h(sy_u($p)) . '">' . h($t) . '</a>'; echo '</nav>'; }
    echo '</div></header><div class="wrap">';
    if (SY_DEMO) echo '<div class="demo">これはデモです。入っているのは架空の整備工場と取引先3社の見本のデータで、あなた専用です（ほかの人には見えません）。2日たつと消えます。車検の記録を足したり、スマホの画面でアルコールチェックを記録したり、月次の報告を印刷したりして試せます。</div>';
}
function sy_foot(): void
{
    echo '<p class="mut noprint" style="margin-top:16px">期限・台数・保存期間の表示は、入れた記録と条文で確かめた日数・台数から出した<b>目安</b>です。安全運転管理者の選任やアルコールチェックの義務を負うのは車の使用者（取引先の会社）で、最終判断も使用者が行います。条文の出どころは <a href="' . h(sy_u('rules')) . '">決まりと出どころ</a> に載せています。</p>';
    echo '</div><footer>' . SY_NAME . '　<a href="' . h(sy_u('rules')) . '">決まりと出どころ</a>';
    if (sy_is_admin()) echo '　<a href="' . h(sy_u('settings')) . '">設定</a>';
    if (!SY_DEMO && sy_in()) echo '　<a href="' . h(sy_u('logout')) . '">ログアウト</a>';
    if (SY_DEMO) echo '<p style="margin:6px 0">これはデモです。<a href="./#ref=ksharyo-demo-foot">製品の説明を見る</a></p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script>';
    echo '</footer></body></html>';
}
function sy_csrf(): string { if (empty($_SESSION['sy_csrf'])) $_SESSION['sy_csrf'] = bin2hex(random_bytes(16)); return '<input type="hidden" name="csrf" value="' . h($_SESSION['sy_csrf']) . '">'; }
function sy_csrf_ok(): bool { return isset($_SESSION['sy_csrf'], $_POST['csrf']) && hash_equals((string)$_SESSION['sy_csrf'], (string)$_POST['csrf']); }
// ログインの印は、置いたフォルダと合言葉から作る（同じホストに複数置いても混ざらない・合言葉を変えると入り直し）
function sy_fp(): string { return hash('sha256', __DIR__ . "\0" . (string)SY_PASS); }
// 取引先の担当者の印は、置いたフォルダ・会社の番号・その会社の合言葉のハッシュから作る（合言葉を変えるか消すと入り直し）
function sy_co_fp(array $c): string { return hash('sha256', __DIR__ . "\0co\0" . (int)$c['id'] . "\0" . (string)$c['rec_hash']); }
function sy_is_admin(): bool { return SY_DEMO || (SY_PASS !== '' && isset($_SESSION['sy_in']) && hash_equals(sy_fp(), (string)$_SESSION['sy_in'])); }
/** 取引先の担当者として入っているなら、その会社。毎回、台帳の合言葉と突き合わせる。 */
function sy_co_user(): ?array
{
    static $c = false;
    if ($c !== false) return $c;
    $c = null;
    if (sy_is_admin() || empty($_SESSION['sy_co']) || !is_array($_SESSION['sy_co'])) return $c;
    $x = sy_get('companies', (int)($_SESSION['sy_co'][0] ?? 0));
    if ($x && $x['rec_hash'] !== '' && hash_equals(sy_co_fp($x), (string)($_SESSION['sy_co'][1] ?? ''))) $c = $x;
    return $c;
}
function sy_in(): bool { return sy_is_admin() || sy_co_user() !== null; }
function sy_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function sy_go(string $url): void { header('Location: ' . $url); }
function sy_404(string $why = '見つかりません'): void { http_response_code(404); sy_head($why . '｜' . SY_NAME); sy_top(''); echo '<div class="card"><h1>' . h($why) . '</h1><a class="btn" href="' . h(sy_u()) . '">はじめの画面へ</a></div>'; sy_foot(); }
function sy_msgs(string $msg, string $err): string { return ($msg !== '' ? '<div class="ok-msg">' . h($msg) . '</div>' : '') . ($err !== '' ? '<div class="err">' . h($err) . '</div>' : ''); }
function sy_tag(string $cls, string $text): string { return '<span class="lv ' . h($cls) . '">' . h($text) . '</span>'; }
/** 期限の日付と残りの日数。 */
function sy_lv(string $lv, string $date): string
{
    if ($lv === 'missing') return sy_tag('missing', '未記入');
    if ($date === '') return '<span class="mut">—</span>';
    $n = sy_days(sy_today(), $date);
    return '<b>' . h($date) . '</b> ' . ($n < 0 ? sy_tag('over', (-$n) . '日過ぎた') : sy_tag($lv === 'near' ? 'near' : 'ok', 'あと' . $n . '日'));
}
function sy_company_opts(int $sel, bool $all = true): string
{
    $o = $all ? '<option value="0">取引先（すべて）</option>' : '';
    foreach (sy_all('SELECT id, name FROM companies ORDER BY name') as $c) $o .= '<option value="' . (int)$c['id'] . '"' . ($sel === (int)$c['id'] ? ' selected' : '') . '>' . h($c['name']) . '</option>';
    return $o;
}

/* ----- 欄を描く・読む ----- */
/** $co は取引先の番号（本拠・運転者・車両・検知器の選ぶ欄を、その会社の分に絞る）。 */
function sy_fields(array $spec, array $v, int $co = 0): string
{
    $o = '<div class="fg">';
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text'; $val = (string)($v[$k] ?? ''); $w = 'w' . ($f['w'] ?? 2);
        $lab = h($f['l']) . (!empty($f['req']) ? ' <span class="req">*</span>' : '');
        if ($t === 'check') { $o .= '<div class="' . $w . '"><label class="c"><input type="checkbox" id="f_' . h($k) . '" name="' . h($k) . '" value="1"' . ((int)$val ? ' checked' : '') . '> <span>' . $lab . '</span></label>' . (!empty($f['help']) ? '<p class="mut" style="margin:0 0 0 24px">' . h($f['help']) . '</p>' : '') . '</div>'; continue; }
        $o .= '<div class="' . $w . '"><label class="f" for="f_' . h($k) . '">' . $lab . '</label>';
        if ($t === 'select' || isset(sy_ref_tables()[$t])) {
            $opts = $f['o'] ?? array();
            if (isset(sy_ref_tables()[$t])) $opts = array('' => '（選ぶ）') + sy_ref_opts($t, $co, (int)$val);
            $o .= '<select id="f_' . h($k) . '" name="' . h($k) . '">'; foreach ($opts as $ok => $ot) $o .= '<option value="' . h($ok) . '"' . ((string)$ok === $val ? ' selected' : '') . '>' . h($ot) . '</option>'; $o .= '</select>';
        } elseif ($t === 'textarea') $o .= '<textarea id="f_' . h($k) . '" name="' . h($k) . '">' . h($val) . '</textarea>';
        else $o .= '<input type="text" id="f_' . h($k) . '" name="' . h($k) . '" value="' . h($val) . '"' . (!empty($f['ph']) ? ' placeholder="' . h($f['ph']) . '"' : ($t === 'date' ? ' placeholder="2026-04-01"' : '')) . ($t === 'date' || $t === 'time' ? ' autocomplete="off"' : '') . '>';
        if (!empty($f['help'])) $o .= '<p class="mut" style="margin:2px 0 0">' . h($f['help']) . '</p>';
        $o .= '</div>';
    }
    return $o . '</div>';
}
function sy_ref_tables(): array { return array('company' => 'companies', 'base' => 'bases', 'driver' => 'drivers', 'vehicle' => 'vehicles', 'detector' => 'detectors'); }
/** 選ぶ欄の中身。やめた人・使わなくなった車は、いま選ばれているもの以外は出さない。 */
function sy_ref_opts(string $t, int $co, int $cur): array
{
    $o = array();
    if ($t === 'company') { foreach (sy_all('SELECT id, name FROM companies ORDER BY name') as $x) $o[(string)$x['id']] = $x['name']; return $o; }
    $w = $co ? ' WHERE company_id = ' . $co : ' WHERE 1';
    $sql = array('base' => 'SELECT id, name, company_id FROM bases' . $w . ' ORDER BY id',
        'driver' => 'SELECT id, name, company_id FROM drivers' . $w . ' AND (' . sy_active('left_on') . ' OR id = ' . $cur . ') ORDER BY name',
        'vehicle' => "SELECT id, plate || CASE WHEN model <> '' THEN '（' || model || '）' ELSE '' END name, company_id FROM vehicles" . $w . ' AND (' . sy_active('retired_on') . ' OR id = ' . $cur . ') ORDER BY plate',
        'detector' => "SELECT id, name || CASE WHEN serial <> '' THEN '・' || serial ELSE '' END name, company_id FROM detectors" . $w . ' AND (' . sy_active('retired_on') . ' OR id = ' . $cur . ') ORDER BY id')[$t];
    foreach (sy_all($sql) as $x) $o[(string)$x['id']] = ($co ? '' : sy_name('companies', (int)$x['company_id']) . '：') . $x['name'];
    return $o;
}
/** 送られた値を欄の決まりで読む。日付は Y-m-d、時刻は H:i に揃える。戻り値は [値, エラー]。 */
function sy_read(array $spec, array $src): array
{
    $v = array(); $err = '';
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text';
        if ($t === 'check') { $v[$k] = !empty($src[$k]) ? 1 : 0; continue; }
        $raw = trim((string)($src[$k] ?? ''));
        if (isset(sy_ref_tables()[$t])) { $v[$k] = (int)$raw ?: null; if (!empty($f['req']) && !$v[$k] && !$err) $err = $f['l'] . 'を選んでください。'; continue; }
        if ($t === 'date' && $raw !== '') { $d = sy_date($raw); if ($d === '' && !$err) $err = $f['l'] . 'は 2026-04-01 のように入れてください。'; $raw = $d ?: $raw; }
        if ($t === 'time' && $raw !== '') { $d = sy_time($raw); if ($d === '' && !$err) $err = $f['l'] . 'は 08:10 のように入れてください。'; $raw = $d ?: $raw; }
        if ($t === 'select' && !array_key_exists($raw, $f['o'])) $raw = '';
        if (!empty($f['req']) && $raw === '' && !$err) $err = $f['l'] . ($t === 'select' ? 'を選んでください。' : 'を入れてください。');
        $v[$k] = mb_substr($raw, 0, $t === 'textarea' ? 4000 : 300);
    }
    return array($v, $err);
}
/** 参照している行が、その会社のものか（よその会社の運転者・車両を選べないように）。 */
function sy_owned(string $table, ?int $id, int $co): bool { return !$id || (int)(sy_get($table, $id)['company_id'] ?? 0) === $co; }
function sy_check_refs(array $v, int $co): string
{
    foreach (array('base_id' => 'bases', 'driver_id' => 'drivers', 'vehicle_id' => 'vehicles', 'detector_id' => 'detectors') as $k => $t)
        if (array_key_exists($k, $v) && !sy_owned($t, $v[$k] ?? null, $co)) return 'ほかの取引先の' . array('bases' => '使用の本拠', 'drivers' => '運転者', 'vehicles' => '車両', 'detectors' => '検知器')[$t] . 'は選べません。';
    return '';
}

/* ================= 入口 ================= */
if (PHP_SAPI !== 'cli' || getenv('SY_WEB_TEST')) {
    session_name('ksharyo_' . substr(hash('sha256', __DIR__), 0, 12)); session_start();
    $p = (string)($_GET['p'] ?? '');
    if (($_GET['api'] ?? '') === 'mcp') { sy_api_mcp(); exit; }
    if ($p === 'logout') { $_SESSION = array(); session_regenerate_id(true); sy_go(sy_u()); exit; }
    if ($p === 'login' || !sy_in()) { sy_page_login(); exit; }
    $id = (int)($_GET['id'] ?? 0);
    if (!sy_is_admin()) {   // 取引先の担当者は、自分の会社の記録の画面だけ
        if ($p === 'rec_list') sy_page_rec_list(); elseif ($p === 'rules') sy_page_rules(); else sy_page_rec();
        exit;
    }
    switch ($p) {
        case 'settings': sy_page_settings(); break;
        case 'rules': sy_page_rules(); break;
        case 'companies': sy_page_companies(); break;
        case 'company': sy_page_company($id); break;
        case 'company_edit': sy_page_company_edit($id); break;
        case 'base_edit': sy_page_sub_edit('base', $id); break;
        case 'manager_edit': sy_page_sub_edit('manager', $id); break;
        case 'detector_edit': sy_page_sub_edit('detector', $id); break;
        case 'vehicles': sy_page_vehicles(); break;
        case 'vehicle': sy_page_vehicle($id); break;
        case 'vehicle_edit': sy_page_vehicle_edit($id); break;
        case 'work_edit': sy_page_work_edit($id); break;
        case 'drivers': sy_page_drivers(); break;
        case 'driver_edit': sy_page_driver_edit($id); break;
        case 'checks': sy_page_checks(); break;
        case 'check_edit': sy_page_check_edit($id); break;
        case 'rec': sy_page_rec(); break;
        case 'rec_list': sy_page_checks(); break;
        case 'due': sy_page_due(); break;
        case 'report': sy_page_report(); break;
        case 'print': sy_page_print(); break;
        case 'csv': sy_page_csv(); break;
        default: sy_page_home();
    }
}

/* ================= 画面 ================= */
function sy_page_login(): void
{
    $err = '';
    if (sy_post()) {
        $pass = (string)($_POST['pass'] ?? '');
        if (SY_PASS !== '' && hash_equals((string)SY_PASS, $pass)) { session_regenerate_id(true); $_SESSION = array('sy_in' => sy_fp()); sy_go(sy_u()); return; }
        if ($pass !== '') foreach (sy_all("SELECT * FROM companies WHERE rec_hash <> ''") as $c) if (password_verify($pass, (string)$c['rec_hash'])) { session_regenerate_id(true); $_SESSION = array('sy_co' => array((int)$c['id'], sy_co_fp($c))); sy_go(sy_u('rec')); return; }
        $err = SY_PASS === '' && !sy_one("SELECT id FROM companies WHERE rec_hash <> '' LIMIT 1") ? '合言葉（SY_PASS）が設定されていません。ksharyo_config.php に書いてください。' : '合言葉が違います。';
        usleep(600000);
    }
    sy_head('ログイン｜' . SY_NAME); sy_top('login');
    echo '<div class="card" style="max-width:440px;margin:30px auto"><h1>ログイン</h1>' . ($err ? '<div class="err">' . h($err) . '</div>' : '')
       . '<form method="post"><label class="f">合言葉</label><input type="password" name="pass" autocomplete="current-password" autofocus><p style="margin-top:12px"><button class="btn">入る</button></p></form>'
       . '<p class="mut">整備工場の人は整備工場の合言葉で、取引先の安全運転管理者は会社ごとの合言葉で入ります。取引先の合言葉では、その会社のアルコールチェックの記録の画面だけが開きます。</p></div>';
    sy_foot();
}

function sy_page_home(): void
{
    $d = sy_dues(); $today = sy_today();
    $cs = sy_all('SELECT * FROM companies ORDER BY name');
    sy_head('ホーム｜' . SY_NAME); sy_top('');
    echo '<div class="card"><h1>取引先の社用車の台帳</h1><p class="mut">取引先の会社ごとに、車両の車検・定期点検・任意保険・リース、運転者の免許の有効期限、安全運転管理者の選任と届出、アルコール検知器、酒気帯びの確認の記録をまとめ、期限の近いものを一覧にします。</p>';
    if (!$cs) echo '<div class="note">はじめに「取引先」で会社を足し、使用の本拠（本社・営業所）、車両、運転者の順に入れてください。取引先に合言葉を決めると、その会社の安全運転管理者がスマホでアルコールチェックを記録できます。</div>';
    $st = fn(string $href, int $n, string $label, bool $bad = true) => '<a class="stat" href="' . h($href) . '"><b' . ($n && $bad ? ' class="ng"' : '') . '>' . $n . '</b><span>' . $label . '</span></a>';
    $cnt = fn(string $k, string $what) => count(array_filter($d['vehicles'], fn($x) => $x['what'] === $what && in_array($x['lv'], array('over', 'near'), true)));
    $todayn = (int)sy_one('SELECT COUNT(*) n FROM checks WHERE check_date = ?', array($today))['n'];
    $un = 0; $nod = 0; $pos = 0; foreach ($cs as $c) { $i = sy_check_issues((int)$c['id'], sy_add_days($today, -31), $today); $un += count($i['unpaired']); $nod += count($i['nodetector']); $pos += count($i['positive']); }
    echo '<div class="grid4" style="margin-top:8px">'
       . $st(sy_u('due') . '#vehicles', $cnt('v', 'shaken'), '車検の満了が過ぎた・' . sy_soon('shaken') . '日以内')
       . $st(sy_u('due') . '#vehicles', $cnt('v', 'tenken'), '定期点検の目安が過ぎた・' . sy_soon('tenken') . '日以内')
       . $st(sy_u('due') . '#vehicles', $cnt('v', 'ins') + $cnt('v', 'lease'), '任意保険の満期・リースの満了が近い')
       . $st(sy_u('due') . '#drivers', count(array_filter($d['drivers'], fn($x) => $x['lv'] !== 'missing')), '免許証の有効期限が過ぎた・' . sy_soon('license') . '日以内')
       . $st(sy_u('due') . '#bases', count($d['bases']), '安全運転管理者が足りない目安の本拠')
       . $st(sy_u('due') . '#notify', count(array_filter($d['notify'], fn($x) => $x['lv'] !== 'ok')), '選任・解任の届出がまだ（15日の期限が過ぎた・近い）')
       . $st(sy_u('due') . '#detectors', count(array_filter($d['detectors'], fn($x) => $x['lv'] !== 'missing')), '検知器の交換・校正の目安が過ぎた・近い')
       . $st(sy_u('checks'), $un + $nod + $pos, '直近31日のアルコールチェックで確かめたい記録')
       . '</div><p class="mut" style="margin-top:8px">今日のアルコールチェックの記録 ' . $todayn . '件。</p></div>';
    if ($cs) {
        echo '<div class="card"><h2>取引先</h2><div class="scroll-x"><table><tr><th>取引先</th><th class="n">車両</th><th class="n">運転者</th><th>期限（過ぎた・近い）</th><th>安全運転管理者</th><th class="n">今月の記録</th></tr>';
        foreach ($cs as $c) {
            $cd = sy_dues((int)$c['id']); $over = sy_due_count($cd, 'over'); $near = sy_due_count($cd, 'near');
            echo '<tr><td><a href="' . h(sy_u('company', array('id' => $c['id']))) . '"><b>' . h($c['name']) . '</b></a></td><td class="n">' . (int)sy_one('SELECT COUNT(*) n FROM vehicles WHERE company_id = ? AND ' . sy_active('retired_on'), array((int)$c['id']))['n'] . '</td><td class="n">' . (int)sy_one('SELECT COUNT(*) n FROM drivers WHERE company_id = ? AND ' . sy_active('left_on'), array((int)$c['id']))['n'] . '</td><td>' . ($over ? sy_tag('over', '過ぎた ' . $over) . ' ' : '') . ($near ? sy_tag('near', '近い ' . $near) : '') . (!$over && !$near ? sy_tag('ok', 'なし') : '') . '</td><td>' . ($cd['bases'] ? sy_tag('ng', '足りない目安') : sy_tag('ok', '目安どおり')) . '</td><td class="n">' . (int)sy_one('SELECT COUNT(*) n FROM checks WHERE company_id = ? AND check_date >= ?', array((int)$c['id'], substr($today, 0, 7) . '-01'))['n'] . '</td></tr>';
        }
        echo '</table></div></div>';
    }
    if ($d['vehicles']) {
        echo '<div class="card"><div class="bar"><h2 style="margin:0">近い期限（車両）</h2><span style="flex:1"></span><a class="btn gray sm" href="' . h(sy_u('due')) . '">期限の一覧</a></div><div class="scroll-x" style="margin-top:8px"><table><tr><th>取引先</th><th>車両</th><th>期限</th><th>日付</th></tr>';
        foreach (array_slice(array_values(array_filter($d['vehicles'], fn($x) => $x['lv'] !== 'missing')), 0, 12) as $x) echo '<tr><td>' . h(sy_name('companies', (int)$x['v']['company_id'])) . '</td><td><a href="' . h(sy_u('vehicle', array('id' => $x['v']['id']))) . '">' . h($x['v']['plate']) . '</a></td><td>' . h($x['label']) . '</td><td class="d">' . sy_lv($x['lv'], $x['date']) . '</td></tr>';
        echo '</table></div></div>';
    }
    sy_foot();
}

function sy_page_settings(): void
{
    $msg = '';
    if (sy_post() && sy_csrf_ok()) { foreach (array_keys(sy_soon_defaults()) as $k) { $n = (int)($_POST['soon_' . $k] ?? 0); if ($n > 0 && $n < 400) sy_set('soon_' . $k, (string)$n); } $msg = '保存しました。'; }
    sy_head('設定｜' . SY_NAME); sy_top('');
    echo '<div class="card" style="max-width:720px"><h1>設定</h1>' . sy_msgs($msg, '') . '<form method="post">' . sy_csrf() . '<p class="mut">何日前から「近い」とみるかを決めます。法令の日数ではなく、案内や手配にかかる時間から決める値です。</p>';
    foreach (sy_soon_defaults() as $k => [$def, $label]) echo '<label class="f">' . h($label) . 'が「近い」とみる日数（初めは ' . $def . '日）</label><input type="text" name="soon_' . h($k) . '" value="' . sy_soon($k) . '" inputmode="numeric">';
    echo '<p style="margin-top:12px"><button class="btn">保存</button></p></form>'
       . '<h2 style="margin-top:18px">整備工場の名前・合言葉・AI の窓口</h2><p class="mut">ksharyo_config.php に書きます（SY_ORG_NAME・SY_PASS・SY_API_TOKEN）。取引先の合言葉は、取引先の画面の「直す・合言葉」で決めます。</p></div>';
    sy_foot();
}

function sy_page_rules(): void
{
    sy_head('決まりと出どころ｜' . SY_NAME); sy_top('');
    echo '<div class="card"><h1>決まりと出どころ</h1><p class="mut">e-Gov 法令API で条文を確かめ、短くしたものです。目安で、最終判断は車の使用者が行います。条文は e-Gov 法令検索で、運用は使用の本拠を管轄する警察署・運輸支局で確かめてください。</p>';
    echo '<h2>安全運転管理者</h2><div class="scroll-x"><table><tr><th>こと</th><th>決まり（短くしたもの）</th><th>根拠</th></tr>'
       . '<tr><td>選ぶ</td><td>乗車定員' . SY_MGR_BUS_CAPACITY . '人以上の自動車は1台、その他の自動車は' . SY_MGR_CARS . '台以上を使う「使用の本拠」ごとに、安全運転管理者を選ぶ。大型自動二輪車・普通自動二輪車は1台を' . SY_BIKE_WEIGHT . '台として数える。自動車運送事業者（緑ナンバーの事業）などは対象から除かれる</td><td>道路交通法 第74条の3第1項・規則 第9条の8</td></tr>'
       . '<tr><td>副安全運転管理者</td><td>' . SY_SUB_CARS . '台以上の本拠は副安全運転管理者も選ぶ。20台以上40台未満は1人、40台以上は20台ごとに1人を足す（40台で2人、60台で3人）</td><td>道路交通法 第74条の3第4項・規則 第9条の8第2項・第9条の11</td></tr>'
       . '<tr><td>要件</td><td>安全運転管理者は20歳以上（副安全運転管理者を置くときは30歳以上）、運転の管理の実務の経験2年以上など。副安全運転管理者は20歳以上、実務の経験1年以上か運転の経験3年以上など</td><td>規則 第9条の9</td></tr>'
       . '<tr><td>届出</td><td>選んだ日から' . SY_NOTIFY_DAYS . '日以内に、使用の本拠の位置を管轄する公安委員会に届け出る。解任したときも同じ</td><td>道路交通法 第74条の3第5項</td></tr>'
       . '<tr><td>講習</td><td>公安委員会から講習の通知を受けたら、安全運転管理者等に受けさせる</td><td>道路交通法 第74条の3第9項・第108条の2第1項第1号</td></tr>'
       . '</table></div>';
    echo '<h2 style="margin-top:14px">酒気帯びの確認（アルコールチェック）</h2><div class="scroll-x"><table><tr><th>こと</th><th>決まり（短くしたもの）</th><th>根拠</th></tr>'
       . '<tr><td>確認</td><td>運転しようとする運転者と、運転を終えた運転者に、酒気帯びの有無を目視等で確かめるほか、アルコール検知器（国家公安委員会が定めるもの）を使って確かめる</td><td>規則 第9条の10第6号</td></tr>'
       . '<tr><td>記録と保存</td><td>確認の内容を記録し、その記録を' . SY_ALC_KEEP_YEARS . '年間保存する。アルコール検知器を常に有効に保つ</td><td>規則 第9条の10第7号</td></tr>'
       . '<tr><td>始まった日</td><td>目視等による確認と記録の保存は ' . h(sy_wareki(SY_ALC_VISUAL_FROM)) . 'から。アルコール検知器による確認と常に有効に保つことは ' . h(sy_wareki(SY_ALC_DETECTOR_FROM)) . 'から</td><td>令和3年内閣府令第68号・令和5年内閣府令第62号の附則、警察庁「安全運転管理者の業務の拡充等」</td></tr>'
       . '<tr><td>記録する事項</td><td>' . h(implode('・', sy_record_items())) . '。様式は決まっていない</td><td>警察庁の通達（神奈川県警察などが公表）</td></tr>'
       . '<tr><td>対面でないとき</td><td>対面が原則。直行直帰などで難しいときは、これに準ずる方法（携帯型の検知器を持たせ、カメラ・モニターで顔色や声の調子と結果を確かめる、電話・業務無線で対話して結果を報告させる など）</td><td>同上</td></tr>'
       . '</table></div>';
    echo '<h2 style="margin-top:14px">車検（自動車検査証の有効期間）と定期点検</h2><div class="scroll-x"><table><tr><th>区分（この台帳の）</th><th class="n">車検</th><th class="n">初めての車検証</th><th class="n">定期点検</th><th>根拠</th></tr>';
    foreach (sy_kinds() as $k) echo '<tr><td>' . h($k['name']) . '</td><td class="n">' . ($k['shaken'] ? ($k['shaken'] / 12) . '年' : '—') . '</td><td class="n">' . ($k['first'] ? ($k['first'] / 12) . '年' : '—') . '</td><td class="n">' . ($k['tenken'] ? $k['tenken'] . 'か月ごと' : '—') . '</td><td>' . h($k['basis']) . '</td></tr>';
    echo '</table></div><p class="mut">車検証の有効期間の満了する日の' . SY_SHAKEN_EARLY_MONTHS . 'か月前から満了する日までに継続検査を受けると、新しい有効期間は満了する日の翌日から始まります（道路運送車両法施行規則 第44条第1項）。年や月で決めた期間は暦で数えます（民法 第143条）。この台帳は車検証に書かれた満了日を正とし、区分の年数は次の満了日の目安を出すときだけ使います。日常点検は、走行距離や運行の状態から判断した適切な時期に行います。定期点検が3か月・6か月ごとの車（事業用自動車、車両総重量8トン以上・乗車定員11人以上の自家用車、自家用の貨物車（普通・小型）など）は、1日1回、運行の前に行います（道路運送車両法 第47条の2）。</p>';
    echo '<h2 style="margin-top:14px">確かめていないこと（未確認）</h2><ul class="mut">'
       . '<li>都道府県公安委員会ごとの届出の書式と、電子申請の扱い。届出先の警察署の案内で確かめてください。</li>'
       . '<li>この台帳の区分に当てはまらない車（幼児の送迎・レンタカー・特種用途・大型特殊など）の車検と点検の周期。「その他」にして、車検証と点検整備記録簿のとおりに入れてください。</li>'
       . '<li>運転者の免許の有効期間の決まり（年齢や違反の有無で違う）。免許証に書かれた日を入れてください。</li>'
       . '<li>アルコール検知器の使用期限・校正の周期は、機種ごとの取扱説明書によります。</li>'
       . '</ul>';
    echo '<h2 style="margin-top:14px">確かめた法令と版</h2><ul class="mut">';
    foreach (sy_laws() as $k => $l) echo '<li><a href="' . h(sy_law_url($k)) . '" target="_blank" rel="noopener">' . h($l['name']) . '</a>（' . h($l['ver']) . '）</li>';
    echo '</ul></div>';
    sy_foot();
}

/* ----- 取引先 ----- */
function sy_page_companies(): void
{
    $cs = sy_all('SELECT * FROM companies ORDER BY name');
    sy_head('取引先｜' . SY_NAME); sy_top('companies');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">取引先</h1><span style="flex:1"></span><a class="btn sm" href="' . h(sy_u('company_edit')) . '">＋ 取引先を足す</a></div><p class="mut" style="margin-top:6px">社用車を預かっている会社です。安全運転管理者の選任やアルコールチェックの義務を負うのは、車の使用者であるこの会社です。</p>';
    echo '<div class="scroll-x"><table><tr><th>取引先</th><th>担当者</th><th class="n">使用の本拠</th><th class="n">車両</th><th class="n">運転者</th><th>記録の合言葉</th></tr>';
    foreach ($cs as $c) echo '<tr><td><a href="' . h(sy_u('company', array('id' => $c['id']))) . '"><b>' . h($c['name']) . '</b></a><br><span class="mut">' . h($c['address']) . '</span></td><td>' . h($c['contact']) . '<br><span class="mut">' . h($c['tel']) . '</span></td><td class="n">' . (int)sy_one('SELECT COUNT(*) n FROM bases WHERE company_id = ?', array((int)$c['id']))['n'] . '</td><td class="n">' . (int)sy_one('SELECT COUNT(*) n FROM vehicles WHERE company_id = ? AND ' . sy_active('retired_on'), array((int)$c['id']))['n'] . '</td><td class="n">' . (int)sy_one('SELECT COUNT(*) n FROM drivers WHERE company_id = ? AND ' . sy_active('left_on'), array((int)$c['id']))['n'] . '</td><td>' . ($c['rec_hash'] !== '' ? sy_tag('ok', '決めてある') : sy_tag('gray', 'まだ')) . '</td></tr>';
    echo '</table></div>' . (!$cs ? '<p class="mut">取引先がまだありません。</p>' : '') . '</div>';
    sy_foot();
}
function sy_page_company_edit(int $id): void
{
    $c = sy_get('companies', $id); if ($id && !$c) { sy_404(); return; }
    $err = ''; $v = $c ?: array();
    if (sy_post()) {
        [$v, $err] = sy_read(sy_spec('company'), $_POST);
        $rp = (string)($_POST['rec_pass'] ?? '');
        if (!sy_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $c) {
            if (sy_one('SELECT id FROM checks WHERE company_id = ? LIMIT 1', array($id))) $err = 'アルコールチェックの記録があるので消せません（記録は1年間保存します）。';
            else { foreach (array('vehicles', 'drivers') as $t) sy_exec('DELETE FROM ' . $t . ' WHERE company_id = ?', array($id)); sy_exec('DELETE FROM companies WHERE id = ?', array($id)); sy_go(sy_u('companies')); return; }
        }
        if (!$err && $rp !== '' && mb_strlen($rp) < 8) $err = '記録の合言葉は8文字以上にしてください。';
        if (!$err && $rp !== '' && SY_PASS !== '' && hash_equals((string)SY_PASS, $rp)) $err = '記録の合言葉は、整備工場の合言葉と違うものにしてください。';
        if (!$err && $rp !== '') foreach (sy_all("SELECT id, rec_hash FROM companies WHERE rec_hash <> '' AND id <> ?", array($id)) as $o) if (password_verify($rp, (string)$o['rec_hash'])) { $err = 'ほかの取引先と同じ合言葉は使えません。'; break; }
        if (!$err) {
            if ($rp !== '') $v['rec_hash'] = password_hash($rp, PASSWORD_DEFAULT);
            if (!empty($_POST['rec_clear'])) $v['rec_hash'] = '';
            if ($c) sy_update('companies', $id, $v); else $id = sy_insert('companies', $v);
            sy_go(sy_u('company', array('id' => $id))); return;
        }
    }
    sy_head(($c ? '取引先を直す' : '取引先を足す') . '｜' . SY_NAME); sy_top('companies');
    echo '<div class="card"><h1>' . ($c ? '取引先を直す' : '取引先を足す') . '</h1>' . sy_msgs('', $err) . '<form method="post">' . sy_csrf() . sy_fields(sy_spec('company'), $v)
       . '<h2 style="margin-top:16px">記録の合言葉（取引先の安全運転管理者がスマホで入るとき）</h2><p class="mut">この合言葉で入ると、この会社のアルコールチェックを記録する画面と、この月の記録だけが開きます。車両や他社の情報は見えません。' . ($c && $c['rec_hash'] !== '' ? '<b>いまは決めてあります。</b>変えるときだけ入れてください（変えると、入っている人は入り直しになります）。' : 'いまは決めてありません。') . '</p>'
       . '<input type="password" name="rec_pass" autocomplete="new-password" placeholder="8文字以上">' . ($c && $c['rec_hash'] !== '' ? '<label class="c"><input type="checkbox" name="rec_clear" value="1"> <span>記録の合言葉をなくす（取引先は入れなくなる）</span></label>' : '')
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h($c ? sy_u('company', array('id' => $id)) : sy_u('companies')) . '">戻る</a>'
       . ($c ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この取引先と、車両・運転者・本拠・管理者・検知器の記録を消します。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    sy_foot();
}
function sy_page_company(int $id): void
{
    $c = sy_get('companies', $id); if (!$c) { sy_404(); return; }
    $ym = substr(sy_today(), 0, 7);
    sy_head($c['name'] . '｜' . SY_NAME); sy_top('companies');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(sy_u('companies')) . '">← 取引先</a></p><div class="card"><div class="bar"><h1 style="margin:0">' . h($c['name']) . '</h1><span style="flex:1"></span><a class="btn gray sm" href="' . h(sy_u('company_edit', array('id' => $id))) . '">直す・合言葉</a><a class="btn sm" href="' . h(sy_u('report', array('co' => $id, 'm' => $ym))) . '">月次の報告</a></div>'
       . '<dl class="meta" style="margin-top:8px"><dt>所在地</dt><dd>' . h($c['address']) . '</dd><dt>担当者</dt><dd>' . h($c['contact'] . ' ' . $c['tel'] . ' ' . $c['email']) . '</dd><dt>預かっている業務</dt><dd>' . h($c['contract']) . '</dd><dt>記録の合言葉</dt><dd>' . ($c['rec_hash'] !== '' ? '決めてある（取引先がスマホで記録できる）' : 'まだ') . '</dd>' . ($c['note'] ? '<dt>メモ</dt><dd>' . h($c['note']) . '</dd>' : '') . '</dl></div>';
    // 使用の本拠と安全運転管理者
    echo '<div class="card"><div class="bar"><h2 style="margin:0">使用の本拠と安全運転管理者</h2><span style="flex:1"></span><a class="btn sm" href="' . h(sy_u('base_edit', array('co' => $id))) . '">＋ 本拠を足す</a><a class="btn gray sm" href="' . h(sy_u('manager_edit', array('co' => $id))) . '">＋ 管理者を足す</a></div>';
    $bs = sy_all('SELECT * FROM bases WHERE company_id = ? ORDER BY id', array($id));
    if (!$bs) echo '<p class="mut" style="margin-top:8px">本拠がまだありません。安全運転管理者は「使用の本拠」（車を使う本社・営業所など）ごとに選びます（道路交通法 第74条の3第1項）。</p>';
    foreach ($bs as $b) {
        $s = sy_base_status($b);
        echo '<h3>' . h($b['name']) . ' <a class="mut" href="' . h(sy_u('base_edit', array('id' => $b['id']))) . '">直す</a></h3><p class="mut">' . h($b['address']) . ($b['police'] ? '・届出先 ' . h($b['police']) : '') . '　台数 ' . sy_fmt_n($s['need']['count']) . '台（車両 ' . $s['need']['vehicles'] . '）・要る目安：安全運転管理者 ' . $s['need']['main'] . '人・副 ' . $s['need']['sub'] . '人</p>';
        foreach ($s['why'] as $w) echo '<div class="err">' . h($w) . '</div>';
        $ms = sy_all('SELECT * FROM managers WHERE base_id = ? ORDER BY dismissed_on <> \'\', role, appointed_on', array((int)$b['id']));
        if ($ms) {
            echo '<div class="scroll-x"><table><tr><th>役目</th><th>氏名</th><th>選任した日</th><th>届出</th><th>講習</th><th>解任</th></tr>';
            foreach ($ms as $m) {
                $nd = sy_add_days((string)$m['appointed_on'], SY_NOTIFY_DAYS);
                echo '<tr><td>' . ($m['role'] === 'main' ? '安全運転管理者' : '副安全運転管理者') . '</td><td><a href="' . h(sy_u('manager_edit', array('id' => $m['id']))) . '">' . h($m['name']) . '</a></td><td class="d">' . h($m['appointed_on']) . '</td><td class="d">' . ($m['notified_on'] !== '' ? sy_tag('ok', '届けた ' . $m['notified_on']) : sy_tag(sy_level($nd, SY_NOTIFY_DAYS) === 'over' ? 'over' : 'near', 'まだ（' . $nd . 'まで）')) . '</td><td class="d">' . h($m['course_on']) . '</td><td class="d">' . ($m['dismissed_on'] !== '' ? h($m['dismissed_on']) . ($m['dismiss_notified_on'] !== '' ? '<br>' . sy_tag('ok', '届けた') : '<br>' . sy_tag('near', '届出まだ')) : '') . '</td></tr>';
            }
            echo '</table></div>';
        }
    }
    echo '</div>';
    // 車両
    $vs = sy_all('SELECT * FROM vehicles WHERE company_id = ? ORDER BY retired_on <> \'\', plate', array($id));
    echo '<div class="card"><div class="bar"><h2 style="margin:0">車両</h2><span style="flex:1"></span><a class="btn sm" href="' . h(sy_u('vehicle_edit', array('co' => $id))) . '">＋ 車両を足す</a><a class="btn gray sm" target="_blank" href="' . h(sy_u('print', array('f' => 'vehicles', 'co' => $id))) . '">車両の一覧を印刷</a><a class="btn gray sm" href="' . h(sy_u('csv', array('t' => 'vehicles', 'co' => $id))) . '">CSV</a></div>' . sy_vehicle_table($vs, false) . '</div>';
    // 運転者
    $ds = sy_all('SELECT * FROM drivers WHERE company_id = ? ORDER BY left_on <> \'\', name', array($id));
    echo '<div class="card"><div class="bar"><h2 style="margin:0">運転者</h2><span style="flex:1"></span><a class="btn sm" href="' . h(sy_u('driver_edit', array('co' => $id))) . '">＋ 運転者を足す</a></div>' . sy_driver_table($ds, false) . '</div>';
    // 検知器
    $ks = sy_all('SELECT * FROM detectors WHERE company_id = ? ORDER BY retired_on <> \'\', id', array($id));
    echo '<div class="card"><div class="bar"><h2 style="margin:0">アルコール検知器</h2><span style="flex:1"></span><a class="btn sm" href="' . h(sy_u('detector_edit', array('co' => $id))) . '">＋ 検知器を足す</a></div>';
    if ($ks) {
        echo '<div class="scroll-x" style="margin-top:8px"><table><tr><th>検知器</th><th>本拠</th><th>交換・校正の目安</th><th>最後に確かめた日</th></tr>';
        foreach ($ks as $k) { $lv = $k['replace_on'] === '' ? 'missing' : sy_level((string)$k['replace_on'], sy_soon('detector')); echo '<tr><td><a href="' . h(sy_u('detector_edit', array('id' => $k['id']))) . '">' . h($k['name']) . '</a><br><span class="mut">' . h($k['serial']) . '</span>' . ($k['retired_on'] !== '' ? ' ' . sy_tag('gray', '使うのをやめた') : '') . '</td><td>' . h(sy_name('bases', (int)$k['base_id'])) . '</td><td class="d">' . ($k['retired_on'] === '' ? sy_lv($lv, (string)$k['replace_on']) : '') . '</td><td class="d">' . h($k['checked_on']) . '</td></tr>'; }
        echo '</table></div>';
    } else echo '<p class="mut" style="margin-top:8px">検知器がまだありません。</p>';
    echo '</div>';
    $n = (int)sy_one('SELECT COUNT(*) n FROM checks WHERE company_id = ? AND check_date >= ?', array($id, $ym . '-01'))['n'];
    echo '<div class="card"><h2>アルコールチェックの記録</h2><p>今月 ' . $n . '件　<a href="' . h(sy_u('checks', array('co' => $id, 'm' => $ym))) . '">一覧で見る</a>　<a href="' . h(sy_u('rec', array('co' => $id))) . '">記録する</a></p></div>';
    sy_foot();
}
/** 本拠・安全運転管理者・検知器の足す・直す（どれも取引先にぶら下がる）。 */
function sy_page_sub_edit(string $what, int $id): void
{
    $T = array('base' => array('bases', '使用の本拠'), 'manager' => array('managers', '安全運転管理者'), 'detector' => array('detectors', 'アルコール検知器'))[$what];
    $row = sy_get($T[0], $id); if ($id && !$row) { sy_404(); return; }
    $co = $row ? (int)$row['company_id'] : (int)($_GET['co'] ?? 0); $c = sy_get('companies', $co); if (!$c) { sy_404(); return; }
    $err = ''; $v = $row ?: ($what === 'manager' ? array('appointed_on' => sy_today()) : array());
    if (sy_post()) {
        [$v, $err] = sy_read(sy_spec($what), $_POST);
        if (!sy_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $row) {
            if ($what === 'base') { foreach (array('vehicles', 'drivers', 'detectors') as $t) sy_exec('UPDATE ' . $t . ' SET base_id = NULL WHERE base_id = ?', array($id)); sy_exec('DELETE FROM managers WHERE base_id = ?', array($id)); }
            if ($what === 'detector') sy_exec('UPDATE checks SET detector_id = NULL WHERE detector_id = ?', array($id));
            sy_exec('DELETE FROM ' . $T[0] . ' WHERE id = ?', array($id)); sy_go(sy_u('company', array('id' => $co))); return;
        }
        if (!$err) $err = sy_check_refs($v, $co);
        if (!$err && $what === 'manager' && $v['dismissed_on'] !== '' && $v['dismissed_on'] < $v['appointed_on']) $err = '解任した日が選任した日より前になっています。';
        if (!$err) { if ($row) sy_update($T[0], $id, $v); else sy_insert($T[0], $v + array('company_id' => $co)); sy_go(sy_u('company', array('id' => $co))); return; }
    }
    $title = ($row ? $T[1] . 'を直す' : $T[1] . 'を足す');
    sy_head($title . '｜' . SY_NAME); sy_top('companies');
    $help = array('base' => '車を使う本社・営業所・工場など。安全運転管理者は本拠ごとに選び、台数も本拠ごとに数えます（道路交通法 第74条の3第1項・規則 第9条の8）。',
        'manager' => '選任した日から15日以内に、本拠の位置を管轄する公安委員会（窓口は警察署）に届け出ます。解任したときも同じです（道路交通法 第74条の3第5項）。届出をした日を入れておくと、期限の一覧から消えます。',
        'detector' => 'アルコール検知器は常に有効に保ちます（規則 第9条の10第7号）。取扱説明書の使用期限・回数から交換や校正の目安の日を決めて入れておくと、近づいたら一覧に出ます。')[$what];
    echo '<div class="card"><h1>' . h($title) . '</h1><p class="mut">' . h($c['name']) . '</p><div class="info">' . h($help) . '</div>' . sy_msgs('', $err) . '<form method="post">' . sy_csrf() . sy_fields(sy_spec($what), $v, $co)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(sy_u('company', array('id' => $co))) . '">戻る</a>'
       . ($row ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'消しますか？' . ($what === 'manager' ? '（やめた管理者は消さずに解任した日を入れると、記録が残ります）' : '') . '\')">消す</button>' : '') . '</p></form></div>';
    sy_foot();
}

/* ----- 車両 ----- */
function sy_vehicle_table(array $vs, bool $showCo): string
{
    if (!$vs) return '<p class="mut" style="margin-top:8px">車両がまだありません。</p>';
    $o = '<div class="scroll-x" style="margin-top:8px"><table><tr>' . ($showCo ? '<th>取引先</th>' : '') . '<th>登録番号</th><th>区分・車名</th><th>車検の満了</th><th>次の定期点検</th><th>任意保険・リース</th></tr>';
    foreach ($vs as $v) {
        $d = array(); foreach (sy_vehicle_dues($v) as $x) $d[$x['what']] = $x;
        $ret = $v['retired_on'] !== '' && $v['retired_on'] <= sy_today();
        $o .= '<tr>' . ($showCo ? '<td>' . h(sy_name('companies', (int)$v['company_id'])) . '</td>' : '') . '<td class="d"><a href="' . h(sy_u('vehicle', array('id' => $v['id']))) . '"><b>' . h($v['plate']) . '</b></a><br><span class="mut">' . h(sy_name('bases', (int)$v['base_id'])) . '</span>' . ($ret ? ' ' . sy_tag('gray', '使っていない') : '') . '</td><td>' . h(sy_kind_name((string)$v['kind'])) . '<br><span class="mut">' . h($v['model']) . '</span></td>'
            . '<td class="d">' . ($ret ? '' : sy_lv($d['shaken']['lv'], $d['shaken']['date'])) . '</td><td class="d">' . ($ret ? '' : sy_lv($d['tenken']['lv'], $d['tenken']['date'])) . '</td><td class="d">' . ($ret ? '' : (isset($d['ins']) ? '保険 ' . sy_lv($d['ins']['lv'], $d['ins']['date']) : '<span class="mut">保険 —</span>') . (isset($d['lease']) ? '<br>リース ' . sy_lv($d['lease']['lv'], $d['lease']['date']) : '')) . '</td></tr>';
    }
    return $o . '</table></div>';
}
function sy_page_vehicles(): void
{
    $co = (int)($_GET['co'] ?? 0); $q = trim((string)($_GET['q'] ?? '')); $all = !empty($_GET['all']);
    $sql = 'SELECT * FROM vehicles WHERE 1'; $a = array();
    if ($co) { $sql .= ' AND company_id = ?'; $a[] = $co; }
    if (!$all) $sql .= ' AND ' . sy_active('retired_on');
    if ($q !== '') { $sql .= ' AND (plate LIKE ? OR model LIKE ? OR user_name LIKE ? OR note LIKE ?)'; $l = '%' . $q . '%'; array_push($a, $l, $l, $l, $l); }
    $vs = sy_all($sql . ' ORDER BY company_id, plate', $a);
    sy_head('車両｜' . SY_NAME); sy_top('vehicles');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">車両</h1><span style="flex:1"></span><a class="btn sm" href="' . h(sy_u('vehicle_edit', array('co' => $co))) . '">＋ 車両を足す</a><a class="btn gray sm" target="_blank" href="' . h(sy_u('print', array('f' => 'vehicles', 'co' => $co))) . '">印刷</a><a class="btn gray sm" href="' . h(sy_u('csv', array('t' => 'vehicles', 'co' => $co))) . '">CSV</a></div>'
       . '<form class="bar noprint" style="margin-top:10px" method="get"><input type="hidden" name="p" value="vehicles"><select name="co">' . sy_company_opts($co) . '</select><input type="search" name="q" value="' . h($q) . '" placeholder="登録番号・車名・使う人"><label class="c" style="margin:0"><input type="checkbox" name="all" value="1"' . ($all ? ' checked' : '') . '> <span>使っていない車も</span></label><button class="btn gray sm">絞る</button></form>'
       . '<p class="mut" style="margin-top:6px">' . count($vs) . '台</p>' . sy_vehicle_table($vs, true) . '</div>';
    sy_foot();
}
function sy_page_vehicle(int $id): void
{
    $v = sy_get('vehicles', $id); if (!$v) { sy_404(); return; }
    $k = sy_kinds()[$v['kind']] ?? null;
    sy_head($v['plate'] . '｜' . SY_NAME); sy_top('vehicles');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(sy_u('company', array('id' => $v['company_id']))) . '">← ' . h(sy_name('companies', (int)$v['company_id'])) . '</a></p><div class="card"><div class="bar"><h1 style="margin:0">' . h($v['plate']) . '</h1><span style="flex:1"></span><a class="btn sm" href="' . h(sy_u('work_edit', array('vehicle' => $id))) . '">＋ 車検・点検・整備を記録</a><a class="btn gray sm" href="' . h(sy_u('vehicle_edit', array('id' => $id))) . '">直す</a></div>'
       . '<dl class="meta" style="margin-top:8px"><dt>取引先</dt><dd>' . h(sy_name('companies', (int)$v['company_id'])) . '・' . h(sy_name('bases', (int)$v['base_id'])) . '</dd><dt>区分</dt><dd>' . h(sy_kind_name((string)$v['kind'])) . ($k && $k['shaken'] ? '（車検 ' . ($k['shaken'] / 12) . '年ごと・定期点検 ' . $k['tenken'] . 'か月ごと）' : '') . '</dd><dt>車名・型式</dt><dd>' . h($v['model']) . '</dd><dt>乗車定員</dt><dd>' . h($v['capacity']) . '</dd><dt>初度登録</dt><dd>' . h($v['first_reg']) . '</dd><dt>使う部署・人</dt><dd>' . h($v['user_name']) . '</dd><dt>走行距離</dt><dd>' . h($v['odometer']) . '</dd>';
    foreach (sy_vehicle_dues($v) as $d) echo '<dt>' . h($d['label']) . '</dt><dd>' . sy_lv($d['lv'], $d['date']) . ($d['what'] === 'tenken' && $v['tenken_next'] === '' && $d['date'] !== '' ? ' <span class="mut">（前回 ' . h($v['tenken_last']) . ' に間隔を足した目安）</span>' : '') . '</dd>';
    echo '<dt>任意保険</dt><dd>' . h($v['ins_company'] . ' ' . $v['ins_no']) . '</dd><dt>リース</dt><dd>' . h($v['lease_company']) . '</dd>' . ($v['retired_on'] ? '<dt>使わなくなった日</dt><dd>' . h($v['retired_on']) . '</dd>' : '') . ($v['note'] ? '<dt>メモ</dt><dd>' . h($v['note']) . '</dd>' : '') . '</dl></div>';
    $ws = sy_all('SELECT * FROM works WHERE vehicle_id = ? ORDER BY done_on DESC, id DESC', array($id));
    echo '<div class="card"><h2>車検・点検・整備の記録</h2>';
    if ($ws) { echo '<div class="scroll-x"><table><tr><th>実施した日</th><th>種類</th><th class="n">走行距離</th><th>中身</th></tr>'; foreach ($ws as $w) echo '<tr><td class="d"><a href="' . h(sy_u('work_edit', array('id' => $w['id']))) . '">' . h($w['done_on']) . '</a></td><td>' . h(sy_work_kinds()[$w['kind']] ?? '') . ($w['new_shaken_until'] !== '' ? '<br><span class="mut">新しい満了日 ' . h($w['new_shaken_until']) . '</span>' : '') . '</td><td class="n">' . h($w['odometer']) . '</td><td>' . nl2br(h($w['note'])) . '</td></tr>'; echo '</table></div>'; }
    else echo '<p class="mut">記録はまだありません。点検整備記録簿の写しは紙のまま保管し、ここには実施した日と要点を入れます。</p>';
    echo '</div>';
    $n = (int)sy_one('SELECT COUNT(*) n FROM checks WHERE vehicle_id = ?', array($id))['n'];
    echo '<div class="card"><h2>この車のアルコールチェックの記録</h2><p>' . $n . '件</p></div>';
    sy_foot();
}
function sy_page_vehicle_edit(int $id): void
{
    $row = sy_get('vehicles', $id); if ($id && !$row) { sy_404(); return; }
    $err = ''; $v = $row ?: array('company_id' => (int)($_GET['co'] ?? 0) ?: null);
    if (sy_post()) {
        [$v, $err] = sy_read(sy_spec('vehicle'), $_POST);
        if (!sy_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $row) {
            if (sy_one('SELECT id FROM checks WHERE vehicle_id = ? LIMIT 1', array($id))) $err = 'アルコールチェックの記録に使われているので消せません。使わなくなった車は「使わなくなった日」を入れてください。';
            else { sy_exec('DELETE FROM vehicles WHERE id = ?', array($id)); sy_go(sy_u('company', array('id' => $row['company_id']))); return; }
        }
        if (!$err && !sy_get('companies', (int)$v['company_id'])) $err = '取引先を選んでください。';
        if (!$err) $err = sy_check_refs($v, (int)$v['company_id']);
        if (!$err && $v['capacity'] !== '' && !ctype_digit(mb_convert_kana($v['capacity'], 'n'))) $err = '乗車定員は数で入れてください。';
        if (!$err) { $v['capacity'] = mb_convert_kana((string)$v['capacity'], 'n'); if ($row) sy_update('vehicles', $id, $v); else $id = sy_insert('vehicles', $v); sy_go(sy_u('vehicle', array('id' => $id))); return; }
    }
    $co = (int)($v['company_id'] ?? 0);
    sy_head(($row ? '車両を直す' : '車両を足す') . '｜' . SY_NAME); sy_top('vehicles');
    echo '<div class="card"><h1>' . ($row ? '車両を直す' : '車両を足す') . '</h1>' . sy_msgs('', $err)
       . '<div class="info">車検証を見て入れてください。「車検証の有効期間の満了する日」は車検証（電子車検証は記録事項）の日付です。使用の本拠を選ぶと、本拠ごとの台数（安全運転管理者が要るか）を数えます。' . (!$co ? ' 先に取引先を選んで保存すると、その会社の本拠から選べます。' : '') . '</div>'
       . '<form method="post">' . sy_csrf() . sy_fields(sy_spec('vehicle'), $v, $co)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h($row ? sy_u('vehicle', array('id' => $id)) : sy_u('vehicles')) . '">戻る</a>'
       . ($row ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この車両と点検・整備の記録を消します。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    sy_foot();
}
function sy_page_work_edit(int $id): void
{
    $w = sy_get('works', $id); if ($id && !$w) { sy_404(); return; }
    $vid = $w ? (int)$w['vehicle_id'] : (int)($_GET['vehicle'] ?? 0); $veh = sy_get('vehicles', $vid); if (!$veh) { sy_404(); return; }
    $err = ''; $v = $w ?: array('done_on' => sy_today(), 'odometer' => $veh['odometer']);
    if (sy_post()) {
        [$v, $err] = sy_read(sy_spec('work'), $_POST);
        if (!sy_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $w) { sy_exec('DELETE FROM works WHERE id = ?', array($id)); sy_go(sy_u('vehicle', array('id' => $vid))); return; }
        if (!$err && $v['kind'] === 'shaken' && $v['new_shaken_until'] !== '' && $v['new_shaken_until'] <= $v['done_on']) $err = '新しい満了日が実施した日より前になっています。';
        if (!$err) {
            if ($w) sy_update('works', $id, $v); else sy_insert('works', $v + array('vehicle_id' => $vid));
            // 車両の台帳にも写す（新しいほうの記録のときだけ）
            $up = array();
            if ($v['kind'] === 'shaken' && $v['new_shaken_until'] !== '' && $v['new_shaken_until'] > $veh['shaken_until']) $up['shaken_until'] = $v['new_shaken_until'];
            if ($v['kind'] === 'tenken' && $v['done_on'] > $veh['tenken_last']) { $up['tenken_last'] = $v['done_on']; $up['tenken_next'] = $v['next_tenken']; }
            elseif ($v['next_tenken'] !== '') $up['tenken_next'] = $v['next_tenken'];
            if ($v['odometer'] !== '') $up['odometer'] = $v['odometer'];
            if ($up) sy_update('vehicles', $vid, $up);
            sy_go(sy_u('vehicle', array('id' => $vid))); return;
        }
    }
    $guess = sy_shaken_next($veh, sy_today());
    sy_head(($w ? '記録を直す' : '車検・点検・整備を記録') . '｜' . SY_NAME); sy_top('vehicles');
    echo '<div class="card"><h1>' . ($w ? '記録を直す' : '車検・点検・整備を記録') . '</h1><p class="mut">' . h(sy_name('companies', (int)$veh['company_id'])) . '・' . h($veh['plate']) . '　いまの満了日 ' . h($veh['shaken_until'] ?: '未記入') . '</p>' . sy_msgs('', $err)
       . '<div class="info">車検のときは、新しい車検証の満了日を入れてください（車両の台帳も直ります）。' . ($guess !== '' ? '今日受けたときの目安は <b>' . h($guess) . '</b> です（区分の年数から出した目安。車検証の日付が正です）。' : '') . '定期点検のときは、実施した日が「前回の定期点検の日」になります。</div>'
       . '<form method="post">' . sy_csrf() . sy_fields(sy_spec('work'), $v)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(sy_u('vehicle', array('id' => $vid))) . '">戻る</a>'
       . ($w ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この記録を消します（車両の満了日は戻りません）。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    sy_foot();
}

/* ----- 運転者 ----- */
function sy_driver_table(array $ds, bool $showCo): string
{
    if (!$ds) return '<p class="mut" style="margin-top:8px">運転者がまだありません。</p>';
    $o = '<div class="scroll-x" style="margin-top:8px"><table><tr>' . ($showCo ? '<th>取引先</th>' : '') . '<th>氏名</th><th>本拠</th><th>免許の種類</th><th>免許証の有効期限</th><th>最後の確認の記録</th></tr>';
    foreach ($ds as $d) {
        $left = $d['left_on'] !== '' && $d['left_on'] <= sy_today();
        $lv = $d['license_until'] === '' ? 'missing' : sy_level((string)$d['license_until'], sy_soon('license'));
        $last = sy_one('SELECT check_date, check_time FROM checks WHERE driver_id = ? ORDER BY check_date DESC, check_time DESC LIMIT 1', array((int)$d['id']));
        $o .= '<tr>' . ($showCo ? '<td>' . h(sy_name('companies', (int)$d['company_id'])) . '</td>' : '') . '<td><a href="' . h(sy_u('driver_edit', array('id' => $d['id']))) . '"><b>' . h($d['name']) . '</b></a>' . ($left ? ' ' . sy_tag('gray', '運転をやめた') : '') . '</td><td>' . h(sy_name('bases', (int)$d['base_id'])) . '</td><td>' . h($d['license_kind']) . '</td><td class="d">' . ($left ? '' : sy_lv($lv, (string)$d['license_until'])) . '</td><td class="d">' . h($last ? $last['check_date'] . ' ' . $last['check_time'] : '—') . '</td></tr>';
    }
    return $o . '</table></div>';
}
function sy_page_drivers(): void
{
    $co = (int)($_GET['co'] ?? 0); $all = !empty($_GET['all']);
    $sql = 'SELECT * FROM drivers WHERE 1'; $a = array();
    if ($co) { $sql .= ' AND company_id = ?'; $a[] = $co; }
    if (!$all) $sql .= ' AND ' . sy_active('left_on');
    $ds = sy_all($sql . ' ORDER BY company_id, name', $a);
    sy_head('運転者｜' . SY_NAME); sy_top('drivers');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">運転者</h1><span style="flex:1"></span><a class="btn sm" href="' . h(sy_u('driver_edit', array('co' => $co))) . '">＋ 運転者を足す</a><a class="btn gray sm" href="' . h(sy_u('csv', array('t' => 'drivers', 'co' => $co))) . '">CSV</a></div>'
       . '<form class="bar noprint" style="margin-top:10px" method="get"><input type="hidden" name="p" value="drivers"><select name="co">' . sy_company_opts($co) . '</select><label class="c" style="margin:0"><input type="checkbox" name="all" value="1"' . ($all ? ' checked' : '') . '> <span>運転をやめた人も</span></label><button class="btn gray sm">絞る</button></form>'
       . '<p class="mut" style="margin-top:6px">' . count($ds) . '人。免許証の番号や写しはこの台帳に入れません（取引先の会社で保管）。</p>' . sy_driver_table($ds, true) . '</div>';
    sy_foot();
}
function sy_page_driver_edit(int $id): void
{
    $row = sy_get('drivers', $id); if ($id && !$row) { sy_404(); return; }
    $err = ''; $v = $row ?: array('company_id' => (int)($_GET['co'] ?? 0) ?: null);
    if (sy_post()) {
        [$v, $err] = sy_read(sy_spec('driver'), $_POST);
        if (!sy_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $row) {
            if (sy_one('SELECT id FROM checks WHERE driver_id = ? LIMIT 1', array($id))) $err = 'アルコールチェックの記録があるので消せません（記録は1年間保存します）。やめた人は「運転をやめた日」を入れてください。';
            else { sy_exec('DELETE FROM drivers WHERE id = ?', array($id)); sy_go(sy_u('company', array('id' => $row['company_id']))); return; }
        }
        if (!$err && !sy_get('companies', (int)$v['company_id'])) $err = '取引先を選んでください。';
        if (!$err) $err = sy_check_refs($v, (int)$v['company_id']);
        if (!$err) { if ($row) sy_update('drivers', $id, $v); else sy_insert('drivers', $v); sy_go(sy_u('company', array('id' => $v['company_id']))); return; }
    }
    sy_head(($row ? '運転者を直す' : '運転者を足す') . '｜' . SY_NAME); sy_top('drivers');
    echo '<div class="card"><h1>' . ($row ? '運転者を直す' : '運転者を足す') . '</h1>' . sy_msgs('', $err) . '<form method="post">' . sy_csrf() . sy_fields(sy_spec('driver'), $v, (int)($v['company_id'] ?? 0))
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(sy_u('drivers')) . '">戻る</a>'
       . ($row ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この運転者を消しますか？\')">消す</button>' : '') . '</p></form></div>';
    sy_foot();
}

/* ----- アルコールチェック ----- */
function sy_check_row(array $r, bool $link): string
{
    $veh = $r['vehicle_id'] ? sy_name('vehicles', (int)$r['vehicle_id'], 'plate') : $r['plate_other'];
    return '<tr><td class="d">' . ($link ? '<a href="' . h(sy_u('check_edit', array('id' => $r['id']))) . '">' . h($r['check_date']) . '</a>' : h($r['check_date'])) . '<br>' . h($r['check_time']) . '</td><td>' . ($r['timing'] === 'before' ? '運転の前' : '運転のあと') . '</td><td>' . h(sy_name('drivers', (int)$r['driver_id'])) . '</td><td>' . h($veh) . '</td><td>' . h($r['checker']) . '</td><td>' . h(sy_methods()[$r['method']] ?? '') . ($r['method_note'] ? '<br><span class="mut">' . h($r['method_note']) . '</span>' : '') . '</td><td>' . ((int)$r['detector_used'] ? '使った' . ($r['value'] !== '' ? '<br><span class="mut">' . h($r['value']) . '</span>' : '') : sy_tag($r['check_date'] >= SY_ALC_DETECTOR_FROM ? 'near' : 'gray', '使っていない')) . '</td><td>' . sy_tag($r['result'] === 'yes' ? 'yes' : 'none', $r['result'] === 'yes' ? 'あり' : 'なし') . '</td><td>' . h($r['instruction']) . ($r['note'] ? '<br><span class="mut">' . h($r['note']) . '</span>' : '') . '</td></tr>';
}
function sy_check_head(): string { return '<tr><th>日時</th><th>前・後</th><th>運転者</th><th>車両</th><th>確認した人</th><th>方法</th><th>検知器</th><th>酒気帯び</th><th>指示事項・その他</th></tr>'; }
function sy_issue_block(array $i, bool $link): string
{
    $o = '';
    if ($i['positive']) $o .= '<div class="err"><b>酒気帯び「あり」の記録が ' . count($i['positive']) . '件あります。</b>指示事項（運転させなかったか・交替の手配）を確かめてください。</div>';
    if ($i['unpaired']) { $o .= '<div class="note"><b>運転の前の記録はあるが、同じ日の運転のあとの記録が無い</b>（' . count($i['unpaired']) . '件）：'; foreach (array_slice($i['unpaired'], 0, 20) as $r) $o .= '<br>' . h($r['check_date'] . ' ' . sy_name('drivers', (int)$r['driver_id'])); $o .= '<br>運転を終えた運転者にも確認します（道路交通法施行規則 第9条の10第6号）。記録の漏れか、その日に運転を終えていないのかを確かめてください。</div>'; }
    if ($i['nodetector']) $o .= '<div class="note"><b>アルコール検知器を使った印が無い記録が ' . count($i['nodetector']) . '件あります。</b>' . h(sy_wareki(SY_ALC_DETECTOR_FROM)) . 'からは、検知器を使って確かめます（同 第6号）。</div>';
    return $o;
}
function sy_page_checks(): void
{
    $co = (int)($_GET['co'] ?? 0); $ym = sy_month((string)($_GET['m'] ?? ''));
    $from = $ym . '-01'; $to = sy_month_end($ym);
    sy_head('アルコールチェックの記録｜' . SY_NAME); sy_top('checks');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">アルコールチェックの記録</h1><span style="flex:1"></span><a class="btn sm" href="' . h(sy_u('rec', array('co' => $co))) . '">＋ 記録する</a>' . ($co ? '<a class="btn gray sm" target="_blank" href="' . h(sy_u('print', array('f' => 'checks', 'co' => $co, 'm' => $ym))) . '">記録簿を印刷</a>' : '') . '<a class="btn gray sm" href="' . h(sy_u('csv', array('t' => 'checks', 'co' => $co, 'm' => $ym))) . '">CSV</a></div>'
       . '<form class="bar noprint" style="margin-top:10px" method="get"><input type="hidden" name="p" value="checks"><select name="co">' . sy_company_opts($co) . '</select><input type="text" name="m" value="' . h($ym) . '" style="width:120px" placeholder="2026-12"><button class="btn gray sm">絞る</button>'
       . '<a class="btn gray sm" href="' . h(sy_u('checks', array('co' => $co, 'm' => substr(sy_add_months($from, -1), 0, 7)))) . '">前の月</a><a class="btn gray sm" href="' . h(sy_u('checks', array('co' => $co, 'm' => substr(sy_add_months($from, 1), 0, 7)))) . '">次の月</a></form>'
       . '<p class="mut" style="margin-top:6px">' . h(sy_month_label($ym)) . '。記録は確認の日から1年間保存します（道路交通法施行規則 第9条の10第7号）。この月の記録の保存の目安は ' . h(sy_check_keep($to)) . ' ごろまでです。</p>';
    $cos = $co ? array(sy_get('companies', $co)) : sy_all('SELECT * FROM companies ORDER BY name');
    foreach (array_filter($cos) as $c) {
        $i = sy_check_issues((int)$c['id'], $from, $to);
        if (!$co && !$i['rows']) continue;
        echo '<h2 style="margin-top:14px">' . h($c['name']) . '（' . count($i['rows']) . '件）</h2>' . sy_issue_block($i, true);
        if ($i['rows']) { echo '<div class="scroll-x"><table>' . sy_check_head(); foreach (array_reverse($i['rows']) as $r) echo sy_check_row($r, true); echo '</table></div>'; }
        else echo '<p class="mut">この月の記録はありません。</p>';
    }
    echo '</div>';
    sy_foot();
}
function sy_page_check_edit(int $id): void
{
    $r = sy_get('checks', $id); if (!$r) { sy_404(); return; }
    $co = (int)$r['company_id']; $err = ''; $v = $r;
    if (sy_post()) {
        [$v, $err] = sy_read(sy_spec('check'), $_POST);
        if (!sy_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete'])) { sy_exec('DELETE FROM checks WHERE id = ?', array($id)); sy_go(sy_u('checks', array('co' => $co, 'm' => substr((string)$r['check_date'], 0, 7)))); return; }
        if (!$err) $err = sy_check_refs($v, $co);
        if (!$err && $v['check_date'] > sy_today()) $err = '確認した日が先の日になっています。';
        if (!$err && $v['method'] !== 'face' && $v['method_note'] === '') $err = '対面でないときは、方法の中身を書いてください。';
        if (!$err) { sy_update('checks', $id, $v + array('note' => '')); sy_go(sy_u('checks', array('co' => $co, 'm' => substr((string)$v['check_date'], 0, 7)))); return; }
    }
    sy_head('記録を直す｜' . SY_NAME); sy_top('checks');
    echo '<div class="card"><h1>アルコールチェックの記録を直す</h1><p class="mut">' . h(sy_name('companies', $co)) . '・入れた人 ' . h($r['rec_by'] === 'company' ? '取引先' : '整備工場') . '・' . h($r['created_at']) . '</p>' . sy_msgs('', $err)
       . '<div class="note">記録は確認の内容をそのまま残すものです。直すときは、なぜ直したかを「その他必要な事項」に書いておいてください。</div><form method="post">' . sy_csrf() . sy_fields(sy_spec('check'), $v, $co)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(sy_u('checks', array('co' => $co, 'm' => substr((string)$r['check_date'], 0, 7)))) . '">戻る</a><span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この記録を消します。記録は1年間保存するものです。消しますか？\')">消す</button></p></form></div>';
    sy_foot();
}
/** スマホで記録：取引先の担当者（その会社に固定）と整備工場の人（会社を選ぶ）が使う。 */
function sy_page_rec(): void
{
    $cu = sy_co_user();
    $co = $cu ? (int)$cu['id'] : (int)($_POST['co'] ?? $_GET['co'] ?? 0);
    $c = sy_get('companies', $co);
    $err = ''; $msg = isset($_GET['ok']) ? ($_GET['ok'] === 'yes' ? '' : '記録しました。') : '';
    $v = array('check_date' => sy_today(), 'check_time' => date('H:i'), 'checker' => (string)($_SESSION['sy_checker'] ?? ''), 'method' => 'face', 'detector_used' => 1);
    if ($c && ($k = sy_one('SELECT id FROM detectors WHERE company_id = ? AND ' . sy_active('retired_on') . ' ORDER BY id LIMIT 1', array($co)))) $v['detector_id'] = $k['id'];
    if ($c && sy_post()) {
        [$v, $err] = sy_read(sy_spec('check'), $_POST);
        if (!sy_csrf_ok()) $err = '画面を開き直してから、もう一度記録してください。';
        if (!$err) $err = sy_check_refs($v, $co);
        if (!$err && !$v['vehicle_id'] && $v['plate_other'] === '') $err = '車両を選ぶか、台帳に無い車の登録番号を入れてください。';
        if (!$err && $v['check_date'] > sy_today()) $err = '確認した日が先の日になっています。';
        if (!$err && $v['method'] !== 'face' && $v['method_note'] === '') $err = '対面でないときは、方法の中身を書いてください。';
        if (!$err && (int)$v['detector_used'] && !$v['detector_id'] && sy_one('SELECT id FROM detectors WHERE company_id = ? LIMIT 1', array($co))) $err = '使った検知器を選んでください。';
        if (!$err) {
            sy_insert('checks', $v + array('company_id' => $co, 'rec_by' => $cu ? 'company' : 'admin'));
            $_SESSION['sy_checker'] = $v['checker'];
            sy_go(sy_u('rec', array('co' => $co, 'ok' => $v['result'] === 'yes' ? 'yes' : '1'))); return;
        }
    }
    sy_head('アルコールチェックを記録｜' . SY_NAME); sy_top($cu ? 'rec' : 'rec');
    echo '<div class="card" style="max-width:640px;margin:12px auto"><h1>アルコールチェックを記録</h1>';
    if (!$cu) echo '<form class="bar noprint" method="get"><input type="hidden" name="p" value="rec"><select name="co" onchange="this.form.submit()"><option value="0">取引先を選ぶ</option>' . sy_company_opts($co, false) . '</select><noscript><button class="btn gray sm">選ぶ</button></noscript></form>';
    if (($_GET['ok'] ?? '') === 'yes') echo '<div class="err"><b>酒気帯び「あり」で記録しました。</b>運転させず、指示事項のとおりに対応してください。</div>';
    echo sy_msgs($msg, $err);
    if (!$c) { echo '<p class="mut" style="margin-top:8px">取引先を選んでください。</p></div>'; sy_foot(); return; }
    $drivers = array('' => '（選ぶ）') + sy_ref_opts('driver', $co, (int)($v['driver_id'] ?? 0));
    $vehicles = array('' => '（選ぶ）') + sy_ref_opts('vehicle', $co, (int)($v['vehicle_id'] ?? 0));
    $dets = array('' => '（選ぶ）') + sy_ref_opts('detector', $co, (int)($v['detector_id'] ?? 0));
    $sel = function (string $name, array $opts, $cur) { $o = '<select name="' . $name . '" id="f_' . $name . '">'; foreach ($opts as $k => $t) $o .= '<option value="' . h($k) . '"' . ((string)$k === (string)$cur ? ' selected' : '') . '>' . h($t) . '</option>'; return $o . '</select>'; };
    $radio = function (string $name, array $opts, $cur) { $o = '<div class="choice">'; foreach ($opts as $k => $t) $o .= '<label><input type="radio" name="' . $name . '" value="' . h($k) . '"' . ((string)$k === (string)$cur ? ' checked' : '') . ' required>' . h($t) . '</label>'; return $o . '</div>'; };
    echo '<p class="mut">' . h($c['name']) . '</p><form method="post" action="' . h(sy_u('rec')) . '">' . sy_csrf() . '<input type="hidden" name="co" value="' . $co . '">'
       . '<div class="grid2"><div><label class="f">確認した日 <span class="req">*</span></label><input type="text" name="check_date" value="' . h($v['check_date']) . '" inputmode="numeric"></div><div><label class="f">時刻 <span class="req">*</span></label><input type="text" name="check_time" value="' . h($v['check_time']) . '" inputmode="numeric"></div></div>'
       . '<label class="f">運転の前か後か <span class="req">*</span></label>' . $radio('timing', array('before' => '運転の前', 'after' => '運転を終えたあと'), $v['timing'] ?? '')
       . '<label class="f" for="f_driver_id">運転者 <span class="req">*</span></label>' . $sel('driver_id', $drivers, $v['driver_id'] ?? '')
       . '<label class="f" for="f_vehicle_id">車両 <span class="req">*</span></label>' . $sel('vehicle_id', $vehicles, $v['vehicle_id'] ?? '')
       . '<details style="margin-top:6px"><summary class="mut">台帳に無い車（レンタカーなど）</summary><input type="text" name="plate_other" value="' . h($v['plate_other'] ?? '') . '" placeholder="登録番号"></details>'
       . '<label class="c"><input type="checkbox" name="detector_used" value="1"' . ((int)($v['detector_used'] ?? 0) ? ' checked' : '') . '> <span>アルコール検知器を使った</span></label>'
       . '<div class="grid2"><div><label class="f" for="f_detector_id">使った検知器</label>' . $sel('detector_id', $dets, $v['detector_id'] ?? '') . '</div><div><label class="f">検知器の表示</label><input type="text" name="value" value="' . h($v['value'] ?? '') . '" placeholder="例：0.00 mg/L"></div></div>'
       . '<label class="f">酒気帯びの有無 <span class="req">*</span></label>' . $radio('result', array('none' => 'なし', 'yes' => 'あり'), $v['result'] ?? '')
       . '<label class="f" for="f_method">確認の方法 <span class="req">*</span></label>' . $sel('method', sy_methods(), $v['method'] ?? 'face')
       . '<input type="text" name="method_note" value="' . h($v['method_note'] ?? '') . '" placeholder="対面でないとき：例 ビデオ通話で顔色と測定値を確認" style="margin-top:6px">'
       . '<label class="f">確認した人 <span class="req">*</span></label><input type="text" name="checker" value="' . h($v['checker'] ?? '') . '" placeholder="安全運転管理者などの氏名">'
       . '<label class="f">指示事項</label><input type="text" name="instruction" value="' . h($v['instruction'] ?? '') . '" placeholder="例：異常なし／運転させず交替を手配">'
       . '<label class="f">その他必要な事項</label><input type="text" name="note" value="' . h($v['note'] ?? '') . '">'
       . '<p style="margin-top:16px"><button class="btn big">記録する</button></p></form></div>';
    $rows = sy_all('SELECT * FROM checks WHERE company_id = ? AND check_date = ? ORDER BY check_time DESC, id DESC', array($co, sy_today()));
    echo '<div class="card"><h2>今日の記録（' . count($rows) . '件）</h2>';
    if ($rows) { echo '<div class="scroll-x"><table>' . sy_check_head(); foreach ($rows as $r) echo sy_check_row($r, !$cu); echo '</table></div>'; } else echo '<p class="mut">まだありません。</p>';
    echo '<p class="mut">記録した内容を直したいときは、' . ($cu ? h(SY_ORG_NAME) . 'に連絡してください（取引先の画面では記録を足すだけで、直したり消したりはできません）。' : '一覧の日付から直せます。') . '</p></div>';
    sy_foot();
}
/** 取引先の担当者が見る、その会社のこの月の記録。 */
function sy_page_rec_list(): void
{
    $cu = sy_co_user(); if (!$cu) { sy_page_checks(); return; }
    $ym = sy_month((string)($_GET['m'] ?? '')); $from = $ym . '-01'; $to = sy_month_end($ym);
    $i = sy_check_issues((int)$cu['id'], $from, $to);
    sy_head('この月の記録｜' . SY_NAME); sy_top('rec_list');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">' . h(sy_month_label($ym)) . 'のアルコールチェックの記録</h1><span style="flex:1"></span><a class="btn gray sm" href="' . h(sy_u('rec_list', array('m' => substr(sy_add_months($from, -1), 0, 7)))) . '">前の月</a><a class="btn gray sm" href="' . h(sy_u('rec_list', array('m' => substr(sy_add_months($from, 1), 0, 7)))) . '">次の月</a></div>'
       . '<p class="mut">' . count($i['rows']) . '件</p>' . sy_issue_block($i, false);
    if ($i['rows']) { echo '<div class="scroll-x"><table>' . sy_check_head(); foreach (array_reverse($i['rows']) as $r) echo sy_check_row($r, false); echo '</table></div>'; }
    echo '</div>';
    sy_foot();
}

/* ----- 期限の一覧 ----- */
function sy_due_tables(array $d, bool $showCo): string
{
    $co = fn(int $id) => $showCo ? '<td>' . h(sy_name('companies', $id)) . '</td>' : '';
    $th = $showCo ? '<th>取引先</th>' : '';
    $o = '<h2 id="vehicles" style="margin-top:14px">車両（車検・定期点検・任意保険・リース）</h2>';
    if ($d['vehicles']) { $o .= '<div class="scroll-x"><table><tr>' . $th . '<th>車両</th><th>期限</th><th>日付</th></tr>'; foreach ($d['vehicles'] as $x) $o .= '<tr>' . $co((int)$x['v']['company_id']) . '<td><a href="' . h(sy_u('vehicle', array('id' => $x['v']['id']))) . '">' . h($x['v']['plate']) . '</a><br><span class="mut">' . h($x['v']['model']) . '</span></td><td>' . h($x['label']) . '</td><td class="d">' . sy_lv($x['lv'], $x['date']) . '</td></tr>'; $o .= '</table></div>'; }
    else $o .= '<p class="mut">ありません。</p>';
    $o .= '<h2 id="drivers" style="margin-top:14px">運転者の免許証の有効期限</h2>';
    if ($d['drivers']) { $o .= '<div class="scroll-x"><table><tr>' . $th . '<th>運転者</th><th>有効期限</th></tr>'; foreach ($d['drivers'] as $x) $o .= '<tr>' . $co((int)$x['d']['company_id']) . '<td><a href="' . h(sy_u('driver_edit', array('id' => $x['d']['id']))) . '">' . h($x['d']['name']) . '</a></td><td class="d">' . sy_lv($x['lv'], $x['date']) . '</td></tr>'; $o .= '</table></div>'; }
    else $o .= '<p class="mut">ありません。</p>';
    $o .= '<h2 id="bases" style="margin-top:14px">安全運転管理者が足りない目安の本拠</h2>';
    if ($d['bases']) { $o .= '<div class="scroll-x"><table><tr>' . $th . '<th>本拠</th><th>台数</th><th>中身</th></tr>'; foreach ($d['bases'] as $x) $o .= '<tr>' . $co((int)$x['b']['company_id']) . '<td>' . h($x['b']['name']) . '</td><td class="n">' . sy_fmt_n($x['s']['need']['count']) . '</td><td>' . h(implode('／', $x['s']['why'])) . '</td></tr>'; $o .= '</table></div>'; }
    else $o .= '<p class="mut">ありません。</p>';
    $o .= '<h2 id="notify" style="margin-top:14px">選任・解任の届出（' . SY_NOTIFY_DAYS . '日以内）</h2>';
    if ($d['notify']) { $o .= '<div class="scroll-x"><table><tr>' . $th . '<th>氏名</th><th>届出</th><th>期限</th></tr>'; foreach ($d['notify'] as $x) $o .= '<tr>' . $co((int)$x['m']['company_id']) . '<td><a href="' . h(sy_u('manager_edit', array('id' => $x['m']['id']))) . '">' . h($x['m']['name']) . '</a><br><span class="mut">' . ($x['m']['role'] === 'main' ? '安全運転管理者' : '副安全運転管理者') . '・' . h(sy_name('bases', (int)$x['m']['base_id'])) . '</span></td><td>' . h($x['what']) . '</td><td class="d">' . sy_lv($x['lv'], $x['due']) . '</td></tr>'; $o .= '</table></div>'; }
    else $o .= '<p class="mut">ありません。</p>';
    $o .= '<h2 id="detectors" style="margin-top:14px">アルコール検知器の交換・校正</h2>';
    if ($d['detectors']) { $o .= '<div class="scroll-x"><table><tr>' . $th . '<th>検知器</th><th>目安の日</th></tr>'; foreach ($d['detectors'] as $x) $o .= '<tr>' . $co((int)$x['k']['company_id']) . '<td><a href="' . h(sy_u('detector_edit', array('id' => $x['k']['id']))) . '">' . h($x['k']['name']) . '</a> <span class="mut">' . h($x['k']['serial']) . '</span></td><td class="d">' . sy_lv($x['lv'], $x['date']) . '</td></tr>'; $o .= '</table></div>'; }
    else $o .= '<p class="mut">ありません。</p>';
    return $o;
}
function sy_page_due(): void
{
    $co = (int)($_GET['co'] ?? 0); $d = sy_dues($co ?: null);
    sy_head('期限の一覧｜' . SY_NAME); sy_top('due');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">期限の一覧</h1><span style="flex:1"></span><a class="btn gray sm" target="_blank" href="' . h(sy_u('print', array('f' => 'due', 'co' => $co))) . '">印刷</a><a class="btn gray sm" href="' . h(sy_u('csv', array('t' => 'due', 'co' => $co))) . '">CSV</a></div>'
       . '<form class="bar noprint" style="margin-top:10px" method="get"><input type="hidden" name="p" value="due"><select name="co" onchange="this.form.submit()">' . sy_company_opts($co) . '</select><noscript><button class="btn gray sm">絞る</button></noscript></form>'
       . '<p class="mut" style="margin-top:6px">過ぎたもの・近いもの（設定の日数以内）・まだ入っていないものを並べます。使わなくなった車と、運転をやめた人は出しません。</p>' . sy_due_tables($d, !$co) . '</div>';
    sy_foot();
}

/* ----- 月次の報告 ----- */
/** 取引先・月ごとの報告の中身（画面・印刷・MCP で共通）。 */
function sy_report(int $co, string $ym): array
{
    $from = $ym . '-01'; $to = sy_month_end($ym); $next_to = sy_month_end(substr(sy_add_months($from, 1), 0, 7));
    $vs = sy_all('SELECT * FROM vehicles WHERE company_id = ? AND ' . sy_active('retired_on') . ' ORDER BY plate', array($co));
    $works = sy_all('SELECT w.*, v.plate FROM works w JOIN vehicles v ON v.id = w.vehicle_id WHERE v.company_id = ? AND w.done_on >= ? AND w.done_on <= ? ORDER BY w.done_on', array($co, $from, $to));
    $upcoming = array(); foreach ($vs as $v) foreach (sy_vehicle_dues($v) as $d) if ($d['date'] !== '' && $d['date'] <= $next_to) $upcoming[] = $d + array('plate' => $v['plate']);
    usort($upcoming, fn($a, $b) => strcmp($a['date'], $b['date']));
    $drivers = array(); foreach (sy_all('SELECT * FROM drivers WHERE company_id = ? AND ' . sy_active('left_on') . ' ORDER BY name', array($co)) as $d) if ($d['license_until'] === '' || $d['license_until'] <= sy_add_days($next_to, sy_soon('license'))) $drivers[] = $d;
    $i = sy_check_issues($co, $from, $to);
    $per = array(); foreach ($i['rows'] as $r) { $n = sy_name('drivers', (int)$r['driver_id']); $per[$n] = ($per[$n] ?? array('before' => 0, 'after' => 0, 'days' => array())); $per[$n][$r['timing']]++; $per[$n]['days'][$r['check_date']] = 1; }
    ksort($per);
    $bases = array(); foreach (sy_all('SELECT * FROM bases WHERE company_id = ? ORDER BY id', array($co)) as $b) $bases[] = array('b' => $b, 's' => sy_base_status($b));
    return array('ym' => $ym, 'from' => $from, 'to' => $to, 'vehicles' => $vs, 'works' => $works, 'upcoming' => $upcoming, 'drivers' => $drivers, 'checks' => $i, 'per' => $per, 'bases' => $bases, 'notify' => sy_notify_dues($co));
}
function sy_report_html(array $c, array $r): string
{
    $o = '<h2>1. 期限（' . h(sy_month_label(substr(sy_add_months($r['from'], 1), 0, 7))) . '末までに来るもの・過ぎたもの）</h2>';
    if ($r['upcoming']) { $o .= '<table><tr><th>車両</th><th>期限</th><th>日付</th></tr>'; foreach ($r['upcoming'] as $x) $o .= '<tr><td>' . h($x['plate']) . '</td><td>' . h($x['label']) . '</td><td class="d">' . h($x['date']) . '（' . ($x['lv'] === 'over' ? (-sy_days(sy_today(), $x['date'])) . '日過ぎた' : 'あと' . sy_days(sy_today(), $x['date']) . '日') . '）</td></tr>'; $o .= '</table>'; }
    else $o .= '<p>ありません。</p>';
    $miss = array_filter($r['vehicles'], fn($v) => $v['shaken_until'] === '' && !empty(sy_kinds()[$v['kind']]['shaken'])); if ($miss) $o .= '<p>車検の満了日が入っていない車：' . h(implode('、', array_column($miss, 'plate'))) . '</p>';
    $o .= '<h2>2. この月の車検・点検・整備</h2>';
    if ($r['works']) { $o .= '<table><tr><th>実施した日</th><th>車両</th><th>種類</th><th>中身</th></tr>'; foreach ($r['works'] as $w) $o .= '<tr><td class="d">' . h($w['done_on']) . '</td><td>' . h($w['plate']) . '</td><td>' . h(sy_work_kinds()[$w['kind']] ?? '') . ($w['new_shaken_until'] ? '（新しい満了日 ' . h($w['new_shaken_until']) . '）' : '') . '</td><td>' . h(mb_strimwidth((string)$w['note'], 0, 120, '…')) . '</td></tr>'; $o .= '</table>'; }
    else $o .= '<p>ありません。</p>';
    $o .= '<h2>3. 運転者の免許証の有効期限（近いもの・未記入）</h2>';
    if ($r['drivers']) { $o .= '<table><tr><th>運転者</th><th>有効期限</th></tr>'; foreach ($r['drivers'] as $d) $o .= '<tr><td>' . h($d['name']) . '</td><td class="d">' . h($d['license_until'] ?: '未記入') . '</td></tr>'; $o .= '</table>'; }
    else $o .= '<p>ありません。</p>';
    $o .= '<h2>4. 安全運転管理者</h2><table><tr><th>使用の本拠</th><th>台数と要る人数の目安</th></tr>';
    foreach ($r['bases'] as $x) $o .= '<tr><td>' . h($x['b']['name']) . '</td><td>' . sy_fmt_n($x['s']['need']['count']) . '台・安全運転管理者 ' . $x['s']['main'] . '/' . $x['s']['need']['main'] . '人・副 ' . $x['s']['sub'] . '/' . $x['s']['need']['sub'] . '人' . ($x['s']['why'] ? '<br><b>' . h(implode('／', $x['s']['why'])) . '</b>' : '') . '</td></tr>';
    $o .= '</table>'; foreach ($r['notify'] as $x) $o .= '<p><b>' . h($x['what']) . 'がまだ：</b>' . h($x['m']['name']) . '（' . h($x['due']) . 'まで）</p>';
    $i = $r['checks'];
    $o .= '<h2>5. アルコールチェック（' . count($i['rows']) . '件）</h2>';
    if ($r['per']) { $o .= '<table><tr><th>運転者</th><th>記録した日数・運転の前・運転のあと</th></tr>'; foreach ($r['per'] as $n => $x) $o .= '<tr><td>' . h($n) . '</td><td>' . count($x['days']) . '日・前 ' . $x['before'] . '件・あと ' . $x['after'] . '件</td></tr>'; $o .= '</table>'; }
    $o .= '<p>酒気帯び「あり」：' . count($i['positive']) . '件　運転のあとの記録が無い日：' . count($i['unpaired']) . '件　検知器を使った印が無い：' . count($i['nodetector']) . '件</p>';
    foreach ($i['positive'] as $p) $o .= '<p>・' . h($p['check_date'] . ' ' . $p['check_time'] . ' ' . sy_name('drivers', (int)$p['driver_id']) . '　指示事項：' . ($p['instruction'] ?: '（なし）')) . '</p>';
    foreach ($i['unpaired'] as $p) $o .= '<p>・運転のあとの記録が無い：' . h($p['check_date'] . ' ' . sy_name('drivers', (int)$p['driver_id'])) . '</p>';
    return $o;
}
function sy_page_report(): void
{
    $co = (int)($_GET['co'] ?? 0); $ym = sy_month((string)($_GET['m'] ?? ''));
    if (!$co && ($f = sy_one('SELECT id FROM companies ORDER BY name LIMIT 1'))) $co = (int)$f['id'];
    $c = sy_get('companies', $co);
    sy_head('月次の報告｜' . SY_NAME); sy_top('report');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">月次の報告</h1><span style="flex:1"></span>' . ($c ? '<a class="btn sm" target="_blank" href="' . h(sy_u('print', array('f' => 'report', 'co' => $co, 'm' => $ym))) . '">報告書を印刷</a><a class="btn gray sm" target="_blank" href="' . h(sy_u('print', array('f' => 'checks', 'co' => $co, 'm' => $ym))) . '">記録簿を印刷</a>' : '') . '</div>'
       . '<form class="bar noprint" style="margin-top:10px" method="get"><input type="hidden" name="p" value="report"><select name="co">' . sy_company_opts($co, false) . '</select><input type="text" name="m" value="' . h($ym) . '" style="width:120px"><button class="btn gray sm">見る</button></form>'
       . '<p class="mut" style="margin-top:6px">取引先に毎月渡す報告です。期限・点検・整備・免許・安全運転管理者・アルコールチェックの記録の漏れを1枚にまとめます。</p>';
    if (!$c) { echo '<p class="mut">取引先がまだありません。</p></div>'; sy_foot(); return; }
    echo '<h2 style="margin-top:10px">' . h($c['name']) . '　' . h(sy_month_label($ym)) . '</h2><div class="scroll-x">' . sy_report_html($c, sy_report($co, $ym)) . '</div></div>';
    sy_foot();
}

/* ----- CSV ----- */
function sy_csv_out(string $name)
{
    header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name . '_' . date('Ymd') . '.csv'));
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); return $o;
}
function sy_put($o, array $row): void { fputcsv($o, array_map(fn($x) => preg_match('/^([=+@\t\r]|-(?![0-9]))/', (string)$x) ? "'" . $x : (string)$x, $row), ',', '"', '\\'); }
function sy_page_csv(): void
{
    $t = (string)($_GET['t'] ?? ''); $co = (int)($_GET['co'] ?? 0); $cw = $co ? ' AND company_id = ' . $co : '';
    $map = array('vehicles' => '車両', 'drivers' => '運転者', 'checks' => 'アルコールチェックの記録', 'due' => '期限の一覧');
    if (!isset($map[$t])) { sy_404(); return; }
    $o = sy_csv_out($map[$t]);
    if ($t === 'vehicles') {
        sy_put($o, array('取引先', '使用の本拠', '登録番号', '区分', '車名・型式', '乗車定員', '初度登録年月', '車検の満了日', '前回の定期点検', '次の定期点検（目安）', '任意保険の会社', '証券番号', '任意保険の満期', 'リース会社', 'リースの満了', '使う部署・人', '走行距離', '使わなくなった日', 'メモ'));
        foreach (sy_all('SELECT * FROM vehicles WHERE 1' . $cw . ' ORDER BY company_id, plate') as $v) sy_put($o, array(sy_name('companies', (int)$v['company_id']), sy_name('bases', (int)$v['base_id']), $v['plate'], sy_kind_name((string)$v['kind']), $v['model'], $v['capacity'], $v['first_reg'], $v['shaken_until'], $v['tenken_last'], sy_tenken_next($v), $v['ins_company'], $v['ins_no'], $v['ins_until'], $v['lease_company'], $v['lease_until'], $v['user_name'], $v['odometer'], $v['retired_on'], $v['note']));
    } elseif ($t === 'drivers') {
        sy_put($o, array('取引先', '使用の本拠', '氏名', '免許の種類', '免許証の有効期限', '電話番号', '運転をやめた日', 'メモ'));
        foreach (sy_all('SELECT * FROM drivers WHERE 1' . $cw . ' ORDER BY company_id, name') as $d) sy_put($o, array(sy_name('companies', (int)$d['company_id']), sy_name('bases', (int)$d['base_id']), $d['name'], $d['license_kind'], $d['license_until'], $d['tel'], $d['left_on'], $d['note']));
    } elseif ($t === 'checks') {
        $ym = sy_month((string)($_GET['m'] ?? ''));
        sy_put($o, array('取引先', '確認した日', '時刻', '運転の前・後', '運転者', '自動車登録番号', '確認した人', '確認の方法', '方法の中身', 'アルコール検知器の使用', '使った検知器', '検知器の表示', '酒気帯びの有無', '指示事項', 'その他必要な事項', '入れた人'));
        foreach (sy_all('SELECT * FROM checks WHERE check_date >= ? AND check_date <= ?' . $cw . ' ORDER BY company_id, check_date, check_time', array($ym . '-01', sy_month_end($ym))) as $r)
            sy_put($o, array(sy_name('companies', (int)$r['company_id']), $r['check_date'], $r['check_time'], $r['timing'] === 'before' ? '運転の前' : '運転のあと', sy_name('drivers', (int)$r['driver_id']), $r['vehicle_id'] ? sy_name('vehicles', (int)$r['vehicle_id'], 'plate') : $r['plate_other'], $r['checker'], sy_methods()[$r['method']] ?? '', $r['method_note'], (int)$r['detector_used'] ? '使った' : '使っていない', sy_name('detectors', (int)$r['detector_id']), $r['value'], $r['result'] === 'yes' ? 'あり' : 'なし', $r['instruction'], $r['note'], $r['rec_by'] === 'company' ? '取引先' : '整備工場'));
    } else {
        $d = sy_dues($co ?: null); $dl = fn(string $x) => $x !== '' ? (string)sy_days(sy_today(), $x) : '';
        sy_put($o, array('取引先', '区分', '相手', '期限の目安', '残りの日数', '状態'));
        foreach ($d['vehicles'] as $x) sy_put($o, array(sy_name('companies', (int)$x['v']['company_id']), $x['label'], $x['v']['plate'], $x['date'], $dl($x['date']), sy_lv_label($x['lv'])));
        foreach ($d['drivers'] as $x) sy_put($o, array(sy_name('companies', (int)$x['d']['company_id']), '免許証の有効期限', $x['d']['name'], $x['date'], $dl($x['date']), sy_lv_label($x['lv'])));
        foreach ($d['notify'] as $x) sy_put($o, array(sy_name('companies', (int)$x['m']['company_id']), $x['what'], $x['m']['name'], $x['due'], $dl($x['due']), sy_lv_label($x['lv'])));
        foreach ($d['detectors'] as $x) sy_put($o, array(sy_name('companies', (int)$x['k']['company_id']), '検知器の交換・校正', $x['k']['name'], $x['date'], $dl($x['date']), sy_lv_label($x['lv'])));
        foreach ($d['bases'] as $x) sy_put($o, array(sy_name('companies', (int)$x['b']['company_id']), '安全運転管理者', $x['b']['name'], '', '', implode('／', $x['s']['why'])));
    }
    fclose($o);
}

/* ================= AI（MCP）の窓口：読むだけ＋下書き ================= */
function sy_api_mcp(): void
{
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $out = function (int $c, array $a): void { http_response_code($c); echo json_encode($a, JSON_UNESCAPED_UNICODE); };
    $tok = (string)SY_API_TOKEN;
    if ($tok === '' || SY_DEMO) { $out(404, array('ok' => false, 'error' => 'AI の窓口は閉じています（SY_API_TOKEN が空）')); return; }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { $out(405, array('ok' => false, 'error' => 'POST で呼んでください')); return; }
    $ff = sy_dir() . '/mcp_fail.json'; $now = time(); $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $fails = is_file($ff) ? (json_decode((string)file_get_contents($ff), true) ?: array()) : array();
    $mine = array_values(array_filter($fails[$ip] ?? array(), fn($t) => $t > $now - 600));
    if (count($mine) >= 10) { $out(429, array('ok' => false, 'error' => '合言葉の間違いが続いたため、しばらく止めています')); return; }
    $sent = (string)($_SERVER['HTTP_X_KSHARYO_TOKEN'] ?? '');
    if ($sent === '' || !hash_equals($tok, $sent)) { $mine[] = $now; $fails[$ip] = $mine; @file_put_contents($ff, json_encode($fails), LOCK_EX); usleep(300000); $out(401, array('ok' => false, 'error' => '合言葉（トークン）が違います')); return; }
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) { $out(400, array('ok' => false, 'error' => '本文は JSON で送ってください')); return; }
    $res = sy_mcp_cmd((string)($in['cmd'] ?? ''), is_array($in['args'] ?? null) ? $in['args'] : array());
    if (isset($res['_error'])) { $out($res['_code'], array('ok' => false, 'error' => $res['_error'])); return; }
    $out(200, array('ok' => true, 'result' => $res));
}
function sy_mcp_vehicle(array $v): array
{
    $o = array('id' => (int)$v['id'], 'company' => sy_name('companies', (int)$v['company_id']), 'base' => sy_name('bases', (int)$v['base_id']) ?: null, 'plate' => $v['plate'], 'kind' => sy_kind_name((string)$v['kind']), 'model' => $v['model'] ?: null, 'retired_on' => $v['retired_on'] ?: null);
    foreach (sy_vehicle_dues($v) as $d) $o[$d['what']] = array('date' => $d['date'] ?: null, 'state' => $d['lv']);
    return $o;
}
/** MCP の命令（試験から直接呼べるように分けてある）。読むだけ。draft_notice は文面を返すだけで、送らない・書き込まない。 */
function sy_mcp_cmd(string $cmd, array $a): array
{
    $note = '期限・台数・保存期間は、入れた記録と条文で確かめた日数・台数から出した目安。安全運転管理者の選任とアルコールチェックの義務を負うのは車の使用者（取引先の会社）で、最終判断も使用者。state: over=過ぎた near=近い ok=先 missing=未記入。';
    $co = (int)($a['company_id'] ?? 0);
    if ($co && !sy_get('companies', $co)) return array('_error' => 'その company_id の取引先はありません', '_code' => 404);
    if ($cmd === 'summary') {
        $d = sy_dues();
        return array('today' => sy_today(), 'garage' => SY_ORG_NAME, 'companies' => array_map(fn($c) => array('id' => (int)$c['id'], 'name' => $c['name']), sy_all('SELECT id, name FROM companies ORDER BY name')),
            'vehicles_active' => (int)sy_one('SELECT COUNT(*) n FROM vehicles WHERE ' . sy_active('retired_on'))['n'], 'drivers_active' => (int)sy_one('SELECT COUNT(*) n FROM drivers WHERE ' . sy_active('left_on'))['n'],
            'over' => sy_due_count($d, 'over'), 'near' => sy_due_count($d, 'near'), 'bases_short_of_managers' => count($d['bases']), 'checks_today' => (int)sy_one('SELECT COUNT(*) n FROM checks WHERE check_date = ?', array(sy_today()))['n'], 'note' => $note);
    }
    if ($cmd === 'due') { $d = sy_dues($co ?: null); return array('today' => sy_today(),
        'vehicles' => array_map(fn($x) => array('company' => sy_name('companies', (int)$x['v']['company_id']), 'plate' => $x['v']['plate'], 'what' => $x['label'], 'date' => $x['date'] ?: null, 'state' => $x['lv']), $d['vehicles']),
        'licenses' => array_map(fn($x) => array('company' => sy_name('companies', (int)$x['d']['company_id']), 'driver' => $x['d']['name'], 'until' => $x['date'] ?: null, 'state' => $x['lv']), $d['drivers']),
        'notifications' => array_map(fn($x) => array('company' => sy_name('companies', (int)$x['m']['company_id']), 'name' => $x['m']['name'], 'what' => $x['what'], 'due' => $x['due'], 'state' => $x['lv']), $d['notify']),
        'detectors' => array_map(fn($x) => array('company' => sy_name('companies', (int)$x['k']['company_id']), 'detector' => $x['k']['name'], 'replace_on' => $x['date'] ?: null, 'state' => $x['lv']), $d['detectors']),
        'bases_short_of_managers' => array_map(fn($x) => array('company' => sy_name('companies', (int)$x['b']['company_id']), 'base' => $x['b']['name'], 'vehicles_counted' => $x['s']['need']['count'], 'why' => $x['s']['why']), $d['bases']), 'note' => $note); }
    if ($cmd === 'vehicles') return array('vehicles' => array_map('sy_mcp_vehicle', sy_all('SELECT * FROM vehicles WHERE ' . sy_active('retired_on') . ($co ? ' AND company_id = ' . $co : '') . ' ORDER BY company_id, plate')), 'note' => $note);
    if ($cmd === 'drivers') return array('drivers' => array_map(fn($d) => array('id' => (int)$d['id'], 'company' => sy_name('companies', (int)$d['company_id']), 'name' => $d['name'], 'license_kind' => $d['license_kind'] ?: null, 'license_until' => $d['license_until'] ?: null), sy_all('SELECT * FROM drivers WHERE ' . sy_active('left_on') . ($co ? ' AND company_id = ' . $co : '') . ' ORDER BY company_id, name')), 'note' => $note);
    if ($cmd === 'checks' || $cmd === 'report') {
        if (!$co) return array('_error' => 'company_id を指定してください', '_code' => 400);
        $ym = sy_month((string)($a['month'] ?? ''));
        if ($cmd === 'checks') { $i = sy_check_issues($co, $ym . '-01', sy_month_end($ym)); $f = fn($r) => array('date' => $r['check_date'], 'time' => $r['check_time'], 'timing' => $r['timing'], 'driver' => sy_name('drivers', (int)$r['driver_id']), 'plate' => $r['vehicle_id'] ? sy_name('vehicles', (int)$r['vehicle_id'], 'plate') : $r['plate_other'], 'checker' => $r['checker'], 'method' => sy_methods()[$r['method']] ?? '', 'detector_used' => (bool)(int)$r['detector_used'], 'result' => $r['result'] === 'yes' ? 'あり' : 'なし', 'instruction' => $r['instruction'] ?: null);
            return array('company' => sy_name('companies', $co), 'month' => $ym, 'records' => array_map($f, $i['rows']), 'before_without_after' => array_map($f, $i['unpaired']), 'without_detector' => count($i['nodetector']), 'positive' => array_map($f, $i['positive']), 'keep_until_guide' => sy_check_keep(sy_month_end($ym)), 'note' => $note); }
        $r = sy_report($co, $ym);
        return array('company' => sy_name('companies', $co), 'month' => $ym, 'upcoming' => array_map(fn($x) => array('plate' => $x['plate'], 'what' => $x['label'], 'date' => $x['date'], 'state' => $x['lv']), $r['upcoming']), 'works' => array_map(fn($w) => array('date' => $w['done_on'], 'plate' => $w['plate'], 'kind' => sy_work_kinds()[$w['kind']] ?? ''), $r['works']),
            'licenses_to_watch' => array_map(fn($d) => array('driver' => $d['name'], 'until' => $d['license_until'] ?: null), $r['drivers']), 'managers' => array_map(fn($x) => array('base' => $x['b']['name'], 'vehicles_counted' => $x['s']['need']['count'], 'main' => $x['s']['main'], 'main_needed' => $x['s']['need']['main'], 'sub' => $x['s']['sub'], 'sub_needed' => $x['s']['need']['sub'], 'why' => $x['s']['why']), $r['bases']),
            'checks' => array('count' => count($r['checks']['rows']), 'positive' => count($r['checks']['positive']), 'before_without_after' => count($r['checks']['unpaired']), 'without_detector' => count($r['checks']['nodetector'])), 'note' => $note);
    }
    if ($cmd === 'draft_notice') {
        if (!$co) return array('_error' => 'company_id を指定してください', '_code' => 400);
        $c = sy_get('companies', $co); $d = sy_dues($co); $lines = array();
        foreach ($d['vehicles'] as $x) if ($x['date'] !== '') $lines[] = '・' . $x['v']['plate'] . '　' . $x['label'] . '　' . $x['date'] . ($x['lv'] === 'over' ? '（過ぎています）' : '');
        foreach ($d['drivers'] as $x) if ($x['date'] !== '') $lines[] = '・' . $x['d']['name'] . ' 様の運転免許証の有効期限　' . $x['date'];
        foreach ($d['notify'] as $x) $lines[] = '・' . $x['m']['name'] . ' 様の' . ($x['m']['role'] === 'main' ? '安全運転管理者' : '副安全運転管理者') . 'の' . $x['what'] . '　' . $x['due'] . ' まで（道路交通法 第74条の3第5項）';
        foreach ($d['bases'] as $x) $lines[] = '・' . $x['b']['name'] . '：' . implode('／', $x['s']['why']);
        $body = ($c['contact'] !== '' ? $c['name'] . '　' . $c['contact'] . ' 様' : $c['name'] . ' ご担当者様') . "\n\nいつもお世話になっております。" . SY_ORG_NAME . "です。\n社用車の台帳で、期限が近いもの・確かめていただきたいものをお知らせします。\n\n" . ($lines ? implode("\n", $lines) : '・いまお知らせする期限はありません。') . "\n\nご不明な点は、このメールへのご返信でお知らせください。\n期限の日付は台帳の記録から出した目安です。車検証・免許証の日付もあわせてご確認ください。\n";
        return array('draft' => true, 'to_company' => $c['name'], 'subject' => '【' . SY_ORG_NAME . '】社用車の期限のお知らせ（' . sy_month_label(substr(sy_today(), 0, 7)) . '）', 'body' => $body, 'note' => '下書きです。送っていません。内容を人が確かめてから、メールで送ってください。' . $note);
    }
    if ($cmd === 'rules') return array('safety_manager' => array('cars' => SY_MGR_CARS, 'bus_capacity' => SY_MGR_BUS_CAPACITY, 'bike_weight' => SY_BIKE_WEIGHT, 'basis' => '道路交通法 第74条の3第1項・規則 第9条の8'), 'sub_manager' => array('from' => SY_SUB_CARS, 'per' => SY_SUB_CARS, 'basis' => '道路交通法 第74条の3第4項・規則 第9条の8第2項・第9条の11'),
        'notify_days' => array('days' => SY_NOTIFY_DAYS, 'basis' => '道路交通法 第74条の3第5項'), 'alcohol_check' => array('keep_years' => SY_ALC_KEEP_YEARS, 'visual_from' => SY_ALC_VISUAL_FROM, 'detector_from' => SY_ALC_DETECTOR_FROM, 'record_items' => sy_record_items(), 'basis' => '規則 第9条の10第6号・第7号'),
        'vehicle_kinds' => array_values(array_map(fn($k) => array('name' => $k['name'], 'shaken_months' => $k['shaken'], 'first_shaken_months' => $k['first'], 'tenken_months' => $k['tenken'], 'basis' => $k['basis']), sy_kinds())), 'shaken_early_months' => SY_SHAKEN_EARLY_MONTHS,
        'laws' => array_values(array_map(fn($l) => $l['name'] . '（' . $l['ver'] . '）', sy_laws())), 'note' => $note);
    return array('_error' => '知らない cmd です: ' . $cmd, '_code' => 400);
}

/* ================= デモの見本 ================= */
function sy_demo_seed(PDO $db): void
{
    $f = SY_HOME . '/demo_seed/seed.php';
    if (is_file($f)) { require $f; sy_demo_seed_run($db); }
}
