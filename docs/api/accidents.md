
# SafeRoad 事故地圖 API 規格

> 狀態：後端已完成 `options.php`、`accidents.php`、`accident_detail.php`。
> 本文件依目前實際 PHP 程式及資料庫 Schema 編寫。
>
> 實際資料表名稱：
> `Accidents`、`Locations`、`AccidentVehicles`、
> `VehicleTypes`、`WeatherConditions`。

## 共通規則

- 回應格式：JSON。
- Content-Type：`application/json; charset=utf-8`。
- 成功：`{"ok": true, "data": ...}`。
- 失敗：`{"ok": false, "error": {"code": "...", "message": "..."}}`。
- 三支 API 均為唯讀 GET API，不需要登入。
- 三支 API 均拒絕非 GET 方法，並回傳 HTTP 405。

各 API 的錯誤處理如下：

| API | HTTP | code | 使用時機 |
|---|---|---|---|
| options.php | 405 | `method_not_allowed` | 使用非 GET 方法 |
| options.php | 500 | `server_error` | 資料庫或伺服器內部錯誤 |
| accidents.php | 400 | `bad_request` | 參數缺漏、格式錯誤或超出允許範圍 |
| accidents.php | 405 | `method_not_allowed` | 使用非 GET 方法 |
| accidents.php | 500 | `server_error` | 資料庫或伺服器內部錯誤 |
| accident_detail.php | 400 | `bad_request` | ID 缺漏或無效 |
| accident_detail.php | 404 | `not_found` | 查無指定事故 |
| accident_detail.php | 405 | `method_not_allowed` | 使用非 GET 方法 |
| accident_detail.php | 500 | `server_error` | 資料庫或伺服器內部錯誤 |

所有資料庫查詢使用 PDO。使用者輸入的查詢值透過 Prepared Statement 傳入。

---

## 1. GET `api/options.php` — 篩選選項

提供地圖篩選面板需要的選項，前端頁面載入時呼叫。

### 請求

```http
GET /api/options.php
```

不需要任何參數。

### 回應格式

```json
{
  "ok": true,
  "data": {
    "years": [2024, 2023],
    "cities": [
      {
        "name": "臺北市",
        "districts": ["信義區"],
        "bounds": [25.033, 121.565, 25.033, 121.565]
      }
    ],
    "weather": [
      {"id": 1, "name": "雨"},
      {"id": 2, "name": "晴"},
      {"id": 3, "name": "陰"}
    ],
    "party_types": [
      {"id": 1, "major": "機動車輛", "name": "機車"},
      {"id": 2, "major": "機動車輛", "name": "自用小客車"},
      {"id": 3, "major": "非機動車輛", "name": "自行車"}
    ]
  }
}
```

以上為格式示意，實際選項依資料庫內容而定。

### 欄位說明

| 欄位 | 說明 |
|---|---|
| `years` | 事故資料中的年度，由新到舊排列，來源為 `accidents.source_year` |
| `cities[].name` | 縣市名稱，來源為 `locations.city` |
| `cities[].districts` | 該縣市具有事故紀錄的行政區 |
| `cities[].bounds` | `[south, west, north, east]`，縣市事故座標範圍；無有效座標時為 `null` |
| `weather[].id` | 天氣 ID |
| `weather[].name` | 天氣名稱 |
| `party_types[].id` | 車種 ID，來源為 `vehicletypes.vehicle_type_id` |
| `party_types[].major` | 車種分類，來源為 `vehicletypes.vehicle_category` |
| `party_types[].name` | 車種名稱，來源為 `vehicletypes.vehicle_name` |

前端可使用 `party_types[].major` 將車種分組顯示。

---

## 2. GET `api/accidents.php` — 地圖範圍內的事故

依地圖可視範圍及篩選條件取得事故位置，支援逐筆座標與網格統計兩種模式。

### 請求參數

