# 設置手順

**AIエージェント（Claude Code / Codex など）に、このファイルと `skills/` を渡してください。**
手順を読んで設置まで進めます。ご自身で進める場合は以下のとおりです。

## 1. ファイルを上げる

サイトと同じサーバーに、FTPで `public/` の中身を置きます。

```
ktrackgeoseo.php          入口（URLを入れて診断する画面）
kseo.php                  SEO診断（単独の画面としても使えます）
ktrackgeo.php             計測（人とAIクローラーの訪問を記録）
ktrackgeo_dashboard.php   計測の画面
ktrackgeo_bot_gate.php    静的HTMLを読みに来たAIクローラーを記録する（.htaccess から呼ばれる）
ktrackgeo_bot_prepend.php PHPのページ全部でAIクローラーを記録する（auto_prepend_file）
htaccess-bot-gate.example 上の書き換えの見本（サイトの .htaccess に足す。このファイル自体は置かなくてよい）
ktrackgeoseo_aeo.php      AEO診断
ktrackgeoseo_api.php      AI の窓口（MCP・読むだけ。KTGS_API_TOKEN を入れるまで閉じている）
ktrackgeo_geo.php         GEO診断
kseo_data/.htaccess       ← 忘れると診断結果が外から読めます
ktg_data/.htaccess        ← 忘れるとログが外から読めます
ktgs_data/.htaccess       ← 忘れると診断結果が外から読めます
```

## 2. 設定ファイルを作る

3つの `*.example` をコピーして、`.example` を外した名前にします。

- `ktrackgeoseo_config.php` … 入口の設定（画面の題名・パスワード・巡るページ数・回数の上限）
- `kseo_config.php` … SEO診断の細かい設定
- `ktrackgeo_config.php` … 計測の設定。**`KTG_OWN_HOSTS` は必ず自社のホスト名に**

**社外から見える場所に置くなら、パスワードを設定してください。**

```
php scripts/make_password_hash.php 'パスワード'
```

出た文字列を `KTGS_PASSWORD_HASH`（と `KSEO_PASSWORD_HASH`・`KTG_PASSWORD_HASH`）に貼ります。

## 3. 計測を入れる（任意・AIクローラーを測るなら必須）

人のアクセスは各ページの `</head>` 直前のタグで記録します。
AIクローラー（GPTBot・ChatGPT-User・ClaudeBot など）は JavaScript を実行しないので、サーバー側で記録します。

- **静的HTMLのサイト**: `ktrackgeo_bot_gate.php` を置き、サイトの一番上の `.htaccess` に `htaccess-bot-gate.example` の書き換えを足す。クローラーが `.html` を開いたときだけ記録してから元の HTML を返す（人は通らない）
- **PHPのサイト**: ページの一番上に `<?php require_once __DIR__ . '/ktrackgeo.php'; ?>`、または `ktrackgeo_bot_prepend.php` を `auto_prepend_file` で全ページに読み込ませる

手順と確認（クローラーのふりをした curl）は `skills/ktrackgeo-install/SKILL.md` の手順5を見てください。

## 3.5 AI から読む（MCP・任意）

`ktrackgeoseo_config.php` に `define('KTGS_API_TOKEN', '…');`（`php -r "echo bin2hex(random_bytes(32));"` で作った32字以上）を入れ、AI を使う PC に `public/ktrackgeoseo_mcp.php` を置いて登録します（サーバーには置かなくてよい）。

```
claude mcp add ktrackgeoseo -e KTGS_URL=https://（サイト）/ktrackgeoseo.php -e KTGS_TOKEN=（合言葉） -- php /path/to/ktrackgeoseo_mcp.php
```

AI は保存された診断の結果と計測の集計を読むだけで、新しい診断をかける・設定を変えることはできません。

## 4. 確認

1. `https://（サイト）/ktrackgeoseo.php` を開き、自社のURLを入れて「診断する」→ SEO・AEO・GEOの3つの点が出る
2. 「診断書（Markdown）をダウンロード」でファイルが保存される
3. `https://（サイト）/ktrackgeo.php?dashboard=1` が開く
4. `https://（サイト）/kseo_data/`・`/ktg_data/`・`/ktgs_data/` が **403 か 404**（中身が見えたら手順1をやり直す）
