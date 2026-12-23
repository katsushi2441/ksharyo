<?php
/**
 * 期限・台数・記録の点検・MCP の計算の試験（今日を 2026-12-21 に固定）。
 *   php tests/logic_cli.php          … 計算の試験（outputs/test_logic/ に試験用のデータベースを作り直す）
 *   php tests/logic_cli.php demo     … デモの見本が思ったとおりに出るか（本当の今日で）
 */
$demo = ($argv[1] ?? '') === 'demo';
$dir = __DIR__ . '/../outputs/test_logic' . ($demo ? '_demo' : '');
if (is_dir($dir)) { foreach (glob($dir . '/{,.}[!.,!..]*', GLOB_BRACE) as $f) is_dir($f) ? array_map('unlink', glob($f . '/*')) && rmdir($f) : unlink($f); }
@mkdir($dir, 0700, true);
if (!$demo) define('SY_TODAY', '2026-12-21');
define('SY_DATA_DIR', $dir); define('SY_ORG_NAME', '試験自動車整備'); define('SY_PASS', 'x');
require __DIR__ . '/../public/ksharyo.php';
$bad = array(); $n = 0;
function t(string $what, $got, $want): void { global $bad, $n; $n++; $ok = $got === $want; echo ($ok ? '  OK  ' : '  NG  ') . $what . ': ' . json_encode($got, JSON_UNESCAPED_UNICODE) . ($ok ? '' : '（答え ' . json_encode($want, JSON_UNESCAPED_UNICODE) . '）') . "\n"; if (!$ok) $bad[] = $what; }

if ($demo) {
    require __DIR__ . '/../demo/demo_seed/seed.php';
    sy_demo_seed_run(sy_db());
    $d = sy_dues();
    t('見本：取引先3社', (int)sy_one('SELECT COUNT(*) n FROM companies')['n'], 3);
    t('見本：車検の満了を過ぎた車がある', count(array_filter($d['vehicles'], fn($x) => $x['what'] === 'shaken' && $x['lv'] === 'over')) >= 1, true);
    t('見本：安全運転管理者が足りない本拠は港営業所（マイクロバス）だけ', array_map(fn($x) => $x['b']['name'], $d['bases']), array('港営業所'));
    t('見本：副安全運転管理者の選任の届出がまだ', array_map(fn($x) => $x['m']['name'] . ':' . $x['what'], $d['notify']), array('海月 補佐:選任の届出'));
    $i = sy_check_issues(1, sy_add_days(sy_today(), -31), sy_today());
    t('見本：運転のあとの記録が無い日がある', count($i['unpaired']) >= 1, true);
    t('見本：検知器を使っていない記録がある', count($i['nodetector']) >= 1, true);
    t('見本：酒気帯び「あり」が1件', count($i['positive']), 1);
    t('見本：免許の期限を過ぎた運転者（海月 二番）', in_array('海月 二番', array_map(fn($x) => $x['d']['name'], array_filter($d['drivers'], fn($x) => $x['lv'] === 'over')), true), true);
    t('見本：本社22台で副1人の目安', sy_base_need(3)['sub'], 1);
    echo $bad ? "\nNG " . count($bad) . '/' . $n . "\n" : "\nすべて OK（{$n}件）\n"; exit($bad ? 1 : 0);
}

echo "■ 日付と時刻\n";
t('令和9年1月10日', sy_date('令和9年1月10日'), '2027-01-10');
t('R8.4.1', sy_date('R8.4.1'), '2026-04-01');
t('2026/2/30 は読めない', sy_date('2026/2/30'), '');
t('0705', sy_time('0705'), '07:05');
t('7時5分', sy_time('7時5分'), '07:05');
t('25:00 は読めない', sy_time('25:00'), '');
t('月末の足し算 1/31+1か月', sy_add_months('2027-01-31', 1), '2027-02-28');

