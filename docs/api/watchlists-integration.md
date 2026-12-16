# 關注清單 API 與地圖整合

本頁記錄 `public/api/watchlists.php` 已實作的契約，沿用 [API 共通規格](README.md)。本機 MySQL HTTP 測試已驗證 CRUD、重複加入、外鍵級聯刪除與跨會員隔離。已使用 main（`19a3122`）的完整 Schema 在獨立本機 MySQL 實例重跑 HTTP 測試，並驗證刪除清單會級聯刪除項目與備註。既有 saferoad_test 未改動。

登入後，會員中心的清單查詢、建立、改名、刪除及移除地點一律使用此 API，包含 `?mock=1`。訪客從會員中心進入示範模式時使用瀏覽器的 localStorage。正式備註功能尚未開放。

地圖端契約見 [地圖關注清單 API](watchlists.md)，會員中心摘要見 [統計與會員中心 API](stats.md)。資料表依 main 的 `database/schema.sql`。

## 查詢清單

**GET `/api/watchlists.php`** 供會員中心使用。成功回傳 200，`data` 為陣列，清單沒有項目時 `items` 為 `[]`。

```json
{
  "ok": true,
  "data": [
    {"id": 1, "name": "通勤路線", "items": [{"id": 15, "location_id": 123, "address": "示範路段", "lat": 25.03, "lng": 121.53, "note": null}]}
  ]
}
```

**GET `/api/watchlists.php?location_id=123`** 供地圖使用。成功回傳 200，`data.watchlists` 包含本人清單摘要，`contains` 表示指定地點是否已加入。若提供 `location_id`，其值必須是正整數。

```json
{"ok": true, "data": {"watchlists": [{"id": 1, "name": "通勤路線", "item_count": 1, "contains": true}]}}
```

GET 依查詢參數改變回應結構，是目前保留兩邊解析方式的相容性設計。未來可在雙方前端都能調整時統一格式。

## 建立清單與加入地點

**POST `/api/watchlists.php` 建立清單**。接受會員中心的 `{"name":"通勤路線"}`，以及地圖的 `{"action":"create","name":"通勤路線"}`。兩種請求走同一段新增邏輯。`name` 去除首尾空白後須為 1–50 個字元；可選填最多 255 字的 `description`。

成功回傳 201

```json
{"ok": true, "data": {"id": 1, "name": "通勤路線"}}
```

**POST `/api/watchlists.php` 加入地點**。地圖使用事故詳情回應中的 `location_id`，`watchlist_id` 和 `location_id` 都須為正整數。

```json
{"action": "add_item", "watchlist_id": 1, "location_id": 123}
```

成功回傳 201

```json
{"ok": true, "data": {"item_id": 15, "watchlist_id": 1, "location_id": 123}}
```

## 改名、刪除與移除項目

| 請求 | 輸入與成功回應 |
| --- | --- |
| `PUT /api/watchlists.php?id=1` | 送 `{"name":"新名稱"}`。200，`data` 為 `{"id":1,"name":"新名稱"}`。 |
| `DELETE /api/watchlists.php?id=1` | 刪除本人清單。200，`data` 為 `null`。 |
| `DELETE /api/watchlists.php?item_id=15` | 依項目主鍵移除本人清單的項目。200，`data` 為 `null`。 |

DELETE 只接受清單 ID 或項目 ID 其中一種。會員中心操作成功後會重新查詢清單。

## 安全與 Schema 對應

- 端點沿用 Session 的 `user_id` 及 `require_login()`。查詢及寫入都以本人清單為限，操作項目時透過該項目所屬的清單驗證。新增清單的擁有者由 Session 決定。
- POST、PUT、DELETE 均用 `csrf_is_valid()` 驗證 `X-CSRF-Token`。會員中心與地圖正式模式都會送出同一個 Session 的 token。
- Schema 的欄位為 `Watchlists.watchlist_id`、`Watchlists.list_name`，對外映射成 `id`、`name`。會員中心的 `items[].id` 對應 `WatchlistItems.item_id`，`address`、`lat` 與 `lng` 取自 `Locations`。缺少座標時對應欄位為 `null`，會員中心不提供定位連結。
- 同一清單重複加入地點時，依 `UNIQUE (watchlist_id, location_id)` 回 409 `already_exists`。清單或項目不存在、非本人資料，或要加入的地點不存在時回 404 `not_found`。
- 共用錯誤包含 400 `bad_request`、401 `unauthorized`、403 `forbidden`、405 `method_not_allowed` 與 500 `server_error`。刪除遇到外鍵限制時回 409 `conflict`。格式沿用 `{"ok":false,"error":{"code":"…","message":"…"}}`，伺服器錯誤訊息不包含 SQL 或憑證。

## 地圖正式模式與 Mock 模式

- PR #3 已合併。正式模式的建立清單與加入地點請求會送出 Session 的 `X-CSRF-Token`。事故彈窗持有自己的明細，送出時固定地點，過期的非同步回應不會更新已關閉或切換的視窗。
- 正式模式只接受事故明細提供的正整數 `location_id`，後端確認該地點存在於 `Locations`。事故 ID 與 Mock ID 不作為正式地點 ID。待正式事故明細 API 合併後，需用真實資料驗證地圖加入、重複加入及會員中心同步。
- Mock 地圖以座標產生 `demo:` ID，清單只存在頁面記憶體，重新整理會還原。地圖示範操作不寫入 MySQL，登入後在 Mock 地圖加入的地點也不會出現在會員中心的真實清單。

## 後續整合

- Schema 已用 `Notes.item_id` 關聯清單項目，每項最多一則備註。這個版本的 `items[].note` 回傳 `null`，尚未實作 `notes.php` 或 `me.php`。
- 地址缺值時使用縣市和行政區。這個 API 的新增項目限地點，是否開放收藏單筆事故另議。