| 參數 | 必填 | 範例 | 說明 |
|---|---|---|---|
| `south` | 是 | `20` | 南側緯度，範圍 -90 至 90 |
| `west` | 是 | `118` | 西側經度，範圍 -180 至 180 |
| `north` | 是 | `27` | 北側緯度，範圍 -90 至 90 |
| `east` | 是 | `123` | 東側經度，範圍 -180 至 180 |
| `mode` | 是 | `points` | `points` 或 `grid` |
| `year` | 否 | `2023` | 事故年度 |
| `city` | 否 | `臺北市` | 縣市 |
| `district` | 否 | `信義區` | 行政區，必須同時提供 `city` |
| `severity` | 否 | `A1,A2` | 事故類型，可選 A1、A2；未提供時預設兩者 |
| `hour_from` | 否 | `18` | 起始小時，0 至 23 |
| `hour_to` | 否 | `24` | 結束小時，1 至 24，不包含該小時 |
| `weather` | 否 | `2` | 天氣 ID |
| `party_type` | 否 | `1` | 車種 ID，依 `AccidentVehicles` 判斷是否涉及該車種 |
| `page` | 否 | `1` | `points` 模式頁碼，從 1 開始 |
| `per_page` | 否 | `1000` | `points` 模式每頁筆數，上限 1000 |
| `precision` | 否 | `2` | `grid` 模式座標精度，只允許 1、2、3 |

### 篩選規則

- `south`、`west`、`north`、`east` 必須為有效數值，且分別符合緯度 -90 至 90、經度 -180 至 180。
- `south` 不得大於 `north`，`west` 不得大於 `east`。
- `mode` 僅接受 `points` 或 `grid`。
- `year`、`weather`、`party_type` 必須為正整數。
- `city`、`district` 必須為非空字串；`district` 必須搭配 `city`。
- `severity` 僅接受 A1、A2，可使用逗號分隔；未提供時預設查詢 A1、A2。
- `hour_from` 與 `hour_to` 必須一起提供，且起始小時必須小於結束小時。
- 時間條件採用 `hour_from <= hour < hour_to`，例如 18 至 24 代表 18:00 起至隔日 00:00 前。
- 經緯度為 `NULL` 的事故不納入地圖結果及 `total`。
- `party_type` 使用 `EXISTS` 查詢 `AccidentVehicles`，判斷事故是否涉及指定車種。
- `page`、`per_page` 僅適用於 `points` 模式，必須為正整數；預設頁碼為 1、每頁 1000 筆，`per_page` 上限為 1000。
- `precision` 僅適用於 `grid` 模式，預設為 2，只允許 1、2、3。
- `points` 模式最多回傳 5000 筆事故；`grid` 模式最多回傳 5000 個網格。
- `points` 的 `total` 是符合篩選條件的事故總數，即使超過 5000 也會計入；`has_more` 表示在 5000 筆回傳上限內是否還有下一頁。
- `grid` 的 `total` 是符合條件的事故總數，不是網格數量。
### 2.1 `mode=grid` — 網格統計

適用於地圖縮小時，將座標依小數位數分組，統計各區域事故數量。

範例：

```http
GET /api/accidents.php?south=20&west=118&north=27&east=123&mode=grid&precision=2
```

回應：

```json
{
  "ok": true,
  "data": {
    "mode": "grid",
    "precision": 2,
    "total": 3,
    "cells": [
      {
        "lat": 25.04,
        "lng": 121.54,
        "count": 3,
        "a1": 1,
        "avg_lat": 25.033,
        "avg_lng": 121.565
      }
    ]
  }
}
```

欄位說明：

| 欄位 | 說明 |
|---|---|
| `precision` | 座標分組的小數位數 |
| `total` | 符合條件的事故總數 |
| `cells[].lat`、`cells[].lng` | 四捨五入後的網格座標 |
| `cells[].count` | 該網格事故數量 |
| `cells[].a1` | 該網格 A1 事故數量 |
| `cells[].avg_lat`、`cells[].avg_lng` | 網格內事故的平均座標 |

網格最多回傳 5000 格，依事故數量由大到小排序。超過上限時，各格的 `count` 加總可能小於完整的 `total`。選項回應允許瀏覽器快取五分鐘。

### 2.2 `mode=points` — 逐筆事故座標

適用於地圖放大時，取得每筆事故的座標。

範例：

```http
GET /api/accidents.php?south=20&west=118&north=27&east=123&mode=points&page=1&per_page=1000
```

回應：

```json
{
  "ok": true,
  "data": {
    "mode": "points",
    "page": 1,
    "per_page": 1000,
    "total": 3,
    "has_more": false,
    "items": [
      {
        "id": 2,
        "lat": 25.033,
        "lng": 121.565,
        "severity": "A2"
      }
    ]
  }
}
```

