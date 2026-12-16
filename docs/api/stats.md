# 統計、比較與會員中心 API

統計與比較 API 已完成並通過本機測試，提供訪客查詢事故統計及比較資料。

回應格式與錯誤碼同 [accidents.md](accidents.md)：

- 成功：`{"ok":true,"data":...}`
- 失敗：`{"ok":false,"error":{"code":"...","message":"..."}}`

## 統計 API（已完成，訪客可用）

### `GET api/stats.php`

取得事故統計資料，可依年度及縣市篩選。

| 參數 | 必填 | 說明 |
| --- | --- | --- |
| `year` | 否 | 四位數年度；省略或空字串表示全部年度 |
| `city` | 否 | 縣市名稱；省略或空字串表示全部縣市 |

兩個篩選條件可以同時使用。

參數限制：

- `year` 若有提供，必須為四位數年度；空字串視為未篩選。
- `city` 長度最多 60 個字元；空字串視為未篩選。

### 回應格式

以下 JSON 為格式示意；monthly 範例僅節錄前三個月份，實際 API 固定回傳 1 至 12 月。

```json
{
  "ok": true,
  "data": {
    "summary": {
      "total": 3,
      "a1": 1,
      "a2": 2,
      "deaths": 1,
      "injuries": 6
    },
    "monthly": {
      "labels": ["1月", "2月", "3月"],
      "values": [1, 0, 1]
    },
    "hour": {
      "labels": ["00–06", "06–12", "12–18", "18–24"],
      "values": [0, 1, 1, 1]
    },
    "party": {
      "labels": ["機動車輛", "非機動車輛"],
      "values": [2, 1]
    },
    "weather": {
      "labels": ["晴", "陰", "雨"],
      "values": [1, 1, 1]
    },
    "city": {
      "labels": ["基隆市", "臺北市"],
      "values": [2, 1]
    }
  }
}
```

### 統計欄位說明

| 欄位 | 說明 |
| --- | --- |
| `summary.total` | 事故總件數 |
| `summary.a1`、`summary.a2` | A1、A2 類事故件數 |
| `summary.deaths` | 死亡人數總計 |
| `summary.injuries` | 受傷人數總計 |
| `monthly` | 依月份統計事故件數，固定提供 1 至 12 月 |
| `hour` | 依 00–06、06–12、12–18、18–24 四個時段統計事故件數 |
| `party` | 依當事者車種大類統計事故件數 |
| `weather` | 依天候統計事故件數 |
| `city` | 依縣市統計事故件數，依件數由大到小排列 |

補充：

- 所有統計均套用相同的年度與縣市篩選條件。
- 摘要、月份、時段、縣市與天候共用一次事故分組查詢。車種仍按事故與車種類別去重。
- 件數以事故為單位。
- `party` 依車種大類統計，同一事故在同一類別只計算一次，避免當事者造成重複計數。
- 各圖表的 `labels` 與 `values` 依索引位置對應。

## 比較 API（已完成，訪客可用）

### `GET api/compare.php`

比較不同年度或縣市的事故統計。

| 參數 | 必填 | 說明 |
| --- | --- | --- |
| `mode` | 是 | `year`：年度比較；`city`：縣市比較 |
| `items` | 是 | 以逗號分隔的比較項目，至少 2 個、最多 10 個，不可重複 |

參數限制：

- `mode=year`：每個項目必須為四位數年度。
- `mode=city`：每個項目為縣市名稱，長度最多 20 個字元。
- 比較結果依照 `items` 傳入的順序排列。
- 查無資料的年度或縣市，其統計數值回傳 0。

### 年度比較範例

`GET api/compare.php?mode=year&items=2023,2024`

```json
{
  "ok": true,
  "data": {
    "labels": ["2023", "2024"],
    "series": {
      "accidents": [2, 1],
      "deaths": [1, 0],
      "injuries": [3, 3]
    }
  }
}
```

### 縣市比較範例

`GET api/compare.php?mode=city&items=基隆市,臺北市`

```json
{
  "ok": true,
  "data": {
    "labels": ["基隆市", "臺北市"],
    "series": {
      "accidents": [2, 1],
      "deaths": [1, 0],
      "injuries": [5, 1]
    }
  }
}
```

### 回傳欄位說明

| 欄位 | 說明 |
| --- | --- |
| `labels` | 比較項目名稱，順序與 `items` 相同 |
| `series.accidents` | 各項目的事故件數 |
| `series.deaths` | 各項目的死亡人數 |
| `series.injuries` | 各項目的受傷人數 |

## 會員 API（需登入）

會員端點只能存取目前登入會員本人的資料。未登入或 Session 無效時回傳 401。

| 方法與路徑 | Body | data |
| --- | --- | --- |
| GET `me.php` | — | `{username,email}` |
| PUT `me.php` | `{username,email}` | — |
| GET `filters.php` | — | `[{id,name,filter}]`（filter 為 filter_json 的物件） |
| POST `filters.php` | `{name,filter}` | — |
| PUT `filters.php?id=` | `{name}` | — |
| DELETE `filters.php?id=` | — | `null` |
| GET `watchlists.php` | — | `[{id,name,items:[{id,location_id,address,note}]}]` |
| POST `watchlists.php` | `{name}` | — |
| PUT `watchlists.php?id=` | `{name}` | — |
| DELETE `watchlists.php?id=` | — | `null` |
| DELETE `watchlists.php?item_id=` | — | `null` |
| PUT `notes.php?item_id=` | `{note}` | — |
| DELETE `notes.php?item_id=` | — | `null` |

會員收藏的詳細 API 契約與實作狀態，請參考 [收藏篩選條件 API](filters.md) 及 [關注清單 API 與整合條件](watchlists-integration.md)。

### Session 與權限

- 會員端點使用 `require_login()` 從 Session 取得 `user_id`。
- 新增資料的擁有者由目前登入的 Session 決定，不接受前端自行指定會員 ID。
- 查詢、修改及刪除資料時，均須限制為目前登入會員本人的資料。
- 操作關注清單項目時，透過該項目所屬清單驗證資料權限。

### CSRF 防護

- 會員的 POST、PUT、DELETE 寫入請求，必須在 `X-CSRF-Token` HTTP Header 傳送目前 Session 的 CSRF token。
- 後端使用 `csrf_is_valid()` 驗證 token。
- GET 查詢請求只需符合端點的登入要求，不需額外傳送 CSRF token。
- 地圖與會員中心的會員寫入請求均應使用同一個 Session 的 CSRF token。

### 常見 HTTP 狀態碼

| HTTP | error.code | 說明 |
| --- | --- | --- |
| 400 | `bad_request` | 參數、欄位或 JSON 格式有誤。 |
| 401 | `unauthorized` | 未登入或缺少有效的登入 Session。 |
| 403 | `forbidden` | 寫入請求缺少有效的 CSRF token。 |
| 404 | `not_found` | 資源不存在，或不屬於目前會員。 |
| 405 | `method_not_allowed` | 不支援的 HTTP 方法。 |
| 409 | `already_exists`、`conflict` | 資料重複或資料庫限制衝突。 |
| 500 | `server_error` | 資料庫或伺服器錯誤。 |
