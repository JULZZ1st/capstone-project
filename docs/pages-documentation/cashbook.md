# COA Annex 8 Cashbook

> Bank Transactions links to the existing Cashbook bank-deposit form. It does not duplicate deposits or bypass the Cashbook source allocation, supporting-slip validation, audit event, or linked bank-ledger creation.

## Purpose and reference

The Cashbook records supported cash activity for a selected month and year, keeps separate balances for Cash in Local Treasury and Cash in Bank, and provides a printable/exportable Annex 8-shaped report. The official reference is [COA Circular No. 2015-011](https://www.coa.gov.ph/wpfd_file/coa-circular-no-2015-011-december-1-2015/), specifically the [official Annex 8 template and instructions](https://coa.gov.ph/wp-content/uploads/ABC-Help/Financial_Management_Brgy/annex8.htm).

The official form requires Date, Particulars, Reference, Local Treasury Collections/Deposits/Balance, Cash in Bank Deposits/Checks Issued/Balance, Cash Advance, Petty Cash, beginning and ending balances, and Treasurer certification. The application implements the supported Local Treasury and Cash in Bank portions and retains Cash Advance and Petty Cash columns as `N/A` because those workflows are outside the current system scope.

## Implemented scope

- Month/year filtering, Barangay name, reporting period, and configured Barangay Treasurer name.
- Beginning Balance, Total Cash In, Total Cash Out, and Ending Cash Balance cards.
- Separate Local Treasury and LandBank balances, including running balances.
- Grouped responsive Annex 8 table headers with beginning, transaction, and ending rows.
- PDF and CSV Annex 8 exports plus browser printing. Export ending totals are placed in their corresponding Local Treasury and Cash in Bank columns; bank interest is included in Cash in Bank deposits rather than Local Treasury collections.
- Staff-only Record Bank Deposit action with duplicate-reference and available-cash validation.
- Staff-only Bank Interest Earned, Bank Service Charges, and Bank Taxes/Withholding Tax adjustments.
- Monthly internal state: Draft, Pending Verification, Verified, and Returned for Correction.
- Staff submission and Admin verification/return with audit events and verified-period locking.

## Current page layout

The Cashbook page uses a compact light-theme layout aligned to the Annex 8 workflow: the header places the barangay, reporting period, Treasurer, and a compact Export menu together; four equal KPI cards appear in one row on wide desktop screens; Local Treasury and LandBank balances appear in a two-card row; and the Cashbook Transactions toolbar combines the period selector with the Staff-only adjustment and bank-deposit actions. Month and Year use the shared `report-filter-select` treatment and autosubmit interaction used by the Reports/Donations-area filters. Export uses the shared primary `ui-button` and menu treatment; toolbar actions use the shared primary/secondary `ui-button` styles with matching icons, 40px height, spacing, and hover/focus states. Bank Adjustment and Record Bank Deposit open dedicated Staff-only pages with a `Back to Cashbook` link. The selected `year` and `month` are carried into those pages and into the success redirect. The scope notice is intentionally compact, while the full grouped Annex 8 ledger remains horizontally scrollable inside its table container. Monthly Certification & Admin Verification is collapsed by default to save vertical space; its header keeps the title, status badge, and rotating chevron visible. Expanding it reveals the shaded certification statement, three equal Treasurer/Prepared By/Verified By cards, paired reporting-end and certification-date fields, a full-width remarks textarea, and a bottom action row with a smooth height/opacity transition. Open periods show an informational notice and a disabled submission button.

Responsive behavior was checked at 1440px, 1024px, and 390px browser widths. Desktop uses four KPI columns, tablet uses two, mobile stacks them, and the page body does not overflow horizontally; only the wide ledger table scrolls when required.

## Report Generator integration

The `Cashbook Ledger (COA Annex 8)` option in `/reports` calls the same `CashbookService` used by this dedicated page. Monthly is a read-only Annex 8 preview with four KPI cards, Local Treasury and LandBank balances, grouped ledger, running balances, ending balances, and compact certification status; it does not display mutation or certification actions. Daily shows a selected-day cash movement summary, and Yearly shows January–December beginning/in/out/ending totals. Daily and yearly views are explicitly reporting previews, not official Annex 8 documents. Monthly `Export Annex 8` uses the existing Cashbook PDF, CSV, and browser Print behavior; daily/yearly use labeled summary exports.

The service loads supported transactions through the selected period end, uses earlier activity only for beginning balances, and displays only rows inside the selected month. This prevents September activity from appearing as December ledger rows while preserving carry-forward balances. Internal Local Treasury deposits are shown in the two account columns but remain excluded from combined cash-in and cash-out totals. October, November, and December 2026 comparisons should match the dedicated Cashbook page for the same selected month.

## Automatic sources and classifications

Cashbook data is read from existing authoritative records; Staff does not re-encode donations or fund releases.

| Source | Classification |
|---|---|
| Verified, active cash donation with payment method `cash` | Local Treasury collection |
| Verified, active bank transfer or check donation | Cash in Bank deposit using its reconciliation/registered bank account |
| Legacy Maya/GCash/other donation with an explicit bank account | Cash in Bank deposit; records without settlement destination are excluded |
| Approved, active disbursement with a recorded payment | Local cash outflow for cash payment; Cash in Bank checks/bank deductions for check/bank transfer |
| Bank deposit recorded from Local Treasury | Local Treasury deposit and equal Cash in Bank deposit; excluded from Total Cash In/Out |
| Bank adjustment | Cash in Bank inflow or outflow |

Pending, rejected, cancelled, voided, and unpaid approved requests do not affect active balances. An approved request is not deducted until an actual payment/release exists. Checks retain their book transaction when the payment is posted, even if the bank statement has not cleared them.

## Balance calculations

For each row:

- Local Treasury balance = prior Local Treasury balance + collections - local cash outflows - deposits.
- Cash in Bank balance = prior Cash in Bank balance + bank deposits - checks/bank deductions.
- Ending Cash Balance = ending Local Treasury balance + ending Cash in Bank balance.
- Total Cash In includes external verified collections/deposits and positive bank adjustments.
- Total Cash Out includes actual released payments and negative bank adjustments.

Cheque statuses in Bank Transactions do not create a second Cashbook posting. Incoming uncleared checks remain outside available cash; outgoing checks use the existing released payment as the single book deduction, including after clearance. Bounced or cancelled checks require the existing audited correction workflow if a Cashbook reversal is necessary.

When an incoming verified cheque or PDC is confirmed Cleared with a status reference and explanation, `ClearIncomingCheque` creates or reuses exactly one reconciled `BankLedgerEntry` linked to the source contribution. The posting uses the configured bank account and clearance date. `CashbookService` recognizes that linked cleared source as bank inflow; it does not create a new donation or Local Treasury transfer. Repeated clearance is idempotent, exact existing unmatched bank rows are reused, and verified Cashbook or reconciliation periods reject the operation before the source status can be committed.
- Internal Local Treasury-to-LandBank deposits affect the two account balances but do not change combined cash or KPI totals.
- Beginning balances are carried from all prior supported transactions for the selected workspace/account.

## Record Bank Deposit

Staff opens `+ Record Bank Deposit` and supplies deposit date, amount, deposit slip/reference, bank account, source of funds, remarks, and a required validated PDF/image deposit slip. The page displays the available Local Treasury balance and a text-only live preview showing the Local Treasury deduction, LandBank increase, and remaining Local Treasury balance. The service checks available Local Treasury cash, then creates the Cashbook deposit and a linked unmatched bank-ledger deposit inside one database transaction. The linked bank-ledger row makes the transaction available for Bank Reconciliation.

Only verified physical cash donations with an undeposited balance appear in Source of Funds. A source contribution may be allocated across multiple deposits, but each allocation is rechecked under a row lock and cannot exceed its remaining amount. The reference is unique within the workspace. A deposit over available undeposited Local Treasury cash, a duplicate source allocation, a wrong-period/future date, or a missing/invalid deposit slip is rejected. Statement import recognizes a matching Cashbook deposit by account, date, amount, and reference and updates the existing linked bank row instead of creating a duplicate. Deposits remain internal transfers: they change Local Treasury and LandBank balances equally and do not increase combined cash or income.

The validated deposit slip is required and accepts PDF, JPG, JPEG, or PNG up to 10 MB. The upload is validated server-side and retained with the Cashbook deposit record. Spreadsheet statement uploads do not belong to the Cashbook deposit form; `.xls` files are unsupported and must be converted to `.xlsx` or `.csv` for Bank Statement Reconciliation.

## Bank adjustments

Staff selects Bank Interest Earned (+), Bank Service Charge (-), or Withholding Tax (-) and supplies date, amount, bank reference, particulars, explanation, and optional evidence. The form displays a live green/red “Effect on Cash in Bank” indicator based on the selected type and entered amount. The transaction date is constrained in the UI and server-side to the selected Cashbook reporting month and cannot be after the current date in `CASHBOOK_TIMEZONE` (default `Asia/Manila`). The existing `cashbook_adjusting_entries` table is preserved and extended with adjustment type and evidence path. References are unique per workspace, verified periods reject new adjustments, entries cannot be edited or deleted through the Cashbook, and creation is audited. Controlled corrections must use the existing audited reconciliation/correction process.

The existing Bank Reconciliation workflow supports outstanding checks, deposits in transit, and `recording_error` discrepancy classifications, including Admin correction requests. Returned/bounced checks are not a separate Cashbook adjustment type in the current schema; no new adjustment type was added to avoid duplicate postings. Book-error corrections remain in the controlled reconciliation/correction workflow rather than being manually posted as a second bank adjustment.

## Bank Reconciliation integration

`ReconciliationPeriodService` uses the selected period and bank account's Cash in Bank delta from `CashbookService`, not the combined Local Treasury plus Bank balance. Existing statement matching, outstanding checks, deposits in transit, bank adjustments, discrepancy workflow, duplicate prevention, locking, Admin approval, and audit events remain in place.

## Certification and verification

The PDF includes the official Annex 8 certification wording and Treasurer signature/date fields. The configured Treasurer name comes from `BARANGAY_TREASURER_NAME`, with `Barangay Treasurer` as the clean demo fallback when the setting is absent. The same resolved value is used in the header and certification block. The system does not treat an Admin as the Punong Barangay or as a legal signatory.

Staff submits a selected month through `cashbook.certification.submit`. The server now uses `CASHBOOK_TIMEZONE` (default `Asia/Manila`) to determine whether the reporting period has ended. Current or future periods remain Draft and are rejected with an explanatory validation error; completed months may be submitted late. `certification_date` is distinct from the reporting period end: it cannot be future-dated and must be on or after the period end. The UI displays the reporting period end and the dynamic Manila-date default, while the official certification wording remains: “I hereby certify that the foregoing is a correct and complete record of all my collections, deposits/remittances and balances of my accounts in the Cash - In Local Treasury, Cash in Bank, Cash Advances, and Petty Cash as of [period end].”

`prepared_by`, `submitted_at`, `verified_by`, `verified_at`, `returned_by`, `returned_at`, and `status` are populated from the certification record and its User relationships. Staff-only submission and Admin-only verification/return enforce maker-checker separation server-side. Verified certifications are locked by `isLocked()` and cannot be resubmitted; Admin verification is not a legal Treasurer or Punong Barangay signature.

## Permissions

| Action | Staff | Admin |
|---|---:|---:|
| View Cashbook and account balances | Yes | Yes |
| Record bank deposit | Yes | No |
| Add bank adjustment | Yes | No |
| Submit monthly Cashbook | Yes | No |
| Verify/return Cashbook | No | Yes |
| Generate, print, export | Yes | Yes |

Authorization is enforced in Form Requests, route middleware, controller checks, workspace-scoped model queries, and export endpoints. Sidebar visibility is not the security boundary.

## Files and routes

- `app/Services/Cashbook/CashbookService.php` - source classification and balance calculations.
- `app/Http/Controllers/CashbookController.php` - page, deposit, adjustment, certification, and exports.
- `app/Models/CashbookAdjustingEntry.php`, `CashbookBankDeposit.php`, and `CashbookCertification.php`.
- `app/Http/Requests/Cashbook/` - deposit, adjustment, submit, and review validation/authorization.
- `resources/views/cashbook/index.blade.php` - responsive page, grouped table, modals, and verification UI.
- `resources/views/reports/pdf/cashbook-annex-8.blade.php` - Annex 8 PDF.
- `database/migrations/2026_12_04_000003_add_cashbook_annex8_support.php` - deposit, certification, adjustment evidence/type, and bank-ledger linkage schema.
- `database/migrations/2026_12_04_000004_add_source_contribution_to_cashbook_deposits.php` - additive source-donation link used for partial deposit allocation and duplicate-allocation prevention.
- `routes/web.php`: `cashbook.index`, `cashbook.export.csv`, `cashbook.export.pdf`, `cashbook.bank-deposits.store`, `cashbook.adjusting-entries.store`, and certification routes.
- `routes/web.php`: also `cashbook.bank-deposits.create` and `cashbook.adjusting-entries.create` for the dedicated Staff entry pages.
- `resources/views/cashbook/bank-deposit.blade.php` and `bank-adjustment.blade.php` - dedicated entry forms using the existing POST Form Requests and submission endpoints. The deposit page provides available-balance/source allocation controls, text-only transfer preview, required slip upload, and selected-period date bounds; the bank-adjustment page provides the live effect indicator, signed type labels, and selected-period date bounds.

## Setup and testing

Latest upload regression verification: the required deposit-slip field remains PDF/JPG/JPEG/PNG-only and the Bank Transactions statement workflow rejects `.xls` before parsing. The focused suite passed 45 tests and 229 assertions, including Cashbook deposit/adjustment workflows, scanned statement storage/preview, manual statement encoding, and `.xls` conversion guidance. Playwright isolated-browser checks confirmed the digital XLSX fixture selection, scanned PDF option, and frontend legacy-XLS rejection message.

Apply the additive migration without resetting the database:

```bash
php artisan migrate --path=database/migrations/2026_12_04_000003_add_cashbook_annex8_support.php --force
php artisan migrate --path=database/migrations/2026_12_04_000004_add_source_contribution_to_cashbook_deposits.php --force
```

Focused tests:

```bash
php artisan test tests/Feature/CashbookAnnex8Test.php tests/Feature/StaffRoleTest.php
```

The final audit added carry-forward, selected-bank-account, retained-development-fixture, dedicated-entry-page, timezone, completed-period, current-period, late-submission, certification-date, and adjustment-date assertions. `CashbookAnnex8Test` covers rejection of future and wrong-period adjustment dates. Playwright MCP verified the adjustment page’s live positive/negative effect indicator and selected-period date bounds.

Playwright MCP verified Staff login and Cashbook rendering, grouped table headers, separate balances, the deposit modal, adjustment controls, certification controls, Admin visibility, and PDF/CSV links. The actual downloads were inspected and copied to `output/playwright/`:

- `cashbook-annex-8-2026-12.csv` contains the Annex 8 header, 13 columns, beginning/ending rows, certification text, correctly positioned ending totals, and `N/A` values for all Cash Advance/Petty Cash fields.
- `cashbook-annex-8-2026-12.pdf` is a regenerated valid `%PDF-1.7` file (879,859 bytes, two page objects and two media boxes) from the grouped Annex 8 headings: Date, Particulars, Reference, Local Treasury, Cash in Bank, Cash Advance, Petty Cash, beginning/ending balances, and certification. The ending row now places Local Treasury collections/deposits and Cash in Bank deposits/bank deductions under the correct grouped headers. A PDF text-extraction utility was not installed, so the binary inspection was supplemented by the exact Blade source used to generate the file.
- Screenshot: `output/playwright/cashbook-annex8-staff.png`.

The deposit allocation enhancement was verified separately: `CashbookAnnex8Test` passed 10 tests and 78 assertions, including required-slip validation, verified source selection, partial allocation, over-allocation rejection, and internal-transfer behavior. Playwright MCP verified the dynamic available Local Treasury balance, source selector, required slip input, selected-period date bounds, no horizontal overflow, and the live `−₱1,000.00` Local Treasury / `+₱1,000.00` LandBank / `₱1,500.00` remaining-balance preview. Screenshot: `output/playwright/cashbook-bank-deposit-enhanced.png`.

## Limitations

Cash Advance and Petty Cash workflows, balances, and source models do not exist in the current system. The Annex 8 PDF/CSV exports identify every related field as `N/A` and include a scope note rather than inventing values; the existing HTML table still contains legacy `Unsupported` cell labels and is a remaining presentation cleanup item. The configured Treasurer name and signature are presentation fields; no legal digital signature is created. Development-only references listed in `config/cashbook.php` are hidden by default in local/testing Cashbook reports and exports, while the underlying row and audit history remain unchanged. `CASHBOOK_HIDE_DEVELOPMENT_ENTRIES=false` is the controlled override when an audit needs to inspect them. The current shared development database contains one retained development-only adjustment, `AUDIT-STAFF-20261204-INT` for 1.00, created during a prior browser audit; it was not deleted or rewritten. The shared database still has the previously documented PSGC/regions migration-history mismatch, so the exact additive migration path is preferred over a full migration/reset.
