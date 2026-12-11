# 統計、比較與會員中心 API

統計與比較 API 已完成並通過本機測試。會員中心 API 仍為規劃草案，尚未實作。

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
- `city` 長度最多 60 bytes；空字串視為未篩選。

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

## 會員中心 API（規劃中，尚未實作）

以下 API 需要登入，未登入預計回傳 HTTP 401，且使用者只能存取自己的資料。

| 方法與路徑 | Body | 預計回傳資料 |
| --- | --- | --- |
| GET `me.php` | 無 | `{username,email}` |
| PUT `me.php` | `{username,email}` | 更新結果 |
| GET `filters.php` | 無 | `[{id,name,filter}]` |
| POST `filters.php` | `{name,filter}` | 新增結果 |
| PUT `filters.php?id=` | `{name}` | 更新結果 |
| DELETE `filters.php?id=` | 無 | 刪除結果 |
| GET `watchlists.php` | 無 | `[{id,name,items:[{id,location_id,address,note}]}]` |
| POST `watchlists.php` | `{name}` | 新增結果 |
| PUT `watchlists.php?id=` | `{name}` | 更新結果 |
| DELETE `watchlists.php?id=` | 無 | 刪除結果 |
| DELETE `watchlists.php?item_id=` | 無 | 刪除收藏項目 |
| PUT `notes.php?item_id=` | `{note}` | 更新備註 |
| DELETE `notes.php?item_id=` | 無 | 刪除備註 |

補充：

- `filter` 預計對應 `filter_json` 欄位，使用 JSON 物件格式。
- 篩選條件儲存功能預計供首頁使用。
- 寫入類請求的 CSRF 防護方式，待會員系統整合時確認。
- 上述會員 API 的路徑、欄位與回應格式仍可能依整合結果調整。