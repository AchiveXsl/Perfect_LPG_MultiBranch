# System Date — browser test cases

Spec: `tests/e2e/systemdate.spec.mjs`. Run headed: `npx playwright test tests/e2e/systemdate.spec.mjs --headed --reporter=line`.

| Case | What is checked | Status |
|---|---|---|
| SD-00 | Setup: filled opening stock dated 10 days back (free on the back date) | PASS |
| SD-01 | Top bar shows the System Date after the branch switch; today by default, not highlighted | PASS |
| SD-02 | A back date is amber with "Back-dated", shown on every page with the notice, and kept after sign-out / sign-in | PASS |
| SD-03 | A future date is allowed and labelled "Future"; Follow today returns to today | PASS |
| SD-04 | POS time, purchase date, receipt date and sale history open on the System Date | PASS |
| SD-05 | Cash of a back date is refused while today's session is open; popup explains why with Go to Counter Cash / Change System Date | PASS |
| SD-06 | A back-dated cash sale is dated the System Date and goes into that day's session | PASS |
| SD-07 | A back-dated sale on a cylinder picked by hand that a sale already used today is blocked; popup names the sale, explains why and offers the fixes (changed 2026-12-11: a void no longer conflicts) | PASS |
| SD-08 | POS offers only stock that was free on the System Date | PASS |
| SD-09 | Each branch keeps its own System Date | PASS (full run with 2 branches; skips on a 1-branch DB) |
| SD-10 | System Date changes are in the audit log | PASS |
| SD-11 | Default (one session per day off): a session stays open across dates and takes back-dated cash | PASS |
| SD-12 | Back date ignores the time: an entry at 18:00 (later than the real clock is fine), then a 17:00 sale on the same back date uses that cylinder; POS shows all KG left; voids restore it | PASS |
| SD-13 | Today keeps the time check: a sale at 00:01 today cannot use a cylinder a sale at the current time today moved | PASS |
| SD-14 | A back-dated sale voided from today puts the gas back at the sale date: the POS on that date offers it again and the corrected sale is posted on that date | not run |
| TB-01, TB-02 (transfer-backdate.spec) | Changed 2026-12-01: on a back date a dispatch / receipt earlier than the last movement on the same date is accepted and recorded at that movement time (TB-01 send-back then cancel, TB-02 receipt at 09:00 for a 10:00 dispatch) | PASS |
| TB-04 (transfer-backdate.spec) | Added 2026-12-10: a transfer cancelled back to its dispatch time does not block the cylinder on an earlier date (sent on day X, cancelled, sent again on day X-1); a cancel dated later than the dispatch still blocks earlier dates | PASS |

## Progress
| Date | Run | Result | Notes |
|---|---|---|---|
| 2026-11-26 | Run 2, portable PHP 8.3 + MySQL 8.4, fresh DB | SD-01..04 PASS, SD-05 FAIL (test-only), SD-06..10 not run | Other suites: 20 passed, 4 failed (CS-03, E2E-004, MB-SETUP, RT-03) not yet compared with main. |
| 2026-11-26 | Full suite, one spec at a time, fresh DB | 95 pass / 14 fail / 2 skip | No failure from System Date code. Fails: UI-09 (single-threaded PHP test server), multibranch MB-13/16/17/18 (absolute stock totals after other specs), MB-27/30 (back-dated cash session left open by SD tests, now cleaned up), runtime E2E-004..007/012/013 (QA seed customer QA-E2E-CUST and C6 type not in repo). |
| 2026-11-26 | SD fixes re-run, fresh DB | SD-00..08, SD-10 PASS; SD-09 skip (1 branch) | Added SD-00 stock setup, afterEach reset (date today, cash closed), SD-07 real time, popup reload wait. |
| 2026-11-27 | Full gate run 9: fresh DB, migrations twice, all specs one at a time on nginx + 4 php-cgi | **115 / 115 PASS, 0 fail** | pricing 57, custody 9, multibranch 23, systemdate 11, runtime 15. Fixes since run 1: local assets (no CDN), transfer date "now" window, overnight cash session when following today, runtime QA seed, multibranch stock baseline, test timing fixes. |
| 2026-11-27 | Cash session per day setting (migration 055), impacted areas only (owner choice) | setup 9/9, systemdate 11 pass + SD-09 skip (1-branch DB), runtime 15/15 | Migrations 054+055 run twice clean. Production dump copy: no existing data changed, all branches default off (01-Nov session keeps working). SD-05 runs with the setting on, SD-11 with it off. |
| 2026-11-27 | Cash receipt void: choose where the cash reversal goes (impacted only) | setup 9/9, receipt-void RV-01..04 4/4, systemdate 11 + 1 skip, runtime 15/15 | New spec tests/e2e/receipt-void.spec.mjs. |
| 2026-11-30 | Customer receipt void from Receipt History + stored void details (migration 056), receipt void only (owner scope) | receipt-void RV-01..08 **8/8 PASS** on Railway | Run on the Railway deploy (no local MySQL). Migration 056 ran there via the login migration page. RV-05..08 new. Helpers search DataTables / show 100 rows so re-runs on a used DB find their rows. systemdate and runtime not part of this scope. |
| 2026-11-30 | Transfer Cancel popup: "Back in stock from", default = dispatch time (PR #21) | transfer-backdate TB-01..03 **3/3 PASS** on Railway (4cc9a16) | TB-03 new: dispatch on a back date, cancel with System Date on today (popup defaults to the dispatch time), re-send the same cylinder on the back date. No migration. |
| 2026-12-01 | Gas Decanting by type and count, gas lost, void (PR #23, #24, migration 057) | decant DC-01..03 **3/3 PASS**, transfer-backdate TB-01..03 **3/3 PASS** on Railway (487e616) | Migration 057 ran via the login migration page. First run DC-02 failed: a stale preview reply overwrote the Check panel; fixed in PR #24 (only the latest reply renders), rerun 3/3. |
| 2026-12-01 | Back-dated transactions: stock check by date, not time (PR #28, includes #27) | systemdate **14/14 PASS** (SD-00..06 run 2, SD-00 + SD-07..13 run 3, SD-10 run 4), transfer-backdate **3/3 PASS**, decant DC-01..04 **4/4 PASS** on Railway (cbb442d); multibranch **not run** | Test-only fixes: SD-00 turns POS source cylinder selection off (on in Railway Head Office) and restores it, re-run on the same day accepts the existing opening entry; SD-10 searches the paged audit table; TB-02 expects the new back-date rule. SD-07 run 2 failed once on a dropped Railway connection (socket hang up), passed on rerun. multibranch MB-00 needs a fresh DB with only the Head Office (Railway already has Branch 2), so it cannot run there. |
| 2026-12-10 | Cancelled transfers no longer block cylinders on earlier dates (PR #41, TimelineGuard::notNoOpSql) | transfer-backdate TB-01..04 **4/4 PASS**, systemdate **13/14** (SD-00..07 run 2, SD-09..13 run 3), decant DC-01..04 **4/4 PASS** on Railway (fb67088) | SD-08 FAIL, known before this change: Railway has orphan cylinders without movements from the earlier partial production copy, so the POS offers stock on 2000-01-03; needs the Railway clean restore. Run 1 of systemdate: SD-06 timed out while Railway stalled for 2 minutes (page loads afterwards 0.6 to 1.8 s), passed on run 2. No migration. |
