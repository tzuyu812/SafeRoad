# SafeRoad API 共通規格

各端點的路徑、欄位與 `data` 結構以各自的規格為準。已實作並測試的 SavedFilters 與 Watchlists 保留現有契約。

## 端點狀態

| 端點 | 權限 | 目前狀態 |
| --- | --- | --- |
| `filters.php` | 會員 | 後端、地圖與會員中心已串接，通過本機 MySQL HTTP 與瀏覽器 CRUD 測試。[收藏篩選條件 API](filters.md) |
| `watchlists.php` | 會員 | 後端通過本機 MySQL HTTP 測試，會員中心已串接。PR #3 地圖彈窗、Session CSRF 與 Mock 地點隔離已合併。正式地圖加入須等事故明細提供真實地點 ID 後做端到端驗證。[關注清單 API 與整合條件](watchlists-integration.md) |
| `options.php`、`accidents.php`、`accident_detail.php` | 公開 | 此分支尚無正式端點，地圖使用 Mock 資料。[事故 API 草案](accidents.md) |
| `stats.php`、`compare.php` | 公開 | 此分支尚無正式端點，統計與比較由前端以 Mock 資料計算。[統計與比較草案](stats.md) |
| `me.php`、`notes.php` | 會員 | 此分支尚無正式端點。Mock 個人資料與訪客示範備註存在瀏覽器內，正式關注清單的備註暫回 `null`。[會員 API 摘要](stats.md) |

## JSON 與 HTTP 狀態

- API 回應使用 `Content-Type: application/json; charset=utf-8`。含本文的寫入請求使用 `Content-Type: application/json` 並送出 JSON 物件。
- 成功回應為 `{"ok":true,"data":…}`。已實作的端點以 200 回傳查詢、改名或刪除結果，新增回傳 201。刪除的 `data` 為 `null`。
- 失敗回應為 `{"ok":false,"error":{"code":"…","message":"…"}}`，並回傳對應的 HTTP 狀態。前端可用 `code` 分辨情境，`message` 用於顯示提示。

| HTTP | 常用 `error.code` | 情境 |
| --- | --- | --- |
| 400 | `bad_request` | 參數、欄位或 JSON 格式有誤。 |
| 401 | `unauthorized` | 會員端點缺少有效的登入 Session。 |
| 403 | `forbidden` | 會員寫入請求缺少有效的 CSRF token。 |
| 404 | `not_found` | 資源不存在，或不屬於目前會員。 |
| 405 | `method_not_allowed` | 不支援的 HTTP 方法。回應以 `Allow` 列出支援的方法。 |
| 409 | `already_exists`、`conflict` | 例如重複加入地點，或外鍵限制使刪除無法完成。以端點文件為準。 |
| 500 | `server_error` | 資料庫或伺服器錯誤，訊息不含 SQL、憑證或底層例外。 |

## 會員權限與 CSRF

- 會員端點使用 `require_login()` 從 Session 取得 `user_id`。新增的擁有者由 Session 決定。查詢、修改和刪除時都須限制本人資料，操作關注項目時透過所屬清單驗證。
- 會員 POST、PUT、DELETE 使用 `X-CSRF-Token` 傳送目前 Session 的 token，後端以 `csrf_is_valid()` 驗證。GET 只需符合端點的登入要求。
- 地圖的 `?mock=1` 可以切換事故資料來源。已登入會員在地圖儲存的篩選條件，以及在會員中心操作的收藏與清單，仍使用真實會員 API。Mock 地圖的關注清單存在頁面記憶體，重新整理會還原，與會員中心的真實清單分開。正式寫入條件見 [關注清單整合文件](watchlists-integration.md)。

## 資料型別

- 回應的 ID、件數、頁碼與座標使用 JSON 數字。`contains`、`has_more` 使用 JSON 布林。空集合回傳 `[]`；可省略或可為 `null` 的欄位依端點文件。
- 查詢字串的 ID 使用十進位正整數。若既有端點允許數字字串，例如 SavedFilters 的數字條件，保留該輸入格式與正規化規則。
- 事故時段沿用 `hour_from <= hour < hour_to`。起點可為 0，終點可為 24。
