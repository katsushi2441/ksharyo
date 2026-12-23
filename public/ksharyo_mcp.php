<?php
/**
 * Kurage 社用車台帳 — MCP サーバー（手元の PC に置くブリッジ・1ファイル・依存ライブラリなし）。
 *
 * サーバーに置いた ksharyo.php の AI の窓口（?api=mcp）を、HTTPS 越しに Claude Code / Claude Desktop / Codex などの AI につなぐ。
 * AI は読むだけ＋下書き：概要、期限、車両、運転者、アルコールチェックの記録、月次の報告、期限のお知らせのメールの下書き（送らない）、制度の決まり。
 * 登録・変更・削除はできない（決めるのは人）。
 *
 * サーバー側の準備: ksharyo_config.php に合言葉を入れる（未定義・空なら窓口は閉じている）
 *   define('SY_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
 *
 * 手元の PC での登録（Claude Code）:
 *   claude mcp add ksharyo \
 *     -e KSHARYO_URL=https://example.co.jp/sharyo/ksharyo.php \
 *     -e KSHARYO_TOKEN=（サーバーに入れた合言葉） \
 *     -- php /path/to/ksharyo_mcp.php
 *
 * プロトコル: MCP stdio transport（JSON-RPC 2.0・1行1メッセージ）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$URL = getenv('KSHARYO_URL') ?: '';
$TOKEN = getenv('KSHARYO_TOKEN') ?: '';

if ($URL === '' || $TOKEN === '') {
    fwrite(STDERR, "KSHARYO_URL と KSHARYO_TOKEN を環境変数で渡してください。\n例: claude mcp add ksharyo -e KSHARYO_URL=https://example.co.jp/sharyo/ksharyo.php -e KSHARYO_TOKEN=xxxx -- php " . __FILE__ . "\n");
    exit(1);
}
if (stripos($URL, 'https://') !== 0 && stripos($URL, 'http://127.0.0.1') !== 0 && stripos($URL, 'http://localhost') !== 0) {
    fwrite(STDERR, "KSHARYO_URL は https:// で指定してください（合言葉と台帳の情報が平文で流れるため）。\n");
    exit(1);
}

function sy_api(string $cmd, array $args): array
{
    $ch = curl_init($GLOBALS['URL'] . (strpos($GLOBALS['URL'], '?') === false ? '?' : '&') . 'api=mcp');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['cmd' => $cmd, 'args' => $args], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-KSHARYO-Token: ' . $GLOBALS['TOKEN']],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false) { return [false, 'サーバーにつながりません: ' . $err]; }
    $j = json_decode((string)$body, true);
    if (!is_array($j)) { return [false, 'API の応答が JSON ではありません（HTTP ' . $code . '）。KSHARYO_URL が ksharyo.php を指しているか確かめてください。']; }
    if (empty($j['ok'])) { return [false, (string)($j['error'] ?? 'エラー（HTTP ' . $code . '）')]; }
    return [true, json_encode($j['result'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)];
}

$S = fn(array $props, array $req = []) => ['type' => 'object', 'properties' => $props ?: new stdClass(), 'required' => $req];
$co = ['type' => 'integer', 'description' => '取引先の番号（sy_summary の companies の id）'];
$mo = ['type' => 'string', 'description' => '年月（例 2026-12）。省くと今月'];
$TOOLS = [
    ['name' => 'sy_summary', 'description' => '概要：取引先の一覧（id と名前）、使っている車両と運転者の数、期限が過ぎた・近い件数、安全運転管理者が足りない目安の本拠の数、今日のアルコールチェックの記録の数。', 'inputSchema' => $S([])],
    ['name' => 'sy_due', 'description' => '期限の一覧：車両の車検の満了・定期点検・任意保険・リース、運転者の免許証の有効期限、安全運転管理者の選任・解任の届出（15日以内）、検知器の交換・校正の目安、安全運転管理者が足りない本拠。取引先で絞れる。', 'inputSchema' => $S(['company_id' => $co])],
    ['name' => 'sy_vehicles', 'description' => '車両：登録番号・区分・車名と、車検・定期点検・保険・リースの日付と状態。', 'inputSchema' => $S(['company_id' => $co])],
    ['name' => 'sy_drivers', 'description' => '運転者：氏名・免許の種類・免許証の有効期限。', 'inputSchema' => $S(['company_id' => $co])],
    ['name' => 'sy_checks', 'description' => 'アルコールチェックの記録（取引先・月ごと）：日時・運転の前後・運転者・車両・確認した人・方法・検知器の使用・酒気帯びの有無・指示事項と、運転のあとの記録が無い日・検知器を使っていない件数・酒気帯び「あり」。', 'inputSchema' => $S(['company_id' => $co, 'month' => $mo], ['company_id'])],
    ['name' => 'sy_report', 'description' => '月次の報告（取引先・月ごと）：翌月末までの期限、この月の車検・点検・整備、免許の期限、安全運転管理者の状況、アルコールチェックの件数と漏れ。', 'inputSchema' => $S(['company_id' => $co, 'month' => $mo], ['company_id'])],
    ['name' => 'sy_draft_notice', 'description' => '取引先に送る「期限のお知らせ」のメールの下書き（件名と本文）を作る。送らない・台帳は変えない。人が確かめてから送る。', 'inputSchema' => $S(['company_id' => $co], ['company_id'])],
    ['name' => 'sy_rules', 'description' => '制度の決まり：安全運転管理者の台数（5台・乗車定員11人以上は1台・二輪0.5台）、副（20台ごと）、届出15日、アルコールチェックの記録の1年保存と施行日、車検と定期点検の周期、確かめた法令の版。', 'inputSchema' => $S([])],
];
$MAP = ['sy_summary' => 'summary', 'sy_due' => 'due', 'sy_vehicles' => 'vehicles', 'sy_drivers' => 'drivers', 'sy_checks' => 'checks', 'sy_report' => 'report', 'sy_draft_notice' => 'draft_notice', 'sy_rules' => 'rules'];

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
                'serverInfo' => ['name' => 'ksharyo', 'version' => '0.1.0'],
                'instructions' => 'Kurage 社用車台帳（自動車整備工場が取引先の社用車を預かる台帳：車検・定期点検・任意保険・リース、運転者の免許、安全運転管理者、アルコールチェックの記録）を読む窓口です。期限の近いものを洗い出す、取引先ごとの月次の報告を読む、期限のお知らせのメールの下書きを作る、といったことに使えます。台帳への登録・変更・削除はできず、下書きも送りません。期限と台数は条文の日数・台数から出した目安で、最終判断は車の使用者です。']);
            break;
        case 'ping': reply($id, []); break;
        case 'tools/list': reply($id, ['tools' => $TOOLS]); break;
        case 'tools/call':
            $name = (string)($m['params']['name'] ?? '');
            $args = (array)($m['params']['arguments'] ?? []);
            if (!isset($MAP[$name])) {
                reply($id, ['content' => [['type' => 'text', 'text' => 'この機能は使えません: ' . $name]], 'isError' => true]); break;
            }
            [$ok, $text] = sy_api($MAP[$name], $args);
            reply($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => !$ok]);
            break;
        default: reply_err($id, -32601, 'Method not found: ' . $method);
    }
}