echo "■ 安全運転管理者の台数（規則 第9条の8・第9条の11）\n";
t('副：19台は0人', sy_sub_need(19), 0);
t('副：20台は1人', sy_sub_need(20), 1);
t('副：39.5台は1人', sy_sub_need(39.5), 1);
t('副：40台は2人', sy_sub_need(40), 2);
t('副：60台は3人', sy_sub_need(60), 3);
$c = sy_insert('companies', array('name' => '試験商事', 'tel' => '', 'contact' => '試験', 'address' => '', 'email' => '', 'contract' => '', 'note' => '', 'rec_hash' => ''));
$b = sy_insert('bases', array('company_id' => $c, 'name' => '本社', 'address' => '', 'police' => '', 'note' => ''));
$b2 = sy_insert('bases', array('company_id' => $c, 'name' => '営業所', 'address' => '', 'police' => '', 'note' => ''));
$V = function (int $base, string $kind, array $x = array()) use ($c) { static $i = 0; $i++; return sy_insert('vehicles', $x + array('company_id' => $c, 'base_id' => $base, 'plate' => '試験 ' . $i, 'kind' => $kind, 'model' => '', 'capacity' => '', 'first_reg' => '', 'shaken_until' => '', 'tenken_last' => '', 'tenken_next' => '', 'odometer' => '', 'user_name' => '', 'ins_company' => '', 'ins_no' => '', 'ins_until' => '', 'lease_company' => '', 'lease_until' => '', 'retired_on' => '', 'note' => '')); };
for ($i = 0; $i < 4; $i++) $V($b, 'jouyou');
t('4台は要らない', sy_base_need($b)['main'], 0);
$V($b, 'bike');
t('4台＋二輪1台＝4.5台は要らない', array(sy_base_need($b)['count'], sy_base_need($b)['main']), array(4.5, 0));
$V($b, 'bike');
t('4台＋二輪2台＝5台で要る', array(sy_base_need($b)['count'], sy_base_need($b)['main']), array(5.0, 1));
$V($b, 'jouyou', array('retired_on' => '2026-12-01'));
t('使わなくなった車は数えない', sy_base_need($b)['count'], 5.0);
$V($b2, 'other', array('capacity' => '11'));
t('乗車定員11人以上の車が1台で要る（区分がその他でも定員で見る）', sy_base_need($b2)['main'], 1);
t('足りない理由が出る', sy_base_status(sy_get('bases', $b2))['why'], array('安全運転管理者が選ばれていない（乗車定員11人以上の車がある）'));
$m = sy_insert('managers', array('company_id' => $c, 'base_id' => $b, 'role' => 'main', 'name' => '試験 管理', 'appointed_on' => '2026-12-10', 'notified_on' => '', 'course_on' => '', 'dismissed_on' => '', 'dismiss_notified_on' => '', 'note' => ''));
t('選任したら本社は足りている', sy_base_status(sy_get('bases', $b))['why'], array());
$nd = sy_notify_dues($c);
t('選任の届出の期限は選任した日＋15日（2026-12-25）・近い', array($nd[0]['due'], $nd[0]['lv']), array('2026-12-25', 'near'));
sy_update('managers', $m, array('appointed_on' => '2026-12-01'));
t('12/1 に選任して届けていない → 12/16 を過ぎた', sy_notify_dues($c)[0]['lv'], 'over');
sy_update('managers', $m, array('notified_on' => '2026-12-05', 'dismissed_on' => '2026-12-20'));
t('解任したら解任の届出の期限（2027-01-04）', array(sy_notify_dues($c)[0]['what'], sy_notify_dues($c)[0]['due']), array('解任の届出', '2027-01-04'));
t('解任した日が今日より前なら、もう数えない', sy_base_status(sy_get('bases', $b))['main'], 0);

