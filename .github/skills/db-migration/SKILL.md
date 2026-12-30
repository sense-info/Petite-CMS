---
name: db-migration
description: Use when analyzing a legacy MySQL or MariaDB dump, preparing an F3CMS database migration SQL, or rehearsing and validating migration of an existing site.
disable-model-invocation: true
argument-hint: "Provide the legacy dump, destination and requested migration scope"
---
# F3CMS 資料庫移植

以本 skill 協助分析舊站、產生及驗證升級 SQL；不要因載入 skill 就連線、修改或切換正式資料庫。

## 依據與邊界

- 先讀使用者指定的舊 dump，再讀 [init.sql](../../../document/schema/init.sql)、[251208.sql](../../../document/schema/251208.sql)、[261016.sql](../../../document/schema/261016.sql)，核對實際部署版本及相關模組 Feed／查詢。新 schema 不一定等於單一檔案，不能只比欄位名稱。
- 以 [LLM DBA Guide](../../../document/guides/llm_dba_guide.md)、[SD Conventions](../../../document/guides/sd_conventions.md) 決定實體歸屬及 SQL 交付位置。共用 DBA 執行 SQL 放在 `document/schema/YYMMDD.sql`；租戶專屬升級 SQL 放在 `www/_schema/`，明確標示目標租戶及執行邊界，不將多個租戶的腳本串成一個可誤執行的檔案。租戶 SQL 預設不由 Git 追蹤，須另行安排受控保存與交付。
- [合成範例](examples/)僅示範流程，所有表與資料均為虛構，不代表任何站點或 F3CMS 的實際 schema。舊資料是否清空、分類對應、預設資料、表是否為空、欄位改名與媒體語言均須逐站確認，不可直接套用範例。
- 以舊資料為主並保留 ID、舊表、舊欄位、關聯及值；刪除、覆寫、改名或改值需明確授權並保留必要的原值／對照。保留舊欄位不代表新欄位可以缺少；記錄有意保留的 schema 差異。若目的地已有資料，先確認是原地升級副本或合併；ID 衝突時須設計完整映射，不可假設 ID 相同即實體相同。
- 欄位／表語意、語言碼、ID 關聯、NULL 轉換、enum、預設分類、欄位長度、排程、登入或資料刪除有歧義時，先向使用者確認，不以預設值掩蓋未知。schema-only dump 無法證明表為空；任何此類前提必須在 SQL 前置檢查中驗證。
- 使用 Docker 作為驗證基準；`.env` 是既有資料庫設定來源，不猜測或輸出憑證。停用演練環境寫入、排程與通知，將測試限定在隔離副本或合成資料。保護備份、個資與 token；不要將資料列、密碼或備份內容印入一般日誌或提交至版本庫。

## 執行順序

1. **盤點**：確認來源是否含資料、來源與目標的資料庫版本、SQL mode、時區、字元集、schema 版本及資料量。分類為舊站專有、共用、僅新站有；比對欄位、型別、空值、預設、auto increment、enum、索引、唯一鍵、外鍵、觸發器及視圖。資料缺席時明說，不能稱為已完成實際資料驗證。
2. **映射**：逐實體列出來源、目的、欄位及轉換、ID／多型關聯、預設／種子資料、排程、檔案與 URL、保留或刪除、阻擋條件。確認欄位及 enum 有同樣意義才轉換，不依名稱猜測。遇到未確認項目先停下詢問。
3. **產生 SQL**：基於實際舊 schema 而非照抄前一站。使用明確欄位、可稽核的映射與前置檢查；檢查來源版本、預期表及欄位、重跑、未知 enum、非正數 auto increment ID、NULL、長度與 collation 唯一鍵衝突等適用風險。保留額外舊 enum 和欄位時，也要驗證新程式可新增資料。必要種子資料僅在使用者確認且無衝突後加入；保留既有設定與排程，不自動啟用新排程。
4. **演練**：先備份並驗證還原，使用合成資料的隔離 Docker，再用具存取控制的真實備份副本演練。測試正向、空表、NULL、衝突、重跑、ID／關聯、文字與排序；每個前置失敗應在破壞性變更前停止。`CREATE ROUTINE` 等權限及可能殘留的 procedure 要明確說明。
5. **對帳**：逐表比較舊資料的數量與值／摘要、ID、關聯、語言、狀態、時間及使用者核准的變更；比較新 schema 全部表、欄位、型別、預設、索引及明確列出的例外。合併時使用映射或批次紀錄，不以整表筆數作為唯一證據。確認舊檔案、HTML 連結、排程與前後台功能。
6. **交付**：提供 SQL、站點專屬執行／回復說明、已測試環境與案例、未驗證項目。正式切換需另行取得授權、停寫並取得最終一致快照；開放新站寫入後要先保存新增資料並決定回補策略。

