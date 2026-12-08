# SafeRoad — 臺灣交通事故互動地圖與分析平台

國立臺灣海洋大學「資料庫系統」期末專題（5 人小組）。

## 專題目標

將政府公開的臺灣交通事故資料整理後匯入 **MySQL**，提供事故互動地圖、多條件篩選、統計分析，以及會員的個人化功能。

> 政府原始資料可能是「一件事故對應多筆當事者紀錄」。匯入前必須核對事故識別及去重規則，避免重複計算事故件數。

## 預計功能

- **事故地圖**：標記、群聚、單筆事故詳細資料、可視範圍查詢。
- **條件篩選**：年份、縣市、A1／A2、時段、天氣、當事者／車種類別。
- **統計分析**：月份／時段分布、縣市與年份比較。
- **會員功能**：註冊、登入、個人資料管理。
- **CRUD**：收藏查詢條件、關注清單、地點備註。
- **管理者功能**：批次匯入及維護事故資料。

## 技術規劃

| 層級 | 技術與狀態 |
| --- | --- |
| 前端 | HTML、CSS、JavaScript、Bootstrap |
| 地圖／圖表 | Leaflet、Chart.js |
| 後端 | PHP 8.1+、PDO（會員功能需啟用 `pdo_mysql`） |
| 資料庫 | MySQL（課程要求） |
| 資料匯入 | Python（pandas 等） |
| 版本控制 | Git / GitHub |

## 專案目錄

```text
SafeRoad/
├── README.md                         # 專題介紹、環境及啟動說明
├── .gitignore                        # 忽略本機設定與敏感資料
├── .editorconfig                     # 統一跨平台文字檔格式
├── .github/
│   └── pull_request_template.md      # PR 說明範本
├── public/                           # 對外公開的網站程式
│   ├── api/                          # 後端 API 路由
│   └── assets/                       # CSS、JavaScript、圖片
├── include/                          # 共用 PDO、Session、登入檢查與版面
├── src/                              # 預留的伺服器端程式目錄
├── database/
│   └── README.md                     # 未來加入 schema.sql、seed.sql 等
├── scripts/                          # 資料清理與匯入工具
└── docs/
    ├── README.md                     # 文件放置說明
    └── CONTRIBUTING.md               # Git／PR 共編規則
```

> 目前會員與資料庫的共用程式放在 `include/`。`src/`、`scripts/` 保留給後續開發。

## 安裝與啟動

### 啟動本機網站

需要 PHP 8.1 以上。在專案根目錄執行下列指令。

```bash
php -S 127.0.0.1:8000 -t public
```

再用瀏覽器開啟 <http://127.0.0.1:8000/index.php>。

- **一定要加 `-t public`**：網站的公開目錄是 `public/`。不可以把專案根目錄當成網站根目錄，否則 `.env`、`include/` 等不該公開的檔案可能被直接下載。
- 事故地圖的 `DATA_SOURCE=mock` 使用示範資料，網址加上 `?mock=1` 也可切到示範資料。事故 API 就緒時可用 `DATA_SOURCE=api`，規格見 [事故 API](docs/api/accidents.md)。

### 會員與收藏的本機資料庫

1. 啟動本機 MySQL 8.0，並確認 `php -m` 顯示 `pdo_mysql`。測試庫的初始化步驟見 [資料庫說明](database/README.md#本機會員功能測試)。
2. 將根目錄的 `.env.example` 複製為 `.env`。在本機 `.env` 設定 `DB_HOST`、`DB_PORT`、`DB_NAME=saferoad_test`、`DB_USER`、`DB_PASS`，使用只對測試庫授權的帳號。註解請另起一行。PHP 行程中非空的環境變數會優先於 `.env`。
3. 開啟 `register.php` 註冊，成功後到 `login.php` 用 Email 登入。頁首「登出」使用帶 CSRF token 的 POST，成功後回首頁。
4. 在事故地圖先按「套用篩選」，再按「收藏目前條件」。到會員中心的「我的篩選條件」查詢、改名、套用或刪除。已登入時，即使地圖使用 `?mock=1`，收藏仍寫入會員帳號。API 與測試狀態見 [收藏篩選條件 API](docs/api/filters.md)。

### 功能狀態

- **已完成**：會員註冊、登入、登出，以及 SavedFilters 的新增、查詢、改名、套用與刪除。
- **示範模式**：事故地圖、統計和比較可用示範事故資料。訪客的示範收藏，以及會員中心部分個人資料、清單和備註操作使用瀏覽器本機資料。
- **尚待整合**：正式事故資料與相關 API、Watchlists 的完整前後端流程，以及 Notes 和個人資料 API。

## 共同開發

所有組員請先閱讀 [Git／PR 共編規範](docs/CONTRIBUTING.md)。

- `main` 原則上為穩定、可展示版本；正式功能開發使用 `feature/...` 分支。
- 發 Pull Request 時，說明修改內容、測試結果，並邀請**至少一名非作者的組員**審查，確認後再合併。
- 涉及 Schema、API 回傳格式、Session 或權限的變動，請先告知相關組員。

> 是否能由 GitHub **強制**要求審查，取決於 Repository 所使用的 GitHub 方案及分支保護設定。即使未啟用強制規則，團隊仍應遵守審查約定。

## 資訊安全與資料

請勿提交 `.env`、密碼、連線憑證、會員真實個資或大量原始政府資料。使用不含機密的 `.env.example` 分享環境變數名稱；測試只使用少量可再散布資料。
