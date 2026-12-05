<?php
/**
 * Kurage Track & GEO & SEO — AI の窓口（MCP・読むだけ・2026-12-05）。
 * ktrackgeoseo.php?api=mcp に POST {cmd,args,agent}・ヘッダ X-KTGS-Token で呼ぶ（手元の ktrackgeoseo_mcp.php から）。
 * KTGS_API_TOKEN（32字以上）が ktrackgeoseo_config.php に無ければ閉じている（404）。
 * 読めるのは、保存された診断の結果（点数と直すこと）と、計測（ktrackgeo.php）のAIクローラー・検索エンジン・人の訪問の集計だけ。
 * 新しい診断をかける・設定を変える口は無い（診断は相手のサイトを読みに行くので、AI から勝手に走らせない）。
 * 呼び出しは ktgs_data/api_log.jsonl に残す。
 */
if (!function_exists('ktgs_load')) { http_response_code(404); exit; }

function ktgs_api_out(int $status, $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($status === 200 ? ['ok' => true, 'result' => $data] : ['ok' => false, 'error' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$tok = defined('KTGS_API_TOKEN') ? (string)KTGS_API_TOKEN : '';
if (strlen($tok) < 32) { ktgs_api_out(404, 'not found'); }
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { ktgs_api_out(405, 'POST で呼んでください'); }
$sent = (string)($_SERVER['HTTP_X_KTGS_TOKEN'] ?? '');
if ($sent === '' || !hash_equals($tok, $sent)) { usleep(300000); ktgs_api_out(401, 'トークンが違います'); }
$raw = (string)file_get_contents('php://input');
$in = strlen($raw) <= 20000 ? json_decode($raw, true) : null;
if (!is_array($in) || !is_string($in['cmd'] ?? null)) { ktgs_api_out(400, '{"cmd":…,"args":{…}} の JSON で送ってください'); }
$cmd = $in['cmd'];
$args = is_array($in['args'] ?? null) ? $in['args'] : [];
if (!in_array($cmd, ['results', 'result', 'crawlers'], true)) { ktgs_api_out(400, '使えるのは results・result・crawlers です'); }
@file_put_contents(ktgs_dir() . '/api_log.jsonl', json_encode(['at' => date('c'), 'agent' => mb_substr(preg_replace('/[\x00-\x1F\x7F]/', '', (string)($in['agent'] ?? '')), 0, 60),
    'cmd' => $cmd, 'url' => mb_substr((string)($args['url'] ?? ''), 0, 200)], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);

function ktgs_api_row(array $r): array
{
    [$s, $a, $g] = ktgs_scores($r);
    return ['url' => $r['url'], 'checked_at' => date('Y-m-d H:i', (int)$r['checked_at']), 'seo' => $s, 'aeo' => $a, 'geo' => $g];
}

if ($cmd === 'results') {
    $rows = [];
    foreach (glob(ktgs_dir() . '/r-*.json') ?: [] as $f) {
        $d = json_decode((string)file_get_contents($f), true);
        if (is_array($d) && isset($d['url'], $d['checked_at'])) { $rows[] = ktgs_api_row($d); }
    }
    usort($rows, fn($x, $y) => strcmp($y['checked_at'], $x['checked_at']));
    ktgs_api_out(200, array_slice($rows, 0, max(1, min((int)($args['limit'] ?? 30), 200))));
}

if ($cmd === 'result') {
    $url = trim((string)($args['url'] ?? ''));
    if (!preg_match('#^https?://#i', $url)) { ktgs_api_out(400, 'url は http(s):// から始まる、診断したページの URL です'); }
    $r = ktgs_load(ktgs_key($url));
    if (!$r) { ktgs_api_out(404, 'その URL の診断の結果はありません（画面から診断をかけてください）'); }
    $out = ktgs_api_row($r);
    $sev = ['critical' => 0, 'warning' => 1, 'info' => 2];
    if (empty($r['seo']['error'])) {
        $f = $r['seo']['findings'] ?? [];
        usort($f, fn($x, $y) => ($sev[$x['severity']] ?? 9) - ($sev[$y['severity']] ?? 9));
        $out['seo_categories'] = array_map(fn($c) => ['label' => $c['label'], 'score' => $c['score']], $r['seo']['score']['categories'] ?? []);
        $out['seo_fixes'] = array_map(fn($x) => ['severity' => $x['severity'], 'message' => $x['message'], 'page' => $x['url'], 'evidence' => $x['evidence'], 'action' => $x['action']], array_slice($f, 0, 15));
    } else { $out['seo_error'] = $r['seo']['error']; }
    if (!empty($r['aeo']) && empty($r['aeo']['error'])) {
        $out['aeo_metrics'] = [];
        foreach (ktgs_aeo_metric_labels() as $k => $label) { $out['aeo_metrics'][$label] = $r['aeo']['metrics'][$k]['score'] ?? null; }
        $out['aeo_fixes'] = $r['aeo']['recommendations'] ?? [];
    }
    if (empty($r['geo']['error'])) {
        $out['geo_categories'] = [];
        foreach (ktg_geo_categories() as $k => $label) { $out['geo_categories'][$label] = $r['geo']['categories'][$k] ?? 0; }
        $out['geo_fixes'] = $r['geo']['recommendations'] ?? [];
    }
    $out['note'] = '判定はすべて実測値にもとづく決定論的なチェックで、生成AIは使っていません。';
    ktgs_api_out(200, $out);
}

// crawlers: 計測の集計（人のIPは持っていない。訪問者は塩付きハッシュの先頭だけ）
if (!function_exists('ktg_aggregate')) { ktgs_api_out(404, '計測（ktrackgeo.php）が入っていません'); }
$days = max(1, min((int)($args['days'] ?? 30), 365));
$a = ktg_aggregate(strtotime('-' . $days . ' days'));
$top = function ($arr, $n) { return array_slice($arr, 0, $n, true); };
$pages = [];
foreach (array_slice($a['ai_pages'] ?? [], 0, 10, true) as $u => $n) { $pages[] = ['page' => $u, 'ai_visits' => $n]; }
ktgs_api_out(200, [
    'days' => $days,
    'visits' => $a['kinds'] ?? [],
    'ai_crawlers' => $top($a['ai'] ?? [], 15),
    'ai_last_seen' => $a['last_ai'] ?? [],
    'ai_top_pages' => $pages,
    'search_engines' => $top($a['search'] ?? [], 10),
    'referrers' => $top($a['refs'] ?? [], 10),
    'note' => 'visits は人（human）・AIクローラー（ai）・検索エンジン（search）・その他のボット（bot）の件数。AIクローラーは PHP 同梱か bot_gate で記録したときだけ数えられる（JSタグだけでは原理的に来ない）。',
]);
