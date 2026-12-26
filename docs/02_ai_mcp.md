# AI のつなぎ方（MCP）

Claude Code・Claude Desktop・Codex などから台帳を読めます。AI ができる書き込みは、点検の記録と、報告書のまとめの**下書き**だけです。下書きは、人が画面で確かめるまで、期限・報告書・手入れの一覧に入りません。お客様・場所・木の登録、変更、削除はできません。設定しなければ窓口は閉じています。

## 窓口から出さないもの

お客様の電話・メール・住所と窓口の人、場所の住所、社内のメモ、現場への連絡、写真と書類、使う人の一覧。

## サーバー側

```php
define('JM_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
```

窓口は `kjumoku.php?api=mcp`、合言葉は `X-KJUMOKU-Token` の見出しで送ります。同じ接続元から10分に10回まちがえると、しばらく止まります。

## 手元の PC（Claude Code の例）

```sh
claude mcp add kjumoku \
  -e KJUMOKU_URL=https://example.co.jp/jumoku/kjumoku.php \
  -e KJUMOKU_TOKEN=（サーバーに入れた合言葉） \
  -- php /path/to/kjumoku_mcp.php
```

URL は https にしてください。手元の PC にも PHP（curl の拡張つき）が要ります。

| 名前 | 内容 |
|---|---|
| `jm_summary` | 概要（過ぎた・近い・未確認の木、終わっていない手入れ、診断待ち、返事待ち） |
| `jm_sites` / `jm_trees` / `jm_tree` | 場所／場所の木の一覧／1本の木の点検と手入れの履歴 |
| `jm_due` | 期限を過ぎた・近い・未確認の木 |
| `jm_works` | 手入れと対応 |
| `jm_report` | 期間の報告書の材料 |
| `jm_draft_inspection` | 点検の記録の下書き |
| `jm_draft_report` | 報告書のまとめの下書き |
| `jm_rules` | 決まり・確かめる先・条文の版と出どころ |

使い方の例：「来月までに点検が要る木を場所ごとに並べて」「12月の点検から、報告書のまとめを下書きして」

お客様の名前・場所の名前・点検の中身が AI のサービスに送られます。使う前に、会社の決まりとお客様との約束を確かめてください。