### 必守安全閘門

- `init.sql` 有 `DROP TABLE`、初始資料及已知 Draft 定義語法問題；`251208.sql` 可能重複新增欄位，`261016.sql` 會 `DROP TABLE tbl_post_term`。不要直接在既有庫串接執行；先核對版本，在獨立測試基準修正並驗證。
- MySQL 8 的 `utf8mb4_0900_ai_ci` 不一定可在專案 MariaDB 10.4 匯入。不要直接匯入不相容 dump，或盲目替換真實資料／collation；先在相容環境還原，制定轉換、檢查唯一鍵及字元，使用合成 fixture 演練。
- DDL 會隱含提交；`ROLLBACK` 不能保證回復 schema。不得用 `--force`、`INSERT IGNORE`、`REPLACE` 或關閉嚴格檢查掩蓋衝突。失敗即停止，從已驗證備份還原新副本，勿在半成品上重跑。
- 不直接對正式庫或已存在資料的目標執行初始化／升級。確認連線與備份，即使容器名稱或 `.env` 看似正確，也不代表是隔離環境。

## 工具指令

以下路徑從 repo 根目錄執行。範例中的名稱與檔案路徑是佔位符，須依使用者指定與已驗證的隔離環境替換。

### 1. 唯讀盤點

```sh
# 只列結構語句，不列出可能含個資的 INSERT 資料。
rg -n '^\s*(CREATE TABLE|CREATE DATABASE|ALTER TABLE|DROP TABLE|USE )' tmp/legacy.sql
# 計數是 INSERT/REPLACE 語句行數，不是資料列數；0 不能排除其他載入格式。
rg -c '^\s*(INSERT|REPLACE|LOAD DATA)\b' tmp/legacy.sql
rg -n '^\s*(CREATE TABLE|ALTER TABLE|DROP TABLE)' document/schema/*.sql
```

使用既有容器前，確認它指向允許唯讀盤點的資料庫；此命令不會建立隔離資料庫：

```sh
docker exec mariadb_pcms sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysql --default-character-set=utf8mb4 -u "$MYSQL_USER" "$MYSQL_DATABASE" -e "SELECT DATABASE(), VERSION(), @@sql_mode, @@time_zone;"'
```

實際結構以 `SHOW CREATE TABLE` 和 `information_schema` 為準；不要只用正規表示式解析任意 dump。下列查詢只讀 metadata，僅適用來源與參考 schema 在**同一個已確認的伺服器**；兩者不同伺服器時分別擷取 metadata 再比較，不要假定可跨伺服器 JOIN。

```sql
SET @src = 'legacy_copy';
SET @dst = 'target_reference';

SELECT s.table_name, s.column_name,
       s.column_type AS old_type, t.column_type AS new_type,
       s.is_nullable AS old_null, t.is_nullable AS new_null,
       s.column_default AS old_default, t.column_default AS new_default,
       s.character_set_name AS old_charset, t.character_set_name AS new_charset,
       s.collation_name AS old_collation, t.collation_name AS new_collation,
       s.extra AS old_extra, t.extra AS new_extra
FROM information_schema.columns s
LEFT JOIN information_schema.columns t
  ON t.table_schema = @dst AND t.table_name = s.table_name AND t.column_name = s.column_name
WHERE s.table_schema = @src
  AND (t.column_name IS NULL OR NOT (s.column_type <=> t.column_type)
       OR NOT (s.is_nullable <=> t.is_nullable) OR NOT (s.column_default <=> t.column_default)
       OR NOT (s.character_set_name <=> t.character_set_name)
       OR NOT (s.collation_name <=> t.collation_name) OR NOT (s.extra <=> t.extra))
UNION ALL
SELECT t.table_name, t.column_name, NULL, t.column_type, NULL, t.is_nullable,
       NULL, t.column_default, NULL, t.character_set_name, NULL, t.collation_name, NULL, t.extra
FROM information_schema.columns t
LEFT JOIN information_schema.columns s
  ON s.table_schema = @src AND s.table_name = t.table_name AND s.column_name = t.column_name
WHERE t.table_schema = @dst AND s.column_name IS NULL
ORDER BY table_name, column_name;

SELECT table_schema, table_name, index_name, non_unique, seq_in_index,
       column_name, sub_part, index_type
FROM information_schema.statistics
WHERE table_schema IN (@src, @dst)
ORDER BY table_schema, table_name, index_name, seq_in_index;
```

