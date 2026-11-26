<?php
/**
 * 静的HTMLのサイトで、AI・検索エンジンのクローラーの訪問を記録する入口。
 *
 * AIのクローラー（GPTBot・ChatGPT-User・ClaudeBot など）は JavaScript を実行しないので、
 * ページに貼った計測タグ（ktrackgeo.php?url=…）では記録に残らない。
 * そこで、.htaccess の書き換えで「クローラーが .html を開いたときだけ」ここに回し、
 * ktrackgeo.php を読み込んで1件記録してから、元の HTML をそのまま返す。
 * 人のアクセスはここを通らない（表示の速さも、計測タグの記録も今までどおり）。
 *
 * 設置: このファイルを ktrackgeo.php と同じフォルダに置き、サイトの一番上の .htaccess に
 *       htaccess-bot-gate.example の書き換えを足す（INSTALL.md「静的HTMLのサイトでAIクローラーを測る」）。
 * PHP 5.x でも動く構文だけを使う。
 */

// 返してよいのは、サイトの公開フォルダ（DocumentRoot）の中の .html／.htm だけ
$root = realpath(isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '' ? $_SERVER['DOCUMENT_ROOT'] : dirname(__DIR__));
$path = rawurldecode((string)parse_url((string)(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/'), PHP_URL_PATH));
$f = realpath($root . $path);
if ($f !== false && is_dir($f)) { $f = realpath(rtrim($f, '/') . '/index.html'); }
if ($root === false || $f === false || strpos($f, $root . DIRECTORY_SEPARATOR) !== 0 || !preg_match('/\.html?$/i', $f) || !is_file($f)) {
    header('HTTP/1.1 404 Not Found');
    exit;
}

// 読み込むだけで、元の URL・参照元・UA をサーバー側で1件記録する（ktrackgeo.php の (A)）
@include_once __DIR__ . '/ktrackgeo.php';

$mt = filemtime($f);
header('Content-Type: text/html; charset=UTF-8');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mt) . ' GMT');
if (isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) && strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']) >= $mt) {
    header('HTTP/1.1 304 Not Modified');
    exit;
}
header('Content-Length: ' . filesize($f));
if ((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET') !== 'HEAD') { readfile($f); }
