# SafeRoad 共編規範（簡易版）

適用於所有組員，不要求具備軟體工程課程背景。這是團隊初始約定，可在組內討論後調整。

## 1. 分支

- `main`：原則上保持能啟動、能展示的版本，不直接在 `main` 開發。
- 每次新工作從最新的 `main` 建立功能分支。
- 命名範例：`feature/member-login`、`feature/accident-api`、`fix/map-filter`、`docs/api-contract`。
- 避免長時間使用同一條分支開發所有功能。

```bash
git switch main
git pull origin main
git switch -c feature/member-login
```

## 2. Commit 與 Push

- 一次 Commit 只集中處理一項有意義的修改。
- 訊息建議：`feat: add login API`、`fix: handle missing coordinates`、`docs: update API spec`。
- 開發過程可先 Commit；準備分享時 Push 分支。

```bash
git status
git add <你要加入的檔案>
git commit -m "feat: add login API"
git push -u origin feature/member-login
```

> Windows PowerShell 不要照抄 `<你要加入的檔案>` 這段占位字；請換成實際檔案路徑。

## 3. Pull Request（PR）

1. Push 功能分支，向 `main` 建立 PR。
2. 填寫 PR 範本：修改內容、如何測試、是否影響共用資料表或 API。
3. 邀請**至少一位非 PR 作者的組員**到 Files changed 檢查並提交 **Approve**，再合併進 `main`。只留言（Comment）不等於 Approve。
4. 若 Repository 方案無法啟用強制審查，這仍是**團隊約定**；緊急修復若需例外，應先在群組說明原因與已執行的測試。
5. 合併後，開新工作前先 Pull 最新 `main`。

## 4. 跨模組變更先通知

- 修改 `database/schema.sql`、欄位名稱、API 路由、登入 Session 格式時，先通知會使用它的組員。
- 前後端先約好 JSON 回應格式，例如成功與錯誤欄位，避免各自猜測。
- 不把真實密碼、`.env`、憑證或大型 CSV/ZIP 提交至 Git。
- 影響其他人的改動要寫明測試方式；遇到 Merge Conflict 先討論，不強制覆蓋他人程式。

## 5. 最低驗收

- 每個 PR 至少說明：做了什麼、怎麼測、測試結果。
- 尚未實作的功能請標註「待完成」，不要寫成已完成。
- 功能完成後至少在自己的電腦上跑過；整合前由另一位組員照 README 重現一次。

## 6. 專案目錄

- `public/`：網站對外頁面與 API；`public/assets/` 放前端靜態資源。
- `src/`：不應直接公開的後端共用程式。
- `database/`：資料庫建表 SQL、少量測試資料及資料字典。
- `scripts/`：Python 等資料清理與匯入腳本。
- `docs/`：ERD、系統設計、API 規格、整合測試紀錄。

修改路徑命名或增加跨模組設定前，先在 PR 註明並通知相關組員。
