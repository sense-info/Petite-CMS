# MediaPartner 整合指南

## 目的

說明本端 `MPThelper` 實作的 F3CMS 用戶端契約、已知呼叫端，以及可由請求契約推得的遠端 F3CMS 服務模型。本文件會明確區分已確認的本端行為與遠端推測。

## 範圍

- 本端用戶端：`core/libs/MPThelper.php`
- MediaPartner gateway 下的遠端 HTTP endpoint
- 本端 Draft、Contact、Staff 整合
- 操作與安全限制

本文件不是遠端服務 API 規格；遠端實作不在此 repository 中。

## 設定

用戶端讀取以下 F3 設定鍵：

| 設定鍵 | 用途 |
|---|---|
| `mp.merchant` | 每個請求都會傳送的租戶／merchant 識別碼 |
| `mp.secret` | 用於請求 HMAC 簽章的金鑰 |
| `mp.channel_id` | Draft `ask` 請求所使用的 AI channel 識別碼 |

所有實際值必須位於未追蹤的設定中；基礎設定檔刻意保留空值。

## 已確認的本端請求契約

### 閘道選擇

- 預設 gateway：`https://qa.mediapartner.tw`
- 當 `APP_ENV` 為 `production` 時，實作會選用 `https://dev.mediapartner.tw`。

production 對應 dev 的行為是目前程式觀察結果。部署前應與服務擁有者確認，不應自行假設其合理性。

### 簽章

每個 command 都會由 `MPThelper`：

1. 將 `merchant` 加入 request data。
2. 依 command 的 `hash_keys` 值建立以連字號結尾的字串。
3. 附加 `round(time() / 300)`。
4. 以 `mp.secret` 計算 `hash_hmac('sha256', $payload, mp.secret)`。
5. 將結果以 `secret` form field 傳送。

呼叫端不直接提供 `merchant` 或 `secret`。

### 傳輸

- 使用 URL-encoded form data 的 HTTP POST。
- 連線 timeout：10 秒。
- 整體 timeout：120 秒。
- 可解析時會經 `jsonDecode()` 解析 response。
- 空 response 或無法解析的 response 可能以原始字串回傳；傳輸失敗回傳 `false` 或 `[MediaPartner] ...` 錯誤字串。

呼叫端在讀取 response 的 `code`、`data` 或 `request_id` 前，必須先驗證回傳型別與結構。

## 指令

| Command | Endpoint | 簽章欄位 | 已觀察的 request 欄位 |
|---|---|---|---|
| `ping` | `webhook/v1/ping` | `merchant` | merchant |
| `answer` | `webhook/v1/answer` | `merchant` | `request_id` |
| `sendmail` | `webhook/v1/sendmail` | `merchant` | `subject`, `content`, `recipient` |
| `ask` | `webhook/v1/ask` | `merchant` | `method`, `channel_id`, `intent`，以及可選的 `lang`、`guideline`、`pid` |
| `transcoder` | `api/video/transcoder` | `filename`, `merchant` | `filename` |
| `datakey` | `api/video/key` | `slug`, `merchant` | `slug` |
| `m3u8` | `api/video/m3u8` | `slug`, `merchant` | `slug` |

## 本端 F3CMS 呼叫端

### Draft／AI 工作流程

`kDraft` 呼叫：

- `ask`：使用 method、channel、intent、可選語言、guideline 與本地記錄識別碼建立非同步 AI 請求。
- `answer`：以 `request_id` 取得 response。

本端 `Draft` entity 保存 request identifier、workflow status 與回傳內容。因此遠端服務負責處理或轉送 AI 請求，不取代本端 Draft 的 lifecycle owner。

### 郵件傳送

- `rContact` 以 `sendmail` 傳送聯絡通知。
- `kStaff` 以 `sendmail` 傳送管理員邀請信。

郵件範本會在請求傳送前於本端完成渲染。

### 影音指令

