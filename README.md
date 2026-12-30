# Petite CMS 用微小的心力，放大網站的影響力

## 少即是多 = Petite CMS

Petite CMS 是一個效能卓越且安全可靠的多站式內容管理系統 (Multi-Site CMS)，將多語系、SEO、媒體管理、安全與效能等關鍵功能直接整合，搭配簡潔後台與多種部署選項，讓中小企業與個人創作者都能用最少心力、最短時間，輕鬆自行打造並維護高品質網站。

[前往官網](https://petite.pub/)

## Repo Split（Core + Multi-Site）

- 核心程式位於 `core/`，以 F3CMS 打造
- 範例站位於 `www/demo`
- Nginx 站點設定位於 `www/_infra/*.conf`
- 共用資料庫 schema 位於 `document/schema/`；租戶專屬異動 SQL 位於 `www/_schema/`

更多本機啟動與 Docker 操作請參考 [document/info.md](./document/info.md)。

## 同步至另一份 repo

```bash
bin/sync "/另一份/repo"                    # 預覽
bin/sync --apply "/另一份/repo"            # 確認預覽後同步
bin/sync --exclude '/bin/local-script' "/另一份/repo"
```

同步核心程式、`document/`（包含 `document/schema/`）、`README.md` 和 `bin/`，包括更新既有腳本；不刪除目的地多餘檔案。`www/`（包含租戶 SQL `www/_schema/`）、`core/config/`、`core/vendor/`、`.env`、`conf/`、資料庫及常見設定檔不在同步範圍；隱藏檔、`bin/sample_env` 和含主機設定的 `bin/rsync-upload-sync.sh` 也會排除。

腳本內的站點專屬設定無法自動辨識，請先檢查預覽，並使用可重複指定的 `--exclude` 排除其他客製檔案。為避免覆蓋連結或寫入連結指向的位置，目的地同步範圍內若含符號連結會停止執行。
