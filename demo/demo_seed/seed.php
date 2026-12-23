<?php
/**
 * デモの見本（訪問者ごとの置き場を作るときに1回だけ入れる）。
 * 整備工場・取引先・人・登録番号・住所はすべて架空。日付は見本を開いた日から数える（期限が近い・過ぎたものが、いつ開いても出るように）。
 */
function sy_demo_seed_run(PDO $db): void
{
    $D = fn(int $n) => sy_add_days(sy_today(), $n);
    $M = fn(int $n) => sy_add_months(sy_today(), $n);
    $db->beginTransaction();
    $co = fn(array $x) => sy_insert('companies', $x + array('email' => '', 'note' => '見本の取引先', 'rec_hash' => ''));
    $base = fn(int $c, string $name, string $police) => sy_insert('bases', array('company_id' => $c, 'name' => $name, 'address' => '見本市くらげ町（架空）', 'police' => $police, 'note' => ''));
    $veh = fn(int $c, int $b, array $x) => sy_insert('vehicles', $x + array('company_id' => $c, 'base_id' => $b, 'model' => '', 'capacity' => '', 'first_reg' => '', 'tenken_next' => '', 'odometer' => '', 'user_name' => '', 'ins_company' => '見本損保（架空）', 'ins_no' => '', 'ins_until' => $M(7), 'lease_company' => '', 'lease_until' => '', 'retired_on' => '', 'note' => ''));
    $drv = fn(int $c, int $b, string $name, string $until, string $kind = '普通') => sy_insert('drivers', array('company_id' => $c, 'base_id' => $b, 'name' => $name, 'license_kind' => $kind, 'license_until' => $until, 'tel' => '', 'left_on' => '', 'note' => ''));
    $mgr = fn(int $c, int $b, array $x) => sy_insert('managers', $x + array('company_id' => $c, 'base_id' => $b, 'notified_on' => '', 'course_on' => '', 'dismissed_on' => '', 'dismiss_notified_on' => '', 'note' => ''));
    $det = fn(int $c, int $b, string $name, string $serial, string $rep) => sy_insert('detectors', array('company_id' => $c, 'base_id' => $b, 'name' => $name, 'serial' => $serial, 'start_on' => $M(-10), 'replace_on' => $rep, 'checked_on' => $D(-6), 'retired_on' => '', 'note' => '見本'));

    // 1. 見本商事：本社6.5台（安全運転管理者が要る）と、マイクロバスのある営業所（管理者がいない）
    $c1 = $co(array('name' => '見本商事株式会社（架空）', 'tel' => '000-000-0001', 'contact' => '総務部 見本 花子', 'address' => '見本市くらげ町1-2-3（架空）', 'contract' => '車検・定期点検の手配と期限の管理、アルコールチェックの記録の点検、月次の報告'));
    $b11 = $base($c1, '本社', '見本警察署（架空）'); $b12 = $base($c1, '港営業所', '見本港警察署（架空）');
    $v = array();
    $v[] = $veh($c1, $b11, array('plate' => '見本 300 あ 10-01', 'kind' => 'jouyou', 'model' => '見本セダン', 'capacity' => '5', 'first_reg' => substr($M(-50), 0, 7), 'shaken_until' => $D(-4), 'tenken_last' => $M(-13), 'user_name' => '営業部'));
    $v[] = $veh($c1, $b11, array('plate' => '見本 300 あ 10-02', 'kind' => 'jouyou', 'model' => '見本ワゴン', 'capacity' => '7', 'shaken_until' => $D(21), 'tenken_last' => $M(-11), 'user_name' => '営業部'));
    $v[] = $veh($c1, $b11, array('plate' => '見本 580 い 10-03', 'kind' => 'kei_jouyou', 'model' => '見本軽', 'capacity' => '4', 'shaken_until' => $M(14), 'tenken_last' => $M(-2), 'ins_until' => $D(18), 'user_name' => '総務部'));
    $v[] = $veh($c1, $b11, array('plate' => '見本 400 う 10-04', 'kind' => 'kamotsu', 'model' => '見本バン', 'capacity' => '2', 'shaken_until' => $M(5), 'tenken_last' => $M(-7), 'lease_company' => '見本リース（架空）', 'lease_until' => $D(70), 'user_name' => '配送'));
    $v[] = $veh($c1, $b11, array('plate' => '見本 480 え 10-05', 'kind' => 'kei_kamotsu', 'model' => '見本軽トラ', 'capacity' => '2', 'shaken_until' => $M(9), 'tenken_last' => $M(-4)));
    $v[] = $veh($c1, $b11, array('plate' => '見本 300 お 10-06', 'kind' => 'jouyou', 'model' => '見本ハイブリッド', 'capacity' => '5', 'shaken_until' => $M(20), 'tenken_last' => $M(-3), 'lease_company' => '見本リース（架空）', 'lease_until' => $M(26)));
    $veh($c1, $b11, array('plate' => '見本 ま 10-07', 'kind' => 'bike', 'model' => '見本バイク', 'capacity' => '2', 'shaken_until' => '', 'tenken_last' => $M(-6)));
    $v[] = $veh($c1, $b12, array('plate' => '見本 200 か 20-01', 'kind' => 'bus', 'model' => '見本マイクロバス', 'capacity' => '26', 'shaken_until' => $M(4), 'tenken_last' => $M(-4), 'user_name' => '送迎'));
    $veh($c1, $b11, array('plate' => '見本 300 き 99-99', 'kind' => 'jouyou', 'model' => '旧社用車', 'capacity' => '5', 'shaken_until' => $M(-8), 'tenken_last' => $M(-20), 'retired_on' => $M(-8), 'note' => '売却済み（見本）'));
    $mgr($c1, $b11, array('role' => 'main', 'name' => '見本 管理一郎', 'appointed_on' => $M(-30), 'notified_on' => sy_add_days($M(-30), 6), 'course_on' => $M(-5)));
    $mgr($c1, $b11, array('role' => 'main', 'name' => '見本 前任太郎', 'appointed_on' => $M(-60), 'notified_on' => sy_add_days($M(-60), 8), 'dismissed_on' => $M(-30), 'dismiss_notified_on' => sy_add_days($M(-30), 6), 'note' => '異動（見本）'));
    $k1 = $det($c1, $b11, '見本アルコールチェッカー AC-1（架空）', 'No.1', $M(5));
    $det($c1, $b12, '見本アルコールチェッカー AC-1（架空）', 'No.2', $M(8));
    $ds = array($drv($c1, $b11, '見本 運転太郎', $M(26)), $drv($c1, $b11, '見本 走行次郎', $D(35)), $drv($c1, $b11, '見本 安全花子', $M(30), '普通・準中型'), $drv($c1, $b11, '見本 配送三郎', $M(15), '準中型'), $drv($c1, $b12, '見本 送迎四郎', $M(19), '中型'));
    $drv($c1, $b11, '見本 退職五郎', $M(3)); sy_exec('UPDATE drivers SET left_on = ? WHERE name = ?', array($M(-2), '見本 退職五郎'));
    // アルコールチェック：直近20日（土日を除く）、運転の前と後
    $who = array(array($ds[0], $v[0]), array($ds[1], $v[1]), array($ds[3], $v[3]));
    for ($n = 20; $n >= 1; $n--) {
        $day = $D(-$n); if ((int)date('N', strtotime($day . ' 12:00')) >= 6) continue;
        foreach ($who as $i => [$d, $car]) {
            $base_row = array('company_id' => $c1, 'check_date' => $day, 'driver_id' => $d, 'vehicle_id' => $car, 'plate_other' => '', 'checker' => '見本 管理一郎', 'method' => 'face', 'method_note' => '', 'detector_used' => 1, 'detector_id' => $k1, 'value' => '0.00 mg/L', 'result' => 'none', 'instruction' => '異常なし', 'note' => '', 'rec_by' => 'company');
            sy_insert('checks', $base_row + array('check_time' => sprintf('08:%02d', 5 + $i * 7), 'timing' => 'before'));
            if ($n === 6 && $i === 1) continue;   // 運転のあとの記録が無い日（見本）
            $after = array('check_time' => sprintf('17:%02d', 40 + $i * 5), 'timing' => 'after');
            if ($n === 9 && $i === 2) $after += array('method' => 'phone', 'method_note' => '直帰のため電話で対話し、携帯型の検知器の結果を報告させた', 'detector_used' => 0, 'value' => '', 'note' => '検知器の電池切れ（見本）');
            sy_insert('checks', array_merge($base_row, $after));
        }
    }
    $pd = $D(-3); if ((int)date('N', strtotime($pd . ' 12:00')) >= 6) $pd = $D(-5);
    sy_insert('checks', array('company_id' => $c1, 'check_date' => $pd, 'check_time' => '07:50', 'timing' => 'before', 'driver_id' => $ds[4], 'vehicle_id' => $v[6], 'plate_other' => '', 'checker' => '見本 管理一郎', 'method' => 'face', 'method_note' => '', 'detector_used' => 1, 'detector_id' => $k1, 'value' => '0.10 mg/L', 'result' => 'yes', 'instruction' => '運転させず、送迎は見本 安全花子に交替（見本）', 'note' => '', 'rec_by' => 'admin'));
    sy_insert('works', array('vehicle_id' => $v[2], 'kind' => 'tenken', 'done_on' => $M(-2), 'odometer' => '38,200', 'new_shaken_until' => '', 'next_tenken' => '', 'note' => '12か月点検。ブレーキパッド残量良好（見本）'));
    sy_insert('works', array('vehicle_id' => $v[3], 'kind' => 'seibi', 'done_on' => $D(-9), 'odometer' => '121,050', 'new_shaken_until' => '', 'next_tenken' => '', 'note' => 'タイヤ4本交換（見本）'));

    // 2. くらげ設備工業：本社22台（副安全運転管理者が1人要る）。副は選んだばかりで届出がまだ
    $c2 = $co(array('name' => 'くらげ設備工業株式会社（架空）', 'tel' => '000-000-0002', 'contact' => '管理部 海月 次郎', 'address' => '見本市みなと2-3（架空）', 'contract' => '車検・定期点検・任意保険の満期の管理、月次の報告'));
    $b21 = $base($c2, '本社・資材センター', '見本警察署（架空）');
    for ($i = 1; $i <= 22; $i++) {
        $kind = $i <= 12 ? 'kamotsu' : ($i <= 18 ? 'kei_kamotsu' : ($i === 19 ? 'heavy' : 'jouyou'));
        $sh = $i === 3 ? $D(12) : ($i === 7 ? $D(45) : $M(2 + ($i % 11)));
        $tl = $i === 5 ? $M(-7) : $M(-1 - ($i % 3));
        $veh($c2, $b21, array('plate' => sprintf('見本 %s く %02d-%02d', $kind === 'jouyou' ? '300' : ($kind === 'heavy' ? '100' : '400'), 30, $i), 'kind' => $kind, 'model' => $kind === 'heavy' ? '見本 4軸ダンプ' : ($kind === 'jouyou' ? '見本セダン' : '見本バン'), 'capacity' => $kind === 'jouyou' ? '5' : '2', 'shaken_until' => $sh, 'tenken_last' => $tl, 'ins_until' => $i === 8 ? $D(9) : $M(3 + ($i % 9))));
    }
    $mgr($c2, $b21, array('role' => 'main', 'name' => '海月 安全', 'appointed_on' => $M(-40), 'notified_on' => sy_add_days($M(-40), 10)));
    $mgr($c2, $b21, array('role' => 'sub', 'name' => '海月 補佐', 'appointed_on' => $D(-9)));
    $det($c2, $b21, '見本アルコールチェッカー AC-2（架空）', 'No.21', $D(12));
    foreach (array(array('海月 一番', $M(12)), array('海月 二番', $D(-3)), array('海月 三番', ''), array('海月 四番', $M(28))) as [$n, $u]) $drv($c2, $b21, $n, $u, '準中型');

    // 3. 見本ケアサービス：3台（安全運転管理者の台数には届かない）
    $c3 = $co(array('name' => '見本ケアサービス合同会社（架空）', 'tel' => '000-000-0003', 'contact' => '代表 見本 介護', 'address' => '見本市南3-4（架空）', 'contract' => '車検・定期点検の手配'));
    $b31 = $base($c3, '事業所', '見本南警察署（架空）');
    $veh($c3, $b31, array('plate' => '見本 580 け 40-01', 'kind' => 'kei_jouyou', 'model' => '見本軽ワゴン', 'capacity' => '4', 'shaken_until' => $D(33), 'tenken_last' => $M(-12)));
    $veh($c3, $b31, array('plate' => '見本 500 こ 40-02', 'kind' => 'jouyou', 'model' => '見本福祉車両', 'capacity' => '6', 'shaken_until' => $M(11), 'tenken_last' => $M(-1)));
    $veh($c3, $b31, array('plate' => '見本 580 さ 40-03', 'kind' => 'kei_jouyou', 'model' => '見本軽', 'capacity' => '4', 'shaken_until' => $M(17), 'tenken_last' => $M(-5), 'ins_until' => ''));
    $drv($c3, $b31, '見本 訪問一子', $M(9)); $drv($c3, $b31, '見本 訪問二子', $D(52));
    $db->commit();
}