`transcoder`、`datakey`、`m3u8` 已在 helper 定義，但此 repository 尚未發現已確認的本端 caller。

## 使用範例

```php
<?php
$api = new MPThelper(
    f3()->get('mp.merchant'),
    f3()->get('mp.secret')
);

$result = $api->call('ask', [
    'method' => 'seohelper',
    'channel_id' => f3()->get('mp.channel_id'),
    'intent' => '產生文章 SEO 相關資料',
    'guideline' => $guideline,
    'pid' => $pressId,
]);
```

由於 helper 可能回傳 array、string 或 `false`，讀取 `$result` 的 `code`、`data` 或 `request_id` 前必須先驗證。

## 推測的遠端 F3CMS 實體

下列推測來自 endpoint 名稱與 payload；除 `fCopilot` 外，不得視為已確認的遠端 schema。

| 推測實體 | 依據 | 推測責任 |
|---|---|---|
| Merchant / Tenant | 所有 command 都帶有已簽章的 `merchant` | credential lookup、tenant isolation、服務 policy |
| Channel | `ask` 接受 `channel_id` | 選擇 AI model、prompt policy 或 processing route |
| `fCopilot` | `ask` 建立工作、`answer` 以 `request_id` 取得結果 | 非同步 AI request state、prompt、provider invocation、reply storage |
| Prompt Method / Workflow | `ask.method` 使用 `seohelper`、`writing`、`translate` 等值 | 選擇 prompt template 與 response schema |
| Mail Job / Delivery | `sendmail` 接受已 render 的 subject、content、recipient | queueing、provider delivery、retry/audit |
| Video Asset / Transcode Job | `transcoder` 使用 `filename` | conversion lifecycle 與 output tracking |
| Video Key / Stream Manifest | `datakey`、`m3u8` 使用 `slug` | video playback 的 access key 或 manifest lookup |

可確認遠端 AI 實體名稱為 `fCopilot`。其餘 F3CMS module / table 的正確 class 與 schema 不可由本端用戶端程式單獨確定。

## 操作與安全注意事項

- `MPThelper` 已啟用 TLS peer verification 與 hostname verification（`CURLOPT_SSL_VERIFYPEER=true`、`CURLOPT_SSL_VERIFYHOST=2`）。部署環境必須具備有效的 gateway certificate chain 與 container CA bundle。
- `mediapartner.log` 採 white-list metadata logging，不記錄 request data、serialized form、HMAC signature、AI／郵件內容、recipient 或完整 response。
  - request 僅記錄：`command`、endpoint path、merchant fingerprint、payload bytes。
  - response 僅記錄：`command`、response type、response bytes，以及可用時的 response `code`。
  - transport failure 僅記錄：`command`、cURL errno、cURL message。
- 簽章 window 依賴五分鐘 rounded bucket。client 與 service 的 clock drift 可能導致驗證失敗。
- 不得在 browser response 中暴露產生的 URL/query string、request log 或設定值。

### TLS 除錯：適合腳本判讀的方式

驗證時不得使用 `-k` 或 `--insecure`。下列指令會輸出 HTTP status 與 cURL 的 TLS 驗證結果：

```bash
curl -sS -o /dev/null \
  -w 'host=qa.mediapartner.tw http=%{http_code} tls_verify=%{ssl_verify_result}\n' \
  https://qa.mediapartner.tw

curl -sS -o /dev/null \
  -w 'host=dev.mediapartner.tw http=%{http_code} tls_verify=%{ssl_verify_result}\n' \
  https://dev.mediapartner.tw
```

`tls_verify=0` 代表 certificate chain 與 hostname 驗證通過。`http=401`、`403`、`404` 可能只是 endpoint 的授權或路由結果，不代表 TLS 失敗。


## 相關文件

- [module_design.md](module_design.md)
- [feed_guide.md](feed_guide.md)
- [sd_conventions.md](sd_conventions.md)
- [../reference/feed_reference.md](../reference/feed_reference.md)
