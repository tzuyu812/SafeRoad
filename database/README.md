# MySQL 資料庫

此資料夾預計放：

- `schema.sql`：正式確認後的建表與索引 SQL
- `seed.sql`：少量、不含個資的測試資料（可選）
- `data_dictionary.md`：原始政府 CSV 欄位與資料庫欄位對照（可選）

**尚未定案**：事故唯一識別方式、當事者與事故的分組規則、跨年度欄位統一方式。未核對原始資料前，不要把猜測的 Schema 視為最終版本。

## 本機會員功能測試

1. 在本機 MySQL 8.0 建立空的 `saferoad_test`，字元集使用 `utf8mb4`，排序規則可沿用 PR #4 的 `utf8mb4_unicode_ci`。
2. 目前會員分支尚無正式 `database/schema.sql`。以 PR #4 草案測試時，在 Workbench 選取 `saferoad_test`，略過草案開頭指向 `saferoad` 的 `CREATE DATABASE` 與 `USE`，依原順序執行建表語句。匯入前先確認工作階段的預設資料庫是 `saferoad_test`。
3. 將專案根目錄的本機 `.env` 設為 `DB_NAME=saferoad_test`，並填入可存取該測試庫的帳號。註冊、登入及 SavedFilters CRUD 從空表即可開始，無需匯入交通事故資料。

請勿上傳真實資料庫密碼、完整資料庫備份或大量原始 CSV/ZIP。