欄位說明：

| 欄位 | 說明 |
|---|---|
| `page` | 目前頁碼 |
| `per_page` | 每頁筆數 |
| `total` | 符合條件的事故總數 |
| `has_more` | 是否還有下一頁資料 |
| `items[].id` | 事故 ID |
| `items[].lat`、`items[].lng` | 事故座標 |
| `items[].severity` | 事故類型 A1 或 A2 |

前端點擊地圖標記後，可使用事故 ID 呼叫 `accident_detail.php` 取得詳細資料。

---

## 3. GET `api/accident_detail.php` — 單筆事故詳細資料

取得指定事故的基本資料、地點、天氣及當事者資訊。

### 請求

```http
GET /api/accident_detail.php?id=2
```

| 參數 | 必填 | 說明 |
|---|---|---|
| `id` | 是 | 正整數事故 ID |

### 成功回應

```json
{
  "ok": true,
  "data": {
    "id": 2,
    "occurred_at": "2023-06-20 14:20:00",
    "severity": "A2",
    "deaths": 0,
    "injuries": 1,
    "city": "臺北市",
    "district": "信義區",
    "address": "臺北市信義區測試路段",
    "location_id": 2,
    "weather": "晴",
    "light": null,
    "road_type": null,
    "parties": [
      {
        "party_no": 1,
        "major": "機動車輛",
        "name": "機車",
        "age": null,
        "gender": null,
        "protective_equipment": null,
        "cause": null
      }
    ]
  }
}
```

以上為目前資料庫中事故 ID 2 的實際測試結果。

### 欄位說明

| 欄位 | 資料來源或說明 |
|---|---|
| `id` | `accidents.accident_id` |
| `occurred_at` | 結合 `accident_date` 與 `accident_time` |
| `severity` | `Accidents.accident_type` |
| `deaths`、`injuries` | 死亡及受傷人數 |
| `city`、`district`、`address` | `Locations` |
| `location_id` | 地點 ID，可供關注清單功能使用 |
| `weather` | `WeatherConditions.weather_name` |
| `light` | 來源為 `Accidents.light`，資料為 NULL 時回傳 `null` |
| `road_type` | 來源為 `Accidents.road_type`，資料為 NULL 時回傳 `null` |
| `parties` | 事故當事者陣列，來源為 `AccidentVehicles` JOIN `VehicleTypes` |

當事者欄位：

| 欄位 | 說明 |
|---|---|
| `party_no` | 當事者順序 |
| `major` | 車種分類 |
| `name` | 車種名稱 |
| `age` | 年齡，可能為 `null` |
| `gender` | 性別，可能為 `null` |
| `protective_equipment` | 防護設備，可能為 `null` |
| `cause` | 原因，可能為 `null` |

資料庫 `Accidents` 資料表已有 `light`（光線）及 `road_type`（道路類型）欄位。API 會回傳對應欄位的資料；若該筆事故資料為 NULL，則回傳 JSON `null`。實際內容依資料匯入情況而定。

### 錯誤回應

查無事故：

HTTP 404

```json
{
  "ok": false,
  "error": {
    "code": "not_found",
    "message": "Accident not found"
  }
}
```

缺少或無效的 ID：

HTTP 400

```json
{
  "ok": false,
  "error": {
    "code": "bad_request",
    "message": "A valid positive accident id is required"
  }
}
```

---

## 4. 篩選條件與網址

地圖頁可以將篩選條件同步到網址，例如：

```text
index.php?year=2023&city=臺北市&severity=A1,A2&hour_from=18&hour_to=24&weather=2&party_type=1
```

參數名稱與 `accidents.php` 相同。


- 「收藏條件」存進 SavedFilters.filter_json 的就是這組參數（JSON 物件）。
- 會員中心「我的篩選條件」按「套用」時，把 filter_json 轉成網址參數，連到 `index.php?...` 即可。

地圖目前透過 `POST api/filters.php` 儲存最後一次已套用的條件。請先按「套用篩選」再收藏。完整格式與權限見 [收藏篩選條件 API](filters.md)。

```json
{"name": "晚間雨天機車", "filter": {"year": 2023, "city": "臺北市", "severity": "A1,A2", "hour_from": 18, "hour_to": 24, "weather": 3, "party_type": 1}}
```
