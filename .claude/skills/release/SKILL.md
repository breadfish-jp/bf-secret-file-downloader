---
name: release
description: BF Secret File Downloader の新しいバージョンを WordPress.org に出す手順。バージョンの更新、翻訳ファイル、PR、配布用 ZIP、SVN の trunk とタグ、公開後の確かめ方、脆弱性の報告を受けて出す場合の報告者への連絡とクレジットまでを扱う。「リリースして」「x.y.z を出して」「WordPress.org に反映して」などのときに使う。
---

# リリースの手順

WordPress.org の SVN にコミットすると、すぐに公開される。取り消しは利かないので、手順 6 の `svn status` と差分の確認を飛ばさない。

## 1. 修正を確かめる

- `composer test` で全テストが通ることを確かめる
- 動きを実際の WordPress で確かめるときは、末尾の「Playground での確かめ方」を使う

## 2. バージョンを上げる

次の 5 か所をそろえる。

- `bf-secret-file-downloader.php` のヘッダーの `Version:`
- 同じファイルの定数 `BF_SECRET_FILE_DOWNLOADER_VERSION`
- `package.json` の `version`
- `readme.txt` の `Stable tag:`
- `readme.txt` の `== Changelog ==` の先頭に `= x.y.z =` と変更点、`== Upgrade Notice ==` の先頭に `= x.y.z =` と一文

changelog は英語で、`* [ Bug Fix ]`・`* [ Spec Change ]`・`* [ Security Fix ]` の形で書く。脆弱性の修正では、何を直したかは書くが、攻撃の手順までは書かない。

## 3. 翻訳ファイルを作り直す

```bash
npm run i18n:prepare   # pot を作り、ja.po に反映する
npm run i18n:compile   # ja.mo を作る
npm run i18n:check     # 未翻訳の件数を表示する
```

`git diff languages/` で `msgid` の増減を見る。新しい文字列があれば ja.po に訳を入れてから `npm run i18n:compile` をやり直す。日付と参照行番号だけの変更なら、そのままコミットしてよい。

## 4. コミットして PR をマージする

- コミットのメッセージは `release: バージョン x.y.z として整える`
- PR を作り、マージコミットでマージする（`gh pr merge <番号> --merge`）
- GitHub のリポジトリは公開されている。脆弱性の修正では、PR を作ってからリリースまでの間を空けない

## 5. 配布用 ZIP を作る

master を最新にしてから実行する。

```bash
git switch master && git pull
npm run release
```

バージョンの整合チェックにエラーや警告が出ないこと、`dist/bf-secret-file-downloader-x.y.z.zip` ができることを確かめる。ZIP に入るファイルは `scripts/lib/build-zip.js` の `INCLUDE` で決まっている。

## 6. SVN の trunk に反映し、タグを作る

手元に SVN の作業フォルダは置いていない。毎回、一時フォルダ（Claude Code ならスクラッチパッド）に取り出す。SVN のログイン情報（ユーザー名 `breadfish`）はこの Mac に保存されている。

```bash
W=<一時フォルダ>
mkdir -p $W/zip
unzip -q dist/bf-secret-file-downloader-x.y.z.zip -d $W/zip
svn co -q https://plugins.svn.wordpress.org/bf-secret-file-downloader/trunk $W/trunk
rsync -a --delete --exclude=.svn $W/zip/bf-secret-file-downloader/ $W/trunk/
cd $W/trunk
svn status
```

- `svn status` に出るファイルが、今回変えたものだけかを確かめる。`svn diff readme.txt` でバージョンと changelog も見る
- 新しいファイル（`?`）は `svn add`、消えたファイル（`!`）は `svn rm` する
- 確かめたら、trunk のコミットとタグの作成を続けて行う

```bash
svn ci -m "Release x.y.z: <変更の要約>"
svn cp https://plugins.svn.wordpress.org/bf-secret-file-downloader/trunk \
       https://plugins.svn.wordpress.org/bf-secret-file-downloader/tags/x.y.z -m "Tag x.y.z"
```

## 7. 公開されたことを確かめる

```bash
curl -s "https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&slug=bf-secret-file-downloader" \
  | python3 -c 'import sys,json;d=json.load(sys.stdin);print(d["version"],d["download_link"])'
```

数分で新しいバージョンになる。

各サイトの「更新があります」の知らせ（update-check API）は、リリースから **24 時間** 出ない。WordPress.org が設けている待ち時間で、異常ではない（以前、1.0.2 のときに問い合わせて確かめた）。

## 8. リリースしたあとで readme を直すとき

changelog へのクレジットの追記や `Tested up to` の更新など、リリース後に `readme.txt` を直すときは、**trunk と `tags/x.y.z` の両方**を直す。WordPress.org のプラグインのページは、`Stable tag` が指すタグの readme を表示するため。git 側も同じ内容でコミットする。

## 脆弱性の報告を受けて出す場合

- 報告者には、リリースしたあとで次の内容を連絡する
  - 再現できたこと、直したバージョン
  - 追加の詳細があれば受け付けること、問題が残っていれば次のバージョンで直すこと
  - changelog にクレジットを載せたいので、名前をどう書くか（または載せないか）
- 返事が来たら、changelog の該当行の末尾に `(reported by 名前)` を足す（手順 8 のとおり、trunk とタグの両方）
- 報告の詳細を待たずに、こちらで再現と修正ができた時点でリリースしてよい。待つ間も、古いバージョンを使うサイトは危ないままになるため
- 権限をすり抜けられるなど脆弱性にあたる場合は、CVE の申請も検討する

メールの下書きで URL を書くときは、グローバルの CLAUDE.md の Gmail の決まり（`htmlBody` とアンカータグ）に従う。

## Playground での確かめ方

wp-env はこのリポジトリでは使えない（`npm run env:start` は無い）。WordPress Playground で修正前と修正後の WordPress を立てて比べる。

```bash
# 修正前のコードは git archive で取り出す
git archive master | tar -x -C <フォルダ>/bf-secret-file-downloader

npx -y @wp-playground/cli@latest server --workers=1 --port=9401 \
  --mount=<プラグインのフォルダ>:/wordpress/wp-content/plugins/bf-secret-file-downloader \
  --mount=<mu-plugins のフォルダ>:/wordpress/wp-content/mu-plugins \
  --blueprint=<blueprint.json>
```

- 初めて起動するときは WordPress 本体をダウンロードする。2 つを同時に起動すると、ダウンロードしたファイルを取り合って失敗するので、1 つ目の準備ができてから 2 つ目を起動する
- `--workers=1` にする。ワーカーが複数だと、リクエストごとにセッションが別になる
- Playground の既定のままでは、PHP のセッションが保存されない。mu-plugins に次のファイルを置き、保存先を変える

  ```php
  <?php
  @mkdir( '/tmp/sess', 0777, true );
  ini_set( 'session.save_path', '/tmp/sess' );
  ```

- 設定は Blueprint の `runPHP` で作る。ディレクトリ別の簡易認証のパスワードは、`FileListPage::encrypt_password()`（private）をリフレクションで呼んで暗号化する
- curl でパスワードを POST するときは `-G` を付けない（付けると POST の中身が URL に入る）。認証フォームの `_wpnonce` を先に取得して一緒に送る
