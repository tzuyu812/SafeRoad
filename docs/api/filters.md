# 收藏篩選條件 API

**已實作** `public/api/filters.php` 提供查詢、新增、改名及刪除。地圖和會員中心已在寫入請求送出 `X-CSRF-Token`。已登入時，收藏一律存到會員帳號，即使事故地圖使用 `?mock=1`。訪客在會員中心看到的是瀏覽器內的示範收藏。

## 測試狀態

- 本機 HTTP 測試涵蓋未登入、CSRF 錯誤、輸入驗證與資料庫無法連線的情境。
- PDO 已連到本機 MySQL 的 `saferoad_test`。HTTP 整合測試已驗證 CRUD 成功回應、JSON 往返、同名改名及跨會員資料隔離。
- 瀏覽器已手動驗證會員登入及收藏的新增、查詢、改名、套用與刪除。

## Known Issue

在地圖修改篩選欄位後，若直接按「收藏目前條件」，會儲存上一次已套用的條件。請先按「套用篩選」，再收藏。

收藏條件摘要與返回「我的篩選條件」分頁的導覽，留待後續 UX 優化。

## Session 與請求格式

- 四種操作都需要登入。會員身分來自 Session 的 `user_id`，由 `include/auth.php` 的 `require_login()` 取得。查詢、修改與刪除均限定本人資料，新增也以 Session 的 ID 為準。
- POST、PUT、DELETE 必須在 `X-CSRF-Token` 標頭送出同一個 Session 的 token。GET 只需要登入。
- POST 和 PUT 送 JSON 物件，請使用 `Content-Type: application/json`。本文上限為 8192 位元組。
- 回應為 `application/json; charset=utf-8`，並帶 `Cache-Control: no-store`。成功回應包含 `ok: true` 和 `data`，失敗回應包含 `ok: false` 和 `error`。

## GET `/api/filters.php`

查詢本人收藏，依收藏 ID 由大到小排序。成功回傳 200，沒有收藏時 `data` 為空陣列。每筆的 `filter` 都是 JSON 物件。

```json
{
  "ok": true,
  "data": [
    {"id": 12, "name": "晚間雨天", "filter": {"year": 2024, "hour_from": 18, "hour_to": 24, "weather": 3}}
  ]
}
```

## POST `/api/filters.php`

新增收藏。必填 `name` 與 `filter`，成功回傳 201。

請求本文

```json
{"name": "晚間雨天", "filter": {"year": "2024", "hour_from": "18", "hour_to": "24", "weather": "3"}}
```

成功回應

```json
{"ok": true, "data": {"id": 12, "name": "晚間雨天", "filter": {"year": 2024, "hour_from": 18, "hour_to": 24, "weather": 3}}}
```

## PUT `/api/filters.php?id=12`

修改本人收藏的名稱。成功回傳 200，只更新名稱；新舊名稱相同仍可成功。

請求本文

```json
{"name": "晚間降雨"}
```

成功回應

```json
{"ok": true, "data": {"id": 12, "name": "晚間降雨"}}
```

## DELETE `/api/filters.php?id=12`

刪除本人收藏，不需請求本文。成功回傳 200。

```json
{"ok": true, "data": null}
```

## 欄位驗證

- `id` 必須是正整數，並落在 PHP 可表示的整數範圍內。
- `name` 必須是字串，去除首尾空白後為 1–50 個字元，且不得含控制字元。PR #4 草案的 `SavedFilters.filter_name` 為 `VARCHAR(100)`，API 使用較短的上限以配合地圖表單。
- `filter` 必須是物件，可傳 `{}`。下列表格以外的篩選鍵會被拒絕。數字欄位接受 JSON 整數或只包含 ASCII 數字的字串，統一存成整數。

| 欄位 | 驗證 |
| --- | --- |
| `year` | 1000–9999 |
| `city` | 1–20 個字元的字串 |
| `district` | 1–30 個字元的字串，須同時指定 `city` |
| `severity` | `A1`、`A2`、`A1,A2` 或 `A2,A1` |
| `hour_from`、`hour_to` | 成對提供。起點 0–23，終點 1–24，且起點小於終點。事故查詢採起點含、終點不含。 |
| `weather`、`party_type` | 1–2147483647 |

文字條件會去除首尾空白並驗證長度與控制字元。端點目前驗證格式與欄位關係，尚未查詢縣市、天氣或車種選項是否存在。PR #4 草案將篩選物件存入 `SavedFilters.filter_json`（`JSON NOT NULL`）。

## 錯誤回應

| HTTP | `error.code` | 情境 |
| --- | --- | --- |
| 400 | `bad_request` | 無效的 ID、名稱、JSON 或篩選條件，或本文超過上限。 |
| 401 | `unauthorized` | 未登入或 Session 沒有有效會員 ID。 |
| 403 | `forbidden` | 寫入請求缺少有效的 CSRF token。 |
| 404 | `not_found` | PUT 或 DELETE 找不到此筆收藏，包括收藏屬於其他會員。 |
| 405 | `method_not_allowed` | 已登入但使用不支援的方法。回應包含 `Allow: GET, POST, PUT, DELETE`。 |
| 500 | `server_error` | 資料庫不可用、SQL 執行失敗，或儲存的篩選資料格式異常。回應不包含底層例外、SQL 或憑證。 |

```json
{"ok": false, "error": {"code": "forbidden", "message": "表單驗證失敗，請重新操作。"}}
```
