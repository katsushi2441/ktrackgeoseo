<?php
/**
 * Kurage Track & GEO & SEO（ktrackgeoseo）— MCP サーバー（手元の PC に置くブリッジ・1ファイル・依存ライブラリなし・2026-12-05）。
 *
 * サーバーに置いた ktrackgeoseo.php の AI の窓口（?api=mcp）を、HTTPS 越しに Claude Code / Claude Desktop / Codex などの AI につなぐ。
 * AI は読むだけ：保存された診断の結果（SEO・AEO・GEO の点数と直すこと）と、計測の集計（AIクローラー・検索エンジン・人の訪問）。
 * 新しい診断をかける・設定を変える口は無い。呼び出しはサーバーの ktgs_data/api_log.jsonl に残る。
 *
 * サーバー側の準備: ktrackgeoseo_config.php に合言葉を入れる（未定義・空なら窓口は閉じている）
 *   define('KTGS_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
 *
 * 手元の PC での登録（Claude Code）:
 *   claude mcp add ktrackgeoseo \
 *     -e KTGS_URL=https://example.co.jp/seo/ktrackgeoseo.php \
 *     -e KTGS_TOKEN=（サーバーに入れた合言葉） \
 *     -- php /path/to/ktrackgeoseo_mcp.php
 *
 * AI の名前を記録に残すとき: KTGS_AGENT=Claude
 * プロトコル: MCP stdio transport（JSON-RPC 2.0・1行1メッセージ）。
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$URL = (getenv('KTGS_URL') ? getenv('KTGS_URL') : '');
$TOKEN = (getenv('KTGS_TOKEN') ? getenv('KTGS_TOKEN') : '');
$AGENT = (getenv('KTGS_AGENT') ? getenv('KTGS_AGENT') : 'AI');

if ($URL === '' || $TOKEN === '') {
    fwrite(STDERR, "KTGS_URL と KTGS_TOKEN を環境変数で渡してください。\n例: claude mcp add ktrackgeoseo -e KTGS_URL=https://example.co.jp/seo/ktrackgeoseo.php -e KTGS_TOKEN=xxxx -- php " . __FILE__ . "\n");
    exit(1);
}
if (stripos($URL, 'https://') !== 0 && stripos($URL, 'http://127.0.0.1') !== 0 && stripos($URL, 'http://localhost') !== 0) {
    fwrite(STDERR, "KTGS_URL は https:// で指定してください（合言葉が平文で流れるため）。\n");
    exit(1);
}

function ktgs_bridge_api($cmd, $args)
{
    $ch = curl_init($GLOBALS['URL'] . (strpos($GLOBALS['URL'], '?') === false ? '?' : '&') . 'api=mcp');
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(array('cmd' => $cmd, 'args' => $args ? $args : new stdClass(), 'agent' => $GLOBALS['AGENT']), JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'X-KTGS-Token: ' . $GLOBALS['TOKEN']),
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
    ));
    $body = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false) { return array(false, 'サーバーにつながりません: ' . $err); }
    $j = json_decode((string)$body, true);
    if (!is_array($j)) { return array(false, 'API の応答が JSON ではありません（HTTP ' . $code . '）。KTGS_URL が ktrackgeoseo.php を指しているか、設定に KTGS_API_TOKEN があるかを確かめてください。'); }
    if (empty($j['ok'])) { return array(false, isset($j['error']) ? (string)$j['error'] : 'エラー（HTTP ' . $code . '）'); }
    return array(true, json_encode($j['result'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

function ktgs_schema_($props, $req = array()) { return array('type' => 'object', 'properties' => $props ? $props : new stdClass(), 'required' => $req); }
function ktgs_s($d) { return array('type' => 'string', 'description' => $d); }
$TOOLS = array(
    array('name' => 'seo_results', 'description' => '保存されている診断の一覧（新しい順）。URL・診断日時・SEO（Google検索）・AEO（AIの回答への引用）・GEO（AI検索に読まれるか）の点数（各100点）。', 'inputSchema' => ktgs_schema_(array('limit' => array('type' => 'integer', 'description' => '件数（既定30・最大200）')))),
    array('name' => 'seo_result', 'description' => '診断1件の中身。SEO のカテゴリ別の点と指摘（重い順・対象ページ・実測・対応）、AEO の観点別の点と直すこと、GEO の観点別の点と直すこと（効果の大きい順）。', 'inputSchema' => ktgs_schema_(array('url' => ktgs_s('診断した URL（seo_results の url）')), array('url'))),
    array('name' => 'seo_crawlers', 'description' => '計測の集計。GPTBot・ClaudeBot・PerplexityBot などの AI クローラーの訪問数と最後に来た日時、AI がよく読むページ、検索エンジン、人の流入元。', 'inputSchema' => ktgs_schema_(array('days' => array('type' => 'integer', 'description' => '何日分（既定30・最大365）')))),
);
$MAP = array('seo_results' => 'results', 'seo_result' => 'result', 'seo_crawlers' => 'crawlers');

function ktgs_reply($id, $result) { fwrite(STDOUT, json_encode(array('jsonrpc' => '2.0', 'id' => $id, 'result' => $result), JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }
function ktgs_reply_err($id, $code, $msg) { fwrite(STDOUT, json_encode(array('jsonrpc' => '2.0', 'id' => $id, 'error' => array('code' => $code, 'message' => $msg)), JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') { continue; }
    $m = json_decode($line, true);
    if (!is_array($m)) { ktgs_reply_err(null, -32700, 'Parse error'); continue; }
    $id = isset($m['id']) ? $m['id'] : null;
    $method = isset($m['method']) ? (string)$m['method'] : '';
    if ($id === null) { continue; }
    switch ($method) {
        case 'initialize':
            ktgs_reply($id, array('protocolVersion' => isset($m['params']['protocolVersion']) ? (string)$m['params']['protocolVersion'] : '2025-06-18', 'capabilities' => array('tools' => new stdClass()),
                'serverInfo' => array('name' => 'ktrackgeoseo', 'version' => '1.0.0'),
                'instructions' => 'Kurage Track & GEO & SEO（SEO・AEO・GEO の診断と AI クローラーの計測）を読むだけの窓口です。保存された診断の点数と直すこと、AI クローラーが実際に来ているかを読んで、次に直すページと直し方を考えるのに使います。新しい診断をかける・設定を変えることはできません。呼び出しはサーバーに記録されます。'));
            break;
        case 'ping': ktgs_reply($id, array()); break;
        case 'tools/list': ktgs_reply($id, array('tools' => $TOOLS)); break;
        case 'tools/call':
            $name = isset($m['params']['name']) ? (string)$m['params']['name'] : '';
            $args = isset($m['params']['arguments']) ? (array)$m['params']['arguments'] : array();
            if (!isset($MAP[$name])) { ktgs_reply($id, array('content' => array(array('type' => 'text', 'text' => 'この道具は使えません: ' . $name)), 'isError' => true)); break; }
            list($ok, $text) = ktgs_bridge_api($MAP[$name], $args);
            ktgs_reply($id, array('content' => array(array('type' => 'text', 'text' => $text)), 'isError' => !$ok));
            break;
        default: ktgs_reply_err($id, -32601, 'Method not found: ' . $method);
    }
}
