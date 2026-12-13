# 關注清單 API 規格（草案）

> 狀態：**草案，待會員中心負責人確認**。首頁地圖的「加入關注清單」按鈕（`public/index.php`）
> 只用到下面三個動作；清單改名、刪除、移除項目等由會員中心頁面另外定義，再補進本文件。
>
> 欄位名稱暫依書面報告的 Schema（Watchlists、WatchlistItems）。`database/schema.sql` 定案後若有差異，
> 以 Schema 為準並更新本文件。

## 共通規則

- 與 [accidents.md](accidents.md) 相同：成功 `{"ok": true, "data": ...}`，失敗
  `{"ok": false, "error": {"code": "...", "message": "..."}}`，並回傳對應的 HTTP 狀態碼。
- 所有動作都**需要登入**，使用者以 Session 判斷（欄位名稱待會員系統確認，目前假設為 `$_SESSION['user_id']`）。
- 只能讀寫**自己的**清單：SQL 一律加上 `user_id = ?` 條件，不能只靠前端傳來的 `watchlist_id`。
- 新增用 `POST`，請求本文為 JSON（`Content-Type: application/json`）。

| HTTP | code | 使用時機 |
| --- | --- | --- |
| 400 | `bad_request` | 參數缺漏或格式錯誤（例如名稱空白、`location_id` 不是正整數） |
| 401 | `unauthorized` | 沒有登入 |
| 404 | `not_found` | 清單不存在、不是自己的清單，或地點不存在（兩種情況都回 404，不透露別人的清單是否存在） |
| 409 | `already_exists` | 這個地點已經在該清單裡 |
| 500 | `server_error` | 資料庫錯誤等；`message` 不要帶出 SQL |

---

## 1. `GET api/watchlists.php` — 我的關注清單

| 參數 | 必填 | 說明 |
| --- | --- | --- |
| `location_id` | 否 | 有帶時，每個清單會多一個 `contains`，表示這個地點是否已經在清單裡 |

```json
{
  "ok": true,
  "data": {
    "watchlists": [
      {"id": 1, "name": "通勤路線", "item_count": 3, "contains": true},
      {"id": 2, "name": "學校周邊", "item_count": 0, "contains": false}
    ]
  }
}
```

- 依建立時間由新到舊排序。
- `id`、`item_count` 為 JSON 數字；`contains` 為 `true` / `false`（沒帶 `location_id` 時可省略）。

參考 SQL：

```sql
SELECT w.watchlist_id AS id, w.name,
       COUNT(wi.item_id) AS item_count,
       COALESCE(MAX(wi.location_id = ?), 0) AS contains   -- 只在有帶 location_id 時加入；空清單為 0
FROM Watchlists AS w
LEFT JOIN WatchlistItems AS wi ON wi.watchlist_id = w.watchlist_id
WHERE w.user_id = ?
GROUP BY w.watchlist_id, w.name, w.created_at
ORDER BY w.created_at DESC;
```

---

## 2. `POST api/watchlists.php` `action=create` — 建立清單

```json
{"action": "create", "name": "通勤路線", "description": ""}
```

- `name`：必填，去頭尾空白後 1–50 字。
- `description`：選填，最多 255 字。

成功回傳 HTTP 201：

```json
{"ok": true, "data": {"id": 3, "name": "通勤路線"}}
```

---

## 3. `POST api/watchlists.php` `action=add_item` — 把地點加入清單

```json
{"action": "add_item", "watchlist_id": 1, "location_id": 120345}
```

- `location_id` 來自 `accident_detail.php` 回傳的 `location_id`（WatchlistItems 存的是地點，不是事故）。
- 清單必須屬於目前登入的使用者，否則回 404。
- 同一清單已有該地點時回 409 `already_exists`（WatchlistItems 有 `UNIQUE (watchlist_id, location_id)`）。

成功回傳 HTTP 201：

```json
{"ok": true, "data": {"item_id": 15, "watchlist_id": 1, "location_id": 120345}}
```

參考 SQL（先確認清單是自己的，再新增）：

```sql
SELECT 1 FROM Watchlists WHERE watchlist_id = ? AND user_id = ?;
INSERT INTO WatchlistItems (watchlist_id, location_id) VALUES (?, ?);
-- 違反 UNIQUE 時回 409；違反 location_id 外鍵時回 404
```

---

## 待討論

- **CSRF 防護**：POST 動作是否要加 CSRF token，以及 token 放在哪裡（例如 Session 產生、頁面輸出到
  `<meta>`，前端放在 `X-CSRF-Token` 標頭）。確定後首頁會一起送出。
- 地點的顯示名稱：會員中心列出清單項目時，可用 Locations 的 `city`、`district`、`address` 組合。
