# 事故地圖 API 規格（草案）

> 狀態：**草案，待林盈蓁（後端）確認**。前端地圖（`public/index.php`）依此格式開發；
> 後端實作時若要改欄位或參數，請先在群組說明，並同步修改本文件。
>
> 欄位名稱暫依書面報告的 Schema（Accidents、Locations、AccidentParties、PartyTypes、WeatherConditions）。
> `database/schema.sql` 定案後若有差異，以 Schema 為準並更新本文件。

## 共通規則

- 回應一律為 JSON，`Content-Type: application/json; charset=utf-8`。
- 成功：`{"ok": true, "data": ...}`
- 失敗：`{"ok": false, "error": {"code": "...", "message": "..."}}`，並回傳對應的 HTTP 狀態碼。

| HTTP | code | 使用時機 |
| --- | --- | --- |
| 400 | `bad_request` | 參數缺漏或格式錯誤（例如 `south` 大於 `north`） |
| 404 | `not_found` | 查無該事故 |
| 500 | `server_error` | 資料庫錯誤等；`message` 不要帶出 SQL 或密碼 |

- 所有查詢使用 PDO Prepared Statement。
- 這三支 API 都是**唯讀**，訪客即可呼叫，不需登入。

---

## 1. `GET api/options.php` — 篩選選項

篩選面板的下拉選單內容。頁面載入時呼叫一次。

```json
{
  "ok": true,
  "data": {
    "years": [2024, 2023, 2022],
    "cities": [
      {"name": "臺北市", "districts": ["中正區", "大安區", "信義區"], "bounds": [24.96, 121.45, 25.21, 121.67]},
      {"name": "新北市", "districts": ["板橋區", "新莊區"], "bounds": [24.67, 121.28, 25.30, 122.01]}
    ],
    "weather": [
      {"id": 1, "name": "晴"},
      {"id": 3, "name": "雨"}
    ],
    "party_types": [
      {"id": 1, "major": "機車", "name": "普通重型機車"},
      {"id": 2, "major": "汽車", "name": "自用小客車"},
      {"id": 9, "major": "行人", "name": "行人"},
      {"id": 10, "major": "無或物", "name": "動物、堆置物"}
    ]
  }
}
```

- `years` 由新到舊排序；前端預設選第一個（最新年度）。
- `party_types` 的 `major` 對應 PartyTypes.major_category，前端以它分組顯示（`<optgroup>`）。
- `cities[].bounds` 為 `[south, west, north, east]`，即該縣市事故地點經緯度的最小／最大值（`MIN(latitude)`、`MIN(longitude)`、`MAX(latitude)`、`MAX(longitude)`）。使用者選了縣市並套用篩選時，地圖會移到這個範圍。

---

## 2. `GET api/accidents.php` — 地圖範圍內的事故

### 參數

| 參數 | 必填 | 範例 | 說明 |
| --- | --- | --- | --- |
| `south` `west` `north` `east` | 是 | `25.00` `121.45` `25.10` `121.60` | 目前地圖可視範圍（經緯度） |
| `mode` | 是 | `points` / `grid` | 見下方說明 |
| `year` | 否 | `2023` | 不帶 = 全部年度 |
| `city` | 否 | `臺北市` | Locations.city |
| `district` | 否 | `大安區` | Locations.district，需同時帶 `city` |
| `severity` | 否 | `A1,A2` | 以逗號分隔；不帶 = A1 與 A2 |
| `hour_from` `hour_to` | 否 | `18` `24` | 時段，`hour_from <= hour < hour_to` |
| `weather` | 否 | `3` | WeatherConditions.weather_id |
| `party_type` | 否 | `1` | 涉入該當事者類別的事故（AccidentParties 用 EXISTS 判斷） |
| `page` | 否 | `1` | 只在 `mode=points` 使用，從 1 開始 |
| `per_page` | 否 | `1000` | 只在 `mode=points` 使用，上限 1000 |
| `precision` | 否 | `2` | 只在 `mode=grid` 使用，`1`、`2` 或 `3`，經緯度取到小數第幾位 |

**經緯度為 NULL 的事故不回傳**（無法顯示在地圖上），但 `total` 也不計入。

### `mode=grid`：縮小地圖時的區域統計