echo "■ 車検と定期点検（車両法 第61条・第48条・規則 第44条）\n";
$v1 = sy_get('vehicles', $V($b, 'jouyou', array('shaken_until' => '2027-01-10', 'tenken_last' => '2026-01-05')));
t('定期点検の目安：前回＋12か月', sy_tenken_next($v1), '2027-01-05');
$v2 = sy_get('vehicles', $V($b, 'kamotsu', array('tenken_last' => '2026-05-31')));
t('貨物（8トン未満）：前回＋6か月（月末）', sy_tenken_next($v2), '2026-11-30');
$v3 = sy_get('vehicles', $V($b, 'heavy', array('tenken_last' => '2026-10-15', 'tenken_next' => '2027-01-20')));
t('決めてある次の日が優先', sy_tenken_next($v3), '2027-01-20');
t('8トン以上の間隔は3か月', sy_kinds()['heavy']['tenken'], 3);
t('満了の2か月前から満了日までに受けたら、満了日＋2年', sy_shaken_next($v1, '2026-11-10'), '2029-01-10');
t('2か月より前に受けたら、受けた日＋2年の前日', sy_shaken_next($v1, '2026-11-09'), '2028-11-08');
t('満了を過ぎてから受けたら、受けた日から', sy_shaken_next($v1, '2027-02-01'), '2029-01-31');
t('貨物の車検は1年', sy_shaken_next(array('kind' => 'kamotsu', 'shaken_until' => '2027-03-31'), '2027-03-01'), '2028-03-31');
t('その他の区分は目安を出さない', sy_shaken_next(array('kind' => 'other', 'shaken_until' => '2027-03-31'), '2027-03-01'), '');
$d = array(); foreach (sy_vehicle_dues($v1) as $x) $d[$x['what']] = $x['lv'];
t('車検 2027-01-10 は 60日以内で近い・点検 2027-01-05 は 30日以内で近い', $d, array('shaken' => 'near', 'tenken' => 'near'));
$d = array(); foreach (sy_vehicle_dues($v2) as $x) $d[$x['what']] = $x['lv'];
t('車検の満了日が空なら未記入・点検は過ぎた', $d, array('shaken' => 'missing', 'tenken' => 'over'));

echo "■ アルコールチェック（規則 第9条の10第6号・第7号）\n";
$dr = sy_insert('drivers', array('company_id' => $c, 'base_id' => $b, 'name' => '試験 運転', 'license_kind' => '', 'license_until' => '2027-01-31', 'tel' => '', 'left_on' => '', 'note' => ''));
$K = fn(array $x) => sy_insert('checks', $x + array('company_id' => $c, 'driver_id' => $dr, 'vehicle_id' => $v1['id'], 'plate_other' => '', 'checker' => '試験 管理', 'method' => 'face', 'method_note' => '', 'detector_used' => 1, 'detector_id' => null, 'value' => '', 'result' => 'none', 'instruction' => '', 'note' => '', 'rec_by' => 'admin'));
$K(array('check_date' => '2026-12-18', 'check_time' => '08:00', 'timing' => 'before')); $K(array('check_date' => '2026-12-18', 'check_time' => '17:00', 'timing' => 'after'));
$K(array('check_date' => '2026-12-19', 'check_time' => '08:00', 'timing' => 'before'));
$K(array('check_date' => '2026-12-21', 'check_time' => '08:00', 'timing' => 'before'));
$K(array('check_date' => '2023-11-30', 'check_time' => '08:00', 'timing' => 'before', 'detector_used' => 0)); $K(array('check_date' => '2023-11-30', 'check_time' => '17:00', 'timing' => 'after', 'detector_used' => 0));
$K(array('check_date' => '2023-12-01', 'check_time' => '08:00', 'timing' => 'before', 'detector_used' => 0, 'result' => 'yes')); $K(array('check_date' => '2023-12-01', 'check_time' => '17:00', 'timing' => 'after'));
$i = sy_check_issues($c, '2026-12-01', '2026-12-31');
t('12/19 は運転のあとが無い（今日 12/21 の分は数えない）', array_column($i['unpaired'], 'check_date'), array('2026-12-19'));
$i = sy_check_issues($c, '2023-11-01', '2023-12-31');
t('検知器を使っていない：令和5年12月1日以後だけ数える', array_column($i['nodetector'], 'check_date'), array('2023-12-01'));
t('酒気帯び「あり」', count($i['positive']), 1);
$K(array('check_date' => '2026-12-17', 'check_time' => '08:00', 'timing' => 'before', 'result' => 'yes'));
t('「あり」で運転させなかった日は、運転のあとが無くても数えない', array_column(sy_check_issues($c, '2026-12-01', '2026-12-31')['unpaired'], 'check_date'), array('2026-12-19'));
$vb = sy_get('vehicles', $V($b, 'bike'));
t('車検の周期を持たない区分（自動二輪）は、満了日が空でも未記入にしない', sy_vehicle_dues($vb)[0]['lv'], '');
t('保存の目安：確認の日から1年', sy_check_keep('2026-12-31'), '2027-12-31');
t('免許の期限 2027-01-31 は 60日以内で近い', sy_dues($c)['drivers'][0]['lv'], 'near');

