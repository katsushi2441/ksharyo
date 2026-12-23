<?php
/**
 * Kurage 社用車台帳 — 印刷（独自の書式）。アルコールチェックの記録簿は、警察庁の通達の記録事項を見出しにした一覧で、法令の様式ではない（様式は決まっていない）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
function sy_print_head(string $title, string $size): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
    if (!SY_DEMO) header('X-Robots-Tag: noindex');
    $land = str_contains($size, 'landscape');
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . (!SY_DEMO ? '<meta name="robots" content="noindex">' : '') . '<title>' . h($title) . '</title><style>'
       . '@page{size:' . $size . ';margin:10mm}*{box-sizing:border-box}body{margin:0;font-family:"Hiragino Mincho ProN","Yu Mincho","Noto Serif JP","Noto Sans JP",serif;color:#000;font-size:9.5pt;line-height:1.45;background:#e9edf2}'
       . '.sheet{background:#fff;max-width:' . ($land ? '277mm' : '190mm') . ';margin:12px auto;padding:9mm;box-shadow:0 1px 4px rgba(0,0,0,.15)}h1{font-size:14pt;text-align:center;margin:0 0 3mm;letter-spacing:.08em}h2{font-size:11pt;margin:4mm 0 2mm}'
       . 'table{border-collapse:collapse;width:100%;margin:0 0 3mm}th,td{border:1px solid #000;padding:1.2mm 1.6mm;vertical-align:top;text-align:left;word-break:break-word}th{background:#f0f0f0;font-weight:700;font-size:8.5pt}td.n{text-align:right;white-space:nowrap}td.d{white-space:nowrap}p{margin:0 0 1.5mm}'
       . '.meta{display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;font-size:9pt;margin:0 0 2mm}.foot{font-size:8pt;color:#333;margin-top:3mm}.bar{max-width:' . ($land ? '277mm' : '190mm') . ';margin:10px auto 0;display:flex;gap:8px;font-family:sans-serif}.bar button,.bar a{font-size:14px;padding:7px 14px;border-radius:8px;border:1px solid #1d5fa8;background:#fff;color:#164a84;text-decoration:none;cursor:pointer}'
       . '.sign{display:flex;gap:4mm;justify-content:flex-end;margin-top:3mm}.sign div{border:1px solid #000;width:24mm;height:18mm;font-size:8pt;text-align:center;padding-top:1mm}'
       . '@media print{body{background:#fff}.sheet{box-shadow:none;margin:0;padding:0;max-width:none}.bar{display:none}th{-webkit-print-color-adjust:exact;print-color-adjust:exact}}'
       . '@media(max-width:760px){.sheet{padding:4mm;margin:6px;overflow-x:auto}.sheet table{min-width:640px}}'
       . '</style></head><body><div class="bar"><button onclick="print()">印刷する</button><a href="' . h(sy_u()) . '">台帳に戻る</a></div>';
}
function sy_print_foot(): void { echo '</body></html>'; }
function sy_page_print(): void
{
    $f = (string)($_GET['f'] ?? ''); $co = (int)($_GET['co'] ?? 0); $c = sy_get('companies', $co); $ym = sy_month((string)($_GET['m'] ?? ''));
    if ($f === 'due') { sy_print_due($c); return; }
    if ($f === 'vehicles') { sy_print_vehicles($c); return; }
    if (!$c) { sy_404('取引先を選んでください'); return; }
    if ($f === 'report') { sy_print_report($c, $ym); return; }
    if ($f === 'checks') { sy_print_checks($c, $ym); return; }
    sy_404();
}
/** 月次の報告（A4 縦）。取引先に渡す。 */
function sy_print_report(array $c, string $ym): void
{
    sy_print_head('月次の報告｜' . $c['name'] . '｜' . SY_NAME, 'A4');
    echo '<div class="sheet"><h1>社用車の管理　月次の報告</h1><div class="meta"><span>' . h($c['name']) . ' 御中</span><span>' . h(sy_month_label($ym)) . '分</span><span>' . h(SY_ORG_NAME) . '・作った日 ' . h(sy_wareki(sy_today())) . '</span></div>'
       . sy_report_html($c, sy_report((int)$c['id'], $ym))
       . '<p class="foot">期限・台数は、台帳の記録と条文で確かめた日数・台数から出した目安です。安全運転管理者の選任とアルコールチェックの義務を負うのは車の使用者（貴社）です。日付は車検証・免許証でもご確認ください。</p><div class="sign"><div>作成</div><div>確認</div><div>受領</div></div></div>';
    sy_print_foot();
}
/** アルコールチェックの記録簿（A4 横）。 */
function sy_print_checks(array $c, string $ym): void
{
    $rows = sy_all('SELECT * FROM checks WHERE company_id = ? AND check_date >= ? AND check_date <= ? ORDER BY check_date, check_time', array((int)$c['id'], $ym . '-01', sy_month_end($ym)));
    sy_print_head('酒気帯びの確認の記録簿｜' . $c['name'], 'A4 landscape');
    echo '<div class="sheet"><h1>酒気帯びの確認の記録簿（アルコールチェック）</h1><div class="meta"><span>' . h($c['name']) . '</span><span>' . h(sy_month_label($ym)) . '・' . count($rows) . '件</span><span>印刷した日 ' . h(sy_wareki(sy_today())) . '</span></div>'
       . '<table><tr><th>確認の日時</th><th>前・後</th><th>運転者</th><th>自動車登録番号</th><th>確認者名</th><th>確認の方法</th><th>検知器の使用</th><th>酒気帯びの有無</th><th>指示事項</th><th>その他必要な事項</th></tr>';
    foreach ($rows as $r) echo '<tr><td class="d">' . h($r['check_date'] . ' ' . $r['check_time']) . '</td><td>' . ($r['timing'] === 'before' ? '運転前' : '運転後') . '</td><td>' . h(sy_name('drivers', (int)$r['driver_id'])) . '</td><td>' . h($r['vehicle_id'] ? sy_name('vehicles', (int)$r['vehicle_id'], 'plate') : $r['plate_other']) . '</td><td>' . h($r['checker']) . '</td><td>' . h(sy_methods()[$r['method']] ?? '') . ($r['method_note'] ? '<br>' . h($r['method_note']) : '') . '</td><td>' . ((int)$r['detector_used'] ? '有' . ($r['value'] !== '' ? '（' . h($r['value']) . '）' : '') : '無') . '</td><td>' . ($r['result'] === 'yes' ? '<b>あり</b>' : 'なし') . '</td><td>' . h($r['instruction']) . '</td><td>' . h($r['note']) . '</td></tr>';
    if (!$rows) echo '<tr><td colspan="10">この月の記録はありません。</td></tr>';
    echo '</table><p class="foot">記録する事項は警察庁の通達によります（' . h(implode('・', sy_record_items())) . '）。記録は1年間保存します（道路交通法施行規則 第9条の10第7号）。この月の記録の保存の目安 ' . h(sy_check_keep(sy_month_end($ym))) . ' ごろまで。</p><div class="sign"><div>安全運転管理者</div><div>確認</div></div></div>';
    sy_print_foot();
}
function sy_print_due(?array $c): void
{
    sy_print_head('期限の一覧｜' . SY_NAME, 'A4');
    echo '<div class="sheet"><h1>社用車の期限の一覧</h1><div class="meta"><span>' . h($c ? $c['name'] : 'すべての取引先') . '</span><span>' . h(SY_ORG_NAME) . '</span><span>印刷した日 ' . h(sy_wareki(sy_today())) . '</span></div>' . sy_due_tables(sy_dues($c ? (int)$c['id'] : null), !$c) . '</div>';
    sy_print_foot();
}
function sy_print_vehicles(?array $c): void
{
    $vs = sy_all('SELECT * FROM vehicles WHERE ' . sy_active('retired_on') . ($c ? ' AND company_id = ' . (int)$c['id'] : '') . ' ORDER BY company_id, plate');
    sy_print_head('車両の一覧｜' . SY_NAME, 'A4 landscape');
    echo '<div class="sheet"><h1>社用車の一覧</h1><div class="meta"><span>' . h($c ? $c['name'] : 'すべての取引先') . '・' . count($vs) . '台</span><span>' . h(SY_ORG_NAME) . '</span><span>印刷した日 ' . h(sy_wareki(sy_today())) . '</span></div><table><tr>' . ($c ? '' : '<th>取引先</th>') . '<th>登録番号</th><th>区分・車名</th><th>使用の本拠</th><th>車検の満了</th><th>次の定期点検</th><th>任意保険（満期）</th><th>リース（満了）</th></tr>';
    foreach ($vs as $v) echo '<tr>' . ($c ? '' : '<td>' . h(sy_name('companies', (int)$v['company_id'])) . '</td>') . '<td class="d">' . h($v['plate']) . '</td><td>' . h(sy_kind_name((string)$v['kind'])) . '<br>' . h($v['model']) . '</td><td>' . h(sy_name('bases', (int)$v['base_id'])) . '</td><td class="d">' . h($v['shaken_until']) . '</td><td class="d">' . h(sy_tenken_next($v)) . '</td><td>' . h($v['ins_company']) . '<br>' . h($v['ins_until']) . '</td><td>' . h($v['lease_company']) . '<br>' . h($v['lease_until']) . '</td></tr>';
    echo '</table></div>';
    sy_print_foot();
}