地圖縮小（例如看整個臺灣）時，範圍內可能有數十萬件事故，不能逐筆回傳。
這時改回傳「格子」統計：把經緯度取到小數第 `precision` 位後分組計數
（`precision=1` 約 11 公里一格，`precision=2` 約 1.1 公里一格，`precision=3` 約 110 公尺一格）。

前端依縮放等級決定（Leaflet zoom）：

| zoom | 請求 |
| --- | --- |
| 8 以下 | `mode=grid&precision=1` |
| 9–12 | `mode=grid&precision=2` |
| 13–14 | `mode=grid&precision=3` |
| 15 以上 | `mode=points` |

```json
{
  "ok": true,
  "data": {
    "mode": "grid",
    "precision": 2,
    "total": 18342,
    "cells": [
      {"lat": 25.04, "lng": 121.54, "count": 128, "a1": 2},
      {"lat": 25.02, "lng": 121.46, "count": 57, "a1": 0}
    ]
  }
}
```

- `lat`、`lng`：該格內事故的平均位置（用 `AVG`），讓地圖上的圓點落在事故實際集中的地方。
- `total`：範圍內符合條件的事故總數（= 各格 `count` 相加）。
- `cells` 最多 5000 格，依 `count` 由大到小。

參考 SQL（`precision=2`）：

```sql
SELECT AVG(l.latitude) AS lat, AVG(l.longitude) AS lng,
       COUNT(*) AS count, SUM(a.severity = 'A1') AS a1
FROM Accidents AS a
JOIN Locations AS l ON a.location_id = l.location_id
WHERE l.latitude BETWEEN ? AND ? AND l.longitude BETWEEN ? AND ?
  /* 加上其他篩選條件 */
GROUP BY ROUND(l.latitude, 2), ROUND(l.longitude, 2)
ORDER BY count DESC
LIMIT 5000;
```

### `mode=points`：放大地圖時逐筆事故

```json
{
  "ok": true,
  "data": {
    "mode": "points",
    "page": 1,
    "per_page": 1000,
    "total": 1834,
    "has_more": true,
    "items": [
      {"id": 120345, "lat": 25.041600, "lng": 121.543800, "severity": "A2"},
      {"id": 120346, "lat": 25.033100, "lng": 121.565000, "severity": "A1"}
    ]
  }
}
```

- `items` 只放畫地圖需要的欄位；點擊標記時再呼叫 `accident_detail.php` 取詳細資料。
- `has_more` 為 `true` 時前端會再要下一頁。前端最多載入 5000 筆，超過會提示使用者放大地圖或加條件。
- 排序用 `accident_id`，確保分頁結果穩定。

---

## 3. `GET api/accident_detail.php?id=120345` — 單筆事故

```json
{
  "ok": true,
  "data": {
    "id": 120345,
    "occurred_at": "2023-03-15 08:20:00",
    "severity": "A2",
    "deaths": 0,
    "injuries": 1,
    "city": "臺北市",
    "district": "大安區",
    "address": "忠孝東路四段與復興南路一段口",
    "location_id": 1,
    "weather": "陰",
    "light": "日間自然光線",
    "road_type": "交岔路口",
    "parties": [
      {"party_no": 1, "major": "汽車", "name": "自用小客車"},
      {"party_no": 2, "major": "機車", "name": "普通重型機車"}
    ]
  }
}
```

- `location_id` 給「加入關注清單」功能使用（WatchlistItems 存的是地點）。
- 找不到該事故時回傳 404 `not_found`。

---

## 篩選條件與網址

地圖頁的篩選條件會同步到網址，例如：

```text
index.php?year=2023&city=臺北市&severity=A1,A2&hour_from=18&hour_to=24&weather=3&party_type=1
```

參數名稱與 `accidents.php` 相同。因此：

- 「收藏條件」存進 SavedFilters.filter_json 的就是這組參數（JSON 物件）。
- 會員中心「我的篩選條件」按「套用」時，把 filter_json 轉成網址參數，連到 `index.php?...` 即可。

地圖目前透過 `POST api/filters.php` 儲存最後一次已套用的條件。請先按「套用篩選」再收藏。完整格式與權限見 [收藏篩選條件 API](filters.md)。

```json
{"name": "晚間雨天機車", "filter": {"year": 2023, "city": "臺北市", "severity": "A1,A2", "hour_from": 18, "hour_to": 24, "weather": 3, "party_type": 1}}
```
