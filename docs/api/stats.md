# 統計、比較與會員中心 API（草案，待後端與會員系統確認）

回應格式與錯誤碼同 [accidents.md](accidents.md)：`{"ok":true,"data":…}`／`{"ok":false,"error":{"code","message"}}`。

## 統計（訪客可用）

`GET api/stats.php?year=&city=`（空字串＝全部）

```json
{"ok":true,"data":{
  "summary":{"total":0,"a1":0,"a2":0,"deaths":0,"injuries":0},
  "monthly":{"labels":["1月"],"values":[0]},
  "hour":{"labels":["00–06"],"values":[0]},
  "party":{"labels":["機車"],"values":[0]},
  "weather":{"labels":["晴"],"values":[0]},
  "city":{"labels":["臺北市"],"values":[0]}
}}
```

- 件數以事故為單位。`party` 依大類別計算，一件事故在同一類別只計一次（避免當事者造成重複計數）。
- `city` 依件數由大到小。

`GET api/compare.php?mode=year|city&items=2023,2024`

```json
{"ok":true,"data":{"labels":["2023","2024"],"series":{"accidents":[0,0],"deaths":[0,0],"injuries":[0,0]}}}
```

## 會員（需登入，未登入回 401；只能存取本人資料）

| 方法與路徑 | Body | data |
| --- | --- | --- |
| GET `me.php` | | `{username,email}` |
| PUT `me.php` | `{username,email}` | |
| GET `filters.php` | | `[{id,name,filter}]`（filter 為 filter_json 的物件） |
| POST `filters.php`（首頁已使用） | `{name,filter}` | |
| PUT／DELETE `filters.php?id=` | PUT：`{name}` | |
| GET `watchlists.php` | | `[{id,name,items:[{id,location_id,address,note}]}]` |
| POST `watchlists.php` | `{name}` | |
| PUT／DELETE `watchlists.php?id=` | PUT：`{name}` | |
| DELETE `watchlists.php?item_id=` | | |
| PUT／DELETE `notes.php?item_id=` | PUT：`{note}` | |

寫入類請求的 CSRF 防護方式待會員系統決定。
