# SafeRoad：臺灣交通事故互動地圖與分析平台

國立臺灣海洋大學 115-1「資料庫系統」期末專題（第 2 組）。

SafeRoad 以 MySQL 儲存交通事故資料，讓使用者在地圖上查詢事故、查看統計，會員可收藏篩選條件與關注地點。

## 功能

| 功能 | 說明 |
| --- | --- |
| 事故地圖 | 區域統計、標記群聚、熱力圖、單筆詳細資料；依年份、縣市、鄉鎮市區、A1／A2、時段、天氣、車種篩選 |
| 統計分析 | 事故、A1、A2 件數，以及月份、時段、車種、天氣、縣市五張圖 |
| 事故比較 | 比較年份或縣市的事故件數與死傷人數 |
| 會員 | 註冊、登入、登出、修改個人資料 |
| 收藏條件 | 新增、查詢、改名、套用、刪除 |
| 關注清單 | 清單新增、改名、刪除；加入與移除地點 |
| 地點備註 | 新增、修改、刪除，每個清單項目最多一則 |

A1 為當場或 24 小時內死亡的事故；A2 為受傷，或超過 24 小時後死亡的事故。

## 技術

- 前端：HTML、CSS、JavaScript、Bootstrap 5、Leaflet、Chart.js（由 CDN 載入，需連網）
- 後端：PHP 8.1+、PDO（`pdo_mysql`）
- 資料庫：MySQL 8.0.16+（utf8mb4、InnoDB）

## 快速開始

### 示範模式（不需資料庫）

```bash
cp .env.example .env
php -S 127.0.0.1:8000 -t public
```

開啟 <http://127.0.0.1:8000/index.php>。`.env.example` 預設 `DATA_SOURCE=mock`，地圖、統計、比較使用 `public/assets/mock/demo-data.json` 的假資料，**不是真實事故**。

### 資料庫模式

1. 建立資料庫與資料表。`schema.sql` 會建立 `saferoad` 資料庫，並寫入 7 種天候。

   ```bash
   mysql -u root -p --default-character-set=utf8mb4 < database/schema.sql
   ```

2. 編輯 `.env`：

   ```ini
   DATA_SOURCE=api
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=saferoad
   DB_USER=你的帳號
   DB_PASS=你的密碼
   ```

3. 啟動網站：

   ```bash
   php -S 127.0.0.1:8000 -t public
   ```

4. 在 `register.php` 註冊（密碼 12–72 位元組），再用 Email 登入。

`schema.sql` 不含事故資料，需另外匯入，地圖與統計才有內容。

> 請務必加上 `-t public`，避免 `.env` 與 `include/` 被直接下載。

網址加上 `?mock=1` 可暫時切回示範資料。已登入會員的收藏、清單等操作仍寫入資料庫。

## 資料庫

共 12 個資料表，完整定義見 [`database/schema.sql`](database/schema.sql)。

| 分類 | 資料表 |
| --- | --- |
| 事故 | `Accidents`、`AccidentVehicles`、`Locations`、`WeatherConditions`、`VehicleTypes` |
| 會員 | `Users`、`SavedFilters`、`Watchlists`、`WatchlistItems`、`Notes` |
| 匯入紀錄 | `ImportBatches`、`ImportErrors` |

## API

路徑位於 `public/api/`，回應格式為 `{"ok": true, "data": ...}` 或 `{"ok": false, "error": {"code", "message"}}`。

| 端點 | 方法 | 權限 | 用途 |
| --- | --- | --- | --- |
| `options.php` | GET | 公開 | 篩選選項 |
| `accidents.php` | GET | 公開 | 地圖範圍內的事故（`points` 或 `grid`） |
| `accident_detail.php` | GET | 公開 | 單筆事故與當事者 |
| `stats.php` | GET | 公開 | 統計分析 |
| `compare.php` | GET | 公開 | 年份／縣市比較（2 至 10 項） |
| `me.php` | GET、PUT | 會員 | 個人資料 |
| `filters.php` | GET、POST、PUT、DELETE | 會員 | 收藏條件 |
| `watchlists.php` | GET、POST、PUT、DELETE | 會員 | 關注清單與項目 |
| `notes.php` | PUT、DELETE | 會員 | 地點備註 |

會員端點的寫入請求需在 `X-CSRF-Token` 標頭帶入 Session 的 token。

## 安全設計

- 密碼以 `password_hash()` 雜湊儲存
- 登入成功後更換 Session ID
- 寫入請求檢查 CSRF token
- SQL 使用者輸入以 prepared statement 帶入
- 會員只能存取自己的資料

## 目錄

```text
public/     網站頁面、API、CSS、JavaScript、示範資料
include/    資料庫連線、登入檢查、共用版面
database/   schema.sql
docs/       協作規範、API 文件、測試紀錄
```

`docs/` 內部分文件記錄開發中的狀態，若與本文件不同，以本文件與程式碼為準。

## 目前限制

- 管理者匯入介面尚未完成，版本庫未收錄資料匯入程式。
- 資料表可收藏單筆事故，但網站目前只支援收藏地點。
- 收藏目前條件前，需先按「套用篩選」，否則儲存的是上一次套用的條件。
- 地圖的個別事故模式最多載入 5,000 筆。

## 組員與分工

| 姓名 | 負責項目 |
| --- | --- |
| 鄭羽珊 | 前端事故地圖、篩選面板、熱力圖 |
| 陳姿羽 | 會員系統、權限檢查、收藏條件／關注清單／備註 API |
| 林盈蓁 | 事故查詢與統計 API、索引與效能調校 |
| 楊孟芸 | 資料庫設計、資料清理與匯入 |
| 陳思琦 | 統計圖表、比較頁、會員中心頁面、整合測試與報告整理 |

協作流程見 [docs/CONTRIBUTING.md](docs/CONTRIBUTING.md)。請勿提交 `.env`、密碼、會員個資或大量原始政府資料。