再用 `SHOW CREATE TABLE` 核對外鍵、約束、生成欄位與索引；逐表進行不洩露敏感值的筆數、NULL、超長、唯一鍵衝突及孤兒檢查。以上查詢輸出差異而非判斷語意，改名及刻意保留的欄位仍需對照映射。

### 2. 隔離 Docker 演練範例

以下僅可使用已審核的**合成**來源 schema／資料 fixture 和獨立參考 schema，不能把真實備份放入無密碼測試容器。下列路徑指向本 skill 的虛構範例，可直接演練；執行實際任務時，須換成依該任務製作的合成 fixture、已驗證目標 schema、升級 SQL 與 assertions，不可將範例 schema 當成實際 F3CMS schema。

`TEST_CHECKS` 須比對 `legacy_before`、升級後 `legacy_copy`、`target_reference` 的 schema、資料與關聯，失敗須用 SQL 錯誤讓 client 以非零狀態結束；不能只輸出 `SELECT` 結果就當通過。在獨立的 Bash 程序中整段執行；先確認本機已有專案 compose 使用的 MariaDB image，容器不公開埠、不掛載共用資料卷，離開時只移除本次建立的容器。實際任務的 `TEST_REFERENCE_SCHEMA` 必須是在隔離環境已校正並驗證的新 schema，不能直接使用有破壞性或語法問題的原始初始化檔。

```sh
set -eu
TEST_OLD_FIXTURE='.github/skills/db-migration/examples/legacy.sql'
TEST_REFERENCE_SCHEMA='.github/skills/db-migration/examples/target.sql'
TEST_CHECKS='.github/skills/db-migration/examples/check.sql'
UPGRADE_SQL='.github/skills/db-migration/examples/upgrade.sql'
test -f "$TEST_OLD_FIXTURE"
test -f "$TEST_REFERENCE_SCHEMA"
test -f "$TEST_CHECKS"
test -f "$UPGRADE_SQL"
docker image inspect mariadb:10.4.6 >/dev/null
TEST_CONTAINER=$(docker run --rm -d --network none -e MYSQL_ALLOW_EMPTY_PASSWORD=1 mariadb:10.4.6)
trap 'docker rm -f "$TEST_CONTAINER" >/dev/null' EXIT
for attempt in $(seq 1 60); do
  if docker exec "$TEST_CONTAINER" mysqladmin ping --silent >/dev/null 2>&1; then break; fi
  sleep 1
done
docker exec "$TEST_CONTAINER" mysqladmin ping --silent >/dev/null
docker exec "$TEST_CONTAINER" mysql -uroot -e 'CREATE DATABASE legacy_before; CREATE DATABASE legacy_copy; CREATE DATABASE target_reference;'
docker exec -i "$TEST_CONTAINER" mysql --default-character-set=utf8mb4 -uroot legacy_before < "$TEST_OLD_FIXTURE"
docker exec -i "$TEST_CONTAINER" mysql --default-character-set=utf8mb4 -uroot legacy_copy < "$TEST_OLD_FIXTURE"
docker exec -i "$TEST_CONTAINER" mysql --default-character-set=utf8mb4 -uroot target_reference < "$TEST_REFERENCE_SCHEMA"
docker exec -i "$TEST_CONTAINER" mysql --default-character-set=utf8mb4 -uroot legacy_copy < "$UPGRADE_SQL"
docker exec -i "$TEST_CONTAINER" mysql --default-character-set=utf8mb4 -uroot legacy_copy < "$TEST_CHECKS"
```

可將上面的 metadata 查詢與針對 fixture 的資料／關聯 assertions 納入 `TEST_CHECKS`，以 `SIGNAL SQLSTATE` 等方式對差異報錯；已核准的 schema 例外必須明列。另以新的隔離庫逐一測試阻擋條件；確認錯誤訊息、資料與 DDL 未變。測試重跑須確認是預期前置檢查拒絕，而非任意錯誤；若腳本不支援重跑，從原始 fixture 重建。測試 reference schema 的任何修正只可發生在隔離副本，並記錄修正內容。

結束後對真實資料僅在經授權、已驗證備份且存取受控的隔離副本演練；合成測試與實際資料驗證需分開回報。

使用者任務：

{{input}}