echo "■ 他社の行は選べない\n";
$c2 = sy_insert('companies', array('name' => '別会社', 'tel' => '', 'contact' => '', 'address' => '', 'email' => '', 'contract' => '', 'note' => '', 'rec_hash' => ''));
t('別会社の運転者を選ぶと止まる', sy_check_refs(array('driver_id' => $dr, 'vehicle_id' => null), $c2), 'ほかの取引先の運転者は選べません。');
t('自分の会社なら通る', sy_check_refs(array('driver_id' => $dr, 'vehicle_id' => (int)$v1['id']), $c), '');

echo "■ MCP（読むだけ＋下書き）\n";
$s = sy_mcp_cmd('summary', array());
t('summary の取引先', array_column($s['companies'], 'name'), array('別会社', '試験商事'));
$r = sy_mcp_cmd('checks', array('company_id' => $c, 'month' => '2026-12'));
t('checks の件数と漏れ', array(count($r['records']), count($r['before_without_after'])), array(5, 1));
t('checks に company_id が要る', sy_mcp_cmd('checks', array())['_code'] ?? 0, 400);
t('知らない取引先は 404', sy_mcp_cmd('vehicles', array('company_id' => 999))['_code'] ?? 0, 404);
$dn = sy_mcp_cmd('draft_notice', array('company_id' => $c));
t('下書きは送らない印つき', array($dn['draft'], str_contains($dn['note'], '送っていません')), array(true, true));
t('下書きに車検の期限が入る', str_contains($dn['body'], '試験 ') && str_contains($dn['body'], '車検の満了　2027-01-10'), true);
$before = (int)sy_one('SELECT COUNT(*) n FROM checks')['n']; sy_mcp_cmd('draft_notice', array('company_id' => $c)); sy_mcp_cmd('report', array('company_id' => $c, 'month' => '2026-12'));
t('MCP を呼んでも台帳は変わらない', (int)sy_one('SELECT COUNT(*) n FROM checks')['n'], $before);
t('rules の検知器の施行日', sy_mcp_cmd('rules', array())['alcohol_check']['detector_from'], '2023-12-01');
t('知らない cmd', sy_mcp_cmd('delete', array())['_code'] ?? 0, 400);

echo "■ 月次の報告\n";
$rp = sy_report($c, '2026-12');
t('報告：翌月末までの期限に車検 2027-01-10 が入る', in_array('2027-01-10', array_column($rp['upcoming'], 'date'), true), true);
t('報告：運転者ごとの記録', $rp['per']['試験 運転']['before'] ?? null, 4);

echo $bad ? "\nNG " . count($bad) . '/' . $n . "\n" : "\nすべて OK（{$n}件）\n";
exit($bad ? 1 : 0);
