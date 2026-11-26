<?php
/**
 * PHPのページ全部で、AI・検索エンジンのクローラーの訪問をサーバー側で記録する（ページを1つずつ直さなくてよい）。
 *
 * PHP の auto_prepend_file で、すべての PHP のページの最初に読み込ませる。
 *   - FastCGI / CGI で動くサーバー（多くのレンタルサーバー）: 公開フォルダの .user.ini に
 *       auto_prepend_file = "/（サーバー上の絶対パス）/ktrackgeo_bot_prepend.php"
 *   - Apache のモジュール（mod_php）で動くサーバー: .htaccess に
 *       php_value auto_prepend_file "/（サーバー上の絶対パス）/ktrackgeo_bot_prepend.php"
 * 人は各ページの計測タグで記録されるので、ここでは数えない（二重に数えないため）。
 * 自分で ktrackgeo.php を require しているページとは include_once で同じファイルになるので、二重にはならない。
 * UA が空の要求（自社のサーバー間の呼び出しなど）は数えない。静的HTMLは ktrackgeo_bot_gate.php の担当。
 * PHP 5.x でも動く構文だけを使う。
 */
$__ktg_ua = strtolower((string)(isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : ''));
$__ktg_sc = basename((string)(isset($_SERVER['SCRIPT_FILENAME']) ? $_SERVER['SCRIPT_FILENAME'] : ''));
if ($__ktg_ua !== ''
    && preg_match('/bot|crawl|spider|slurp|chatgpt-user|perplexity|claude-user|claude-web|google-extended|bytespider|meta-externalagent|duckassist|mistralai/', $__ktg_ua)
    && strpos($__ktg_sc, 'ktrackgeo') !== 0 && strpos($__ktg_sc, 'kseo') !== 0
    && is_file(__DIR__ . '/ktrackgeo.php')) {
    @include_once __DIR__ . '/ktrackgeo.php';
}
unset($__ktg_ua, $__ktg_sc);
