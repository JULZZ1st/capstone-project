# Merged-Branch Regression Audit

**Date:** 2026-12-06
**Branch:** `gina`
**Scope:** Audit of the 49 remaining Laravel failures after merging `julius` and `neziel` into `gina`.

The original audit was audit-only. This document now includes the Task 1 implementation follow-up; no financial records or database records were changed.

## Executive summary

The complete Laravel run produced **49 failed, 601 passed, and 3,342 assertions**. The failures are concentrated in Donation/Donor workflows and stale role or fixture expectations. The completed Bank Transactions, Cashbook, Bank Reconciliation, and Report Generator areas did not reproduce failures in the focused regression run: **148 passed, 908 assertions**.

The most important confirmed application issue is an authorization inversion in donation approval workflows. The approved role documentation states that Staff records donations while Admin verifies donations and performs restricted approvals. The merged routes and `ContributionPolicy` currently authorize several verification and certificate actions for Staff and reject Admin. That is a real regression, not merely a stale assertion.

Most Donor Management and category-management failures use Admin actors for operations now deliberately restricted to Staff. Those are stale tests or fixtures if the approved Staff-managed workflow is retained. A smaller number of failures are stale validation/response expectations, incomplete PDC test fixtures, or require separate investigation before classification as an application defect.

## Test evidence

### Full suite

Command:

```text
php artisan test --compact
```

Result:

```text
49 failed, 601 passed, 3,342 assertions
```

### Focused financial and reporting regression suite

Commanded against Bank Transactions, Bank Reconciliation, Cheque Status, Cashbook Annex 8, Annex 11, Report Generator, and Financial Ledger builders.

Result:

```text
148 passed, 908 assertions
```

This covered dedicated deposits and withdrawals, legacy route redirects, cheque pagination and PDC persistence, withdrawal-slip handling, statement import and duplicate rejection, clearance matching, Cashbook balances and exports, Annex 11 calculations and exports, and Report Generator report types and filters.

### Interpretation

The focused pass does not prove that every browser workflow is defect-free, but it provides no evidence that the merged branches regressed the completed Bank Transactions, Cashbook, Bank Reconciliation, or Report Generator implementations. The 49 failures below must be resolved or reclassified separately.

## Failure inventory

| Test file | Failures | Primary symptom or area |
|---|---:|---|
| `DonorManagementTest` | 11 | Admin is used for Staff-managed donor mutations/forms and legacy donor UI expectations |
| `DonorInteractionRegressionTest` | 9 | Admin actor used for donor creation/edit/delete and donor-directory interactions |
| `DonationsPortalTest` | 8 | Donation approval role inversion plus an incomplete cheque fixture |
| `InputValidationRegressionTest` | 4 | Admin fixture receives 403 before validation on role-restricted routes |
| `UiWorkflowRegressionTest` | 4 | Donation approval role inversion and Admin category mutation fixture |
| `WorkflowIntegrityRegressionTest` | 3 | Admin donation status/certificate workflow blocked by current policy |
| `CashDonationDocumentValidationTest` | 2 | Admin verification/document-request workflow blocked by current policy |
| `DefenseReadinessRegressionTest` | 2 | Admin used for Staff-only custom category/subcategory mutations |
| `DocumentUploadAtomicityTest` | 2 | Certificate workflow reaches authorization failure before atomicity behavior |
| `DisbursementWorkflowTest` | 2 | Duplicate-payment response expectation and legacy reconciliation navigation |
| `SampleBarangayDataSeederTest` | 1 | Dated bank totals expected by fixture are not included in seeded reconciliation calculation |
| `VerifiedWorkflowBugsTest` | 1 | Admin certificate/verification workflow is blocked |
| **Total** | **49** | |

## Root-cause assessment

### 1. Confirmed application regression: donation approval RBAC inversion — resolved in Task 1

**Evidence:**

- `docs/pages-documentation/staff-role.md` states that Staff creates and records donations, while Admin verifies donations and handles restricted approvals.
- `routes/web.php` places donation verification, document requests, deed handling, and certificate routes under `role:staff`.
- `app/Policies/ContributionPolicy.php` currently gives Staff the `verify`, `requestDocuments`, and `issueCertificate` abilities and does not permit the Admin actor expected by the approved workflow.
- The failing tests use Admin for verification/document-request/certificate operations and include a Staff-negative test that now sees the opposite result.

**Affected failures:** portions of `DonationsPortalTest` (approval, verification, rejection, certificate issuance), `CashDonationDocumentValidationTest`, `DocumentUploadAtomicityTest`, `UiWorkflowRegressionTest`, `WorkflowIntegrityRegressionTest`, and `VerifiedWorkflowBugsTest`.

**Assessment before Task 1:** Actual application authorization regression. The underlying transaction, document, and audit behavior could not be evaluated reliably while the role gate was inverted.

**Task 1 implementation:** `ContributionPolicy` now requires Admin for verification, rejection, missing-document requests, certificate issuance, and cash-donation voiding. The donation verification, request-document, and certificate routes use `role:admin`; the established update route remains available to Staff for permitted edits and to Admin for policy-authorized rejection. The controller rechecks the policy after locking the contribution, preserving transaction boundaries and maker-checker behavior. The detail view renders rejection only through `@can('reject')`.

**Evidence after Task 1:** Admin verification, rejection, missing-document request, certificate issuance, deed-then-verification, failed certificate atomicity, and Staff verification/rejection denial tests pass. The focused financial suite remains green, so no posting, Cashbook, Bank Transactions, reconciliation, or report behavior changed.

**Task 1 verification run:** The affected Donation/RBAC command produced **104 passed, 4 failed, 611 assertions**. The four remaining failures are unchanged non-RBAC expectations: a cheque fixture missing the persisted `instrument_type`, an Admin matched-donation edit-form expectation, and an Admin category-management UI expectation. `DonationManagementTest` and `StaffRoleTest` then passed **18 tests / 87 assertions**. The financial/reporting command passed **148 tests / 908 assertions**.

### Task 2 — outdated Admin/Staff expectations resolved

The remaining failures were reviewed against `docs/pages-documentation/staff-role.md`, `docs/pages-documentation/donation-portal-design.md`, the current policies, and route middleware. Only test fixtures and expectations were changed:

- Donor Management and Donor Interaction tests now use Staff actors for donor creation, editing, deletion, and operational form rendering. Admin read-only behavior remains enforced by the application and was not broadened.
- Custom inventory category/subcategory collision tests now use Staff, matching Staff-only inventory reference-data mutations.
- Input-validation cases for Staff-only mutation routes now authenticate as Staff so validation returns 422 instead of being stopped at the expected 403 authorization layer.
- The cheque contribution fixture now persists `instrument_type=regular_cheque`, matching the completed classification requirement.
- The matched, verified donation UI expectation now asserts that Staff has no update form because verified/matched records are read-only under the corrected policy.

No authorization policy, route permission, financial calculation, database record, or production workflow was changed in Task 2.

**Task 2 verification:**

```text
Donation, Donor, category, UI, and input-validation group: 112 passed, 1,115 assertions
Inventory/category regression group: 89 passed, 459 assertions
Financial/reporting regression group: 148 passed, 908 assertions
```

The former stale Admin/Staff failures are resolved. The remaining full-suite issues listed elsewhere in this document are outside Task 2, including the sample reconciliation seeder mismatch and other non-role response/navigation expectations.

### Task 3 — cheque and PDC fixtures verified

No remaining cheque or PDC fixture failures were found after Task 2. The earlier incomplete cheque fixture in `DonationsPortalTest` now persists `instrument_type=regular_cheque` and passes.

The current regression fixtures already cover:

- Regular Cheque and PDC classifications;
- valid PDC maturity dates and rejection of premature clearance;
- recorded cheque lifecycle statuses and supporting evidence;
- exactly-once incoming-cheque Cashbook posting and reuse of an existing deposit;
- locked-period rollback and duplicate-posting prevention;
- outgoing cheque clearance without a second deduction; and
- Report Generator and Bank Transactions rendering of persisted PDC classification and maturity dates.

Task 3 is therefore **completed by verification only**. No additional fixture, application, accounting, or database changes were necessary.

**Task 3 verification:**

```text
ChequeStatusTest + DonationsPortalTest + BankTransactionPagesTest: 61 passed, 352 assertions
```

### 2. Donor Management Admin/Staff expectation mismatch — P1

**Evidence:**

- `app/Policies/DonorPolicy.php` allows Admin and Staff to view donors but requires Staff for create, update, and delete.
- `routes/web.php` applies `role:staff` to donor store, update, and destroy routes.
- `DonorManagementTest` and `DonorInteractionRegressionTest` commonly create an Admin actor for donor mutation and form behavior.
- The Staff role documentation describes Staff as the operational role for Donations and related records; Admin is the approver/auditor.

**Affected failures:** all 20 failures in `DonorManagementTest` and `DonorInteractionRegressionTest` are in this group unless a test is explicitly intended to verify Admin read-only behavior.

**Assessment:** Primarily stale test actors and UI expectations, not evidence that the current Staff-only mutation rule is an authorization regression. The current policy is consistent with the approved operational-role model. The tests should be split between Staff mutation coverage and Admin read-only/403 coverage.

**Recommended fix:** Update test fixtures and expected controls to use Staff for donor management. Add direct-request tests proving Admin can view but cannot mutate. Do not weaken the policy merely to satisfy the old tests.

### 3. Staff-only inventory/category fixtures — P1

**Evidence:**

- Category and unit mutation routes and policies are Staff-only.
- The corrected category-management regression suite now reflects Admin read-only access and Staff management permissions.
- `DefenseReadinessRegressionTest` and the category-validation case in `UiWorkflowRegressionTest` still use Admin for Staff-only mutations.

**Assessment:** Stale test expectations/fixtures. This is consistent with the approved role documentation and the already-corrected category-management behavior.

**Recommended fix:** Use Staff for create/update validation and slug-collision tests. Retain explicit Admin read-only and unauthorized direct-request coverage.

### 4. Incomplete cheque fixture after persisted PDC classification — P1

**Evidence:**

- `StoreContributionRequest` requires a persisted `instrument_type` for cheque payments and a maturity date for PDCs.
- The failing staff cheque test in `DonationsPortalTest` submits check details without `instrument_type`.
- The focused cheque and bank-transaction suite passes persisted Regular Cheque/PDC and maturity-date behavior.

**Assessment:** Stale fixture, not a classification regression. The validation requirement is necessary to avoid fabricating historical instrument types.

**Recommended fix:** Add `instrument_type=regular_cheque` to regular-cheque fixtures; supply a valid maturity date only for PDC fixtures. Keep historical records unchanged.

### 5. Disbursement response and legacy navigation expectations — P2

**Evidence:**

- `RecordDisbursementPayment` uses a transaction and row lock, validates the exact approved amount, and rejects an existing payment. Web validation failures return a redirect with session errors rather than a 403.
- `DisbursementWorkflowTest` expects a 403 for a duplicate payment, which does not match the service’s validation semantics.
- The second failure uses legacy reconciliation navigation after payment recording. Dedicated Bank Transactions routes and legacy redirects are covered by the focused suite.

**Assessment:** The duplicate-prevention behavior appears implemented; the status-code assertion is stale. The legacy-navigation assertion should be updated to verify the intended redirect/final dedicated page, but the exact failure should be re-run in isolation before calling it an application regression.

**Recommended fix:** Assert validation/session errors, unchanged payment count, and unchanged balances. Update the test to use or verify the dedicated withdrawal/reconciliation route and preserve legacy redirect compatibility.

### 6. Sample reconciliation seeder total mismatch — P2 investigation

**Evidence:**

- `SampleBarangayDataSeeder::seedReconciliationPeriods` calculates bank totals from workspace-scoped `BankLedgerEntry` records within the period dates.
- `SampleBarangayDataSeederTest` expects bank inflow of 12,000 but receives 0.

**Assessment:** Not enough evidence to label this stale. It may be a fixture workspace/date mismatch, a seeder ordering issue, or a genuine calculation regression. It is the only failure directly indicating a possible accounting-data problem.

**Recommended fix:** Re-run with SQL-visible workspace IDs and exact transaction dates, confirm the entries exist before period seeding, and compare the query with the authoritative reconciliation calculation. Do not hardcode totals or alter historical records.

### 7. Input-validation fixtures stop at authorization — P2

**Evidence:**

- Four `InputValidationRegressionTest` data-provider cases receive 403 instead of 422.
- The common fixture uses Admin for routes whose mutation/search behavior is now role-specific.

**Assessment:** Most likely stale role setup, but each route must be checked individually because a 403 prevents validation from running. This is not evidence that validation itself is broken.

**Recommended fix:** Select the authorized role per route, then assert malformed input reaches the request validator. Keep separate assertions for unauthorized direct requests.

## Module regression check

| Module | Current audit result | Evidence |
|---|---|---|
| Bank Transactions | No focused-suite regression found | Dedicated pages, redirects, cheque/PDC, import duplicate handling, clearance, pagination, and slip handling passed in the 148-test run |
| Cashbook | No focused-suite regression found | Annex 8 balance, filter, export, and internal-transfer tests passed |
| Bank Reconciliation | No focused-suite regression found | Period scoping, matching, discrepancy, locking, and Annex 11 tests passed |
| Report Generator | No focused-suite regression found | Report types, cashbook daily/monthly/yearly, financial ledger, and exports passed |
| Donations Portal | Mixed; confirmed authorization issue | Admin verification/restricted approval is rejected while Staff is authorized; one cheque fixture is incomplete |
| Donor Management | Test expectation mismatch | Current Staff-only mutation policy matches role documentation; Admin read-only coverage is needed |
| Inventory/Category Management | Prior stale expectations corrected | Staff management/Admin read-only suite passes; remaining old tests use the wrong actor |
| Disbursements | Mostly stale response/navigation expectations | Duplicate prevention is transactional; exact redirect assertion requires follow-up |
| Sample reconciliation data | Resolved in Task 5 | Regression fixture now places dated entries inside the dynamically derived approved period |

## Admin and Staff permission review

| Capability | Approved expectation | Current merged implementation | Assessment |
|---|---|---|---|
| Donor view | Admin and Staff | Both can view | Consistent |
| Donor create/edit/delete | Staff operational workflow | Staff-only routes and policy | Consistent; old Admin mutation tests are stale |
| Donation create/record | Staff | Staff-only routes and policy | Consistent |
| Donation verify/restricted approval | Admin | Admin-only routes/policy with Staff preparation flow | Corrected in Task 1 |
| Inventory/category/unit management | Staff operational workflow; Admin read-only controls | Staff-only mutation routes/policies | Consistent |
| Fund Request creation/release | Staff | Staff operational workflow | Consistent |
| Fund Request approval/rejection | Admin | Admin policy | Consistent |
| Bank reconciliation preparation | Staff | Staff workflow | Consistent |
| Reconciliation approval/reopen/review | Admin | Admin workflow | Consistent |
| Report generation | Role-scoped reports | Shared builders with access checks | No focused-suite regression found |

## Prioritized action plan

1. **P0 — Correct donation approval authorization.** Align `routes/web.php` and `app/Policies/ContributionPolicy.php` with `staff-role.md`; preserve evidence validation, audit trails, creator restrictions, workspace isolation, and period locks. Add focused Admin/Staff tests for verify, reject, request documents, deed, certificate, and void behavior.
2. **P1 — Rebase stale Donor and category tests on the approved role matrix.** Use Staff fixtures for operational mutations and add Admin read-only/403 assertions. Do not broaden permissions.
3. **P1 — Complete cheque fixtures.** Persist the required instrument classification and maturity date only where applicable; retain validation that prevents fabricated PDC data.
4. **P2 — Normalize disbursement assertions and legacy navigation checks.** Verify validation response semantics, unchanged records, and the final dedicated route.
5. **P2 — Diagnose the sample reconciliation total.** **Completed in Task 5:** the test fixture date was outside the dynamically derived approved period; the fixture now uses an in-period date and supplies the configured bank account.
6. **P2 — Split input-validation fixtures by authorized role.** Confirm malformed inputs reach 422 validation while unauthorized direct requests remain 403.
7. **P3 — Re-run the full suite and browser role matrix after fixes.** Recheck Admin and Staff Donation, Donor, Bank Transactions, Cashbook, Bank Reconciliation, and Report Generator workflows at the project’s supported viewport and zoom.

## Final assessment

The earlier Donation approval RBAC inversion and sample reconciliation mismatch were addressed by Tasks 1 and 5. Task 6 then completed the full Laravel suite with 650 passed and 0 failed tests, and verified the critical Admin/Staff workflows in the browser. The audited regression scope is integration-ready. This audit does **not** claim independent COA certification, and passing regression tests do not replace an independent accounting or COA review.

## Task 4 — response and navigation mismatches

Task 4 reviewed the remaining response-code, redirect, and navigation expectations in the focused regression failures. The confirmed issues were stale test expectations; no production route, accounting, permission, or database change was required.

| Area | Finding | Resolution | Assessment |
|---|---|---|---|
| Duplicate disbursement payment | The service rejects a second payment through web validation, which redirects with session errors rather than returning HTTP 403. | Updated the test to assert the redirect and preserved the unchanged payment count. | Application behavior is correct; response expectation was stale. |
| Bank Transactions navigation | The test followed the legacy `?tab=outgoing` URL and expected the old combined page. | Updated the test to use `/bank-reconciliation/withdrawals`; existing legacy redirect coverage remains intact. | Dedicated four-route navigation is preserved. |
| Contribution voiding | The approved RBAC matrix makes voiding an Admin action; the old test expected Staff success. | Updated the test for Admin success and Staff 403, including the audit actor. | Test expectation was stale; authorization was not weakened. |
| Matched verified donations | A verified matched donation is read-only; the old test expected an update response and editable notes. | Updated the test to assert 403 and unchanged status/notes. | Read-only protection is preserved. |

### Task 4 verification evidence

- Focused Laravel regression suite: **136 tests passed, 843 assertions** across `DisbursementWorkflowTest`, `WorkflowIntegrityRegressionTest`, `BankTransactionPagesTest`, and `BankReconciliationTest`.
- Browser verification used Playwright at **1365×768 and 100% zoom** with isolated Staff and Admin sessions. Each role loaded `/bank-reconciliation/deposits`, `/bank-reconciliation/withdrawals`, `/bank-reconciliation/cheques`, and `/bank-reconciliation/reconciliation` successfully.
- Both roles displayed the four dedicated navigation links and the expected page content. The legacy combined Deposits & Withdrawals layout did not appear during direct-route or navigation checks.
- No application functionality was changed for Task 4; only stale regression expectations and this audit documentation were updated. No financial records or database schema were modified.

Task 4 is complete. Task 5 resolved the sample reconciliation fixture mismatch described in the action plan. The broader audit remains qualified by the other items listed above; these focused results do not imply that the entire project regression suite or all 16 Bank Transactions requirements are independently complete.

## Task 5 — sample reconciliation seeder mismatch resolved

The remaining `SampleBarangayDataSeederTest` failure was caused by its fixture date, not by a reconciliation calculation or schema regression. The test derived `approvedEnd` as five days before the current date. On the test run, that was December 1, while the deposit was created on `approvedStart + 1 day` (December 2), outside the approved period. The seeder correctly sums only dated bank entries within the approved period, so the calculated inflow was 0 rather than the expected 12,000.

The fixture was corrected to:

- use the configured primary bank account;
- place both test bank movements on the derived approved period end date; and
- retain the existing carry-forward assertions and production seeder calculation.

No production accounting logic, migration, financial record, locked period, or RBAC behavior was changed. The current schema supports the fixture's `bank_account`, `transaction_type`, workspace, date, status, and amount fields. The reconciliation records continue to derive cash-in, cash-out, closing balance, and the following draft opening balance from the dated ledger movements.

### Task 5 verification

- `SampleBarangayDataSeederTest` and `BankReconciliationTest`: **72 tests passed, 472 assertions** using the isolated Laravel test database.
- The sample reconciliation assertions passed for 12,000 bank cash-in, 2,500 bank cash-out, 259,500 approved ending balance, and the matching draft opening balance.
- Existing reconciliation coverage for workspace/account scoping, statement imports, duplicate rejection, matching, discrepancy handling, approval, locked periods, and audit events also passed.
- The development database was not reseeded and no historical records were modified.

Task 5 is complete. The original sample reconciliation failure was an outdated/incomplete test fixture date, not an application reconciliation defect.

## Task 6 — final full regression testing

### Laravel regression result

The complete suite was run with `php artisan test` without stopping at the first failure:

| Baseline | Final result | Change |
|---|---|---|
| 601 passed, 49 failed | **650 passed, 0 failed** | 49 previously failing tests are resolved |

The final run reported **3,952 assertions** and completed successfully. No tests were skipped or weakened for this verification. The Task 5 isolated seeder/reconciliation check also remained green within the full run.

### Integration verification

The full suite passed coverage for the corrected areas:

- Bank Transactions: dedicated Deposits, Withdrawals, Cheque & PDC, and Bank Statement Reconciliation routes; uploads, duplicate rejection, filtering, pagination, cheque/PDC lifecycle, clearance idempotency, and locked-period behavior.
- Cashbook and reconciliation: Annex 8 balances/exports, internal-transfer neutrality, bank-account scoping, reconciliation calculations, discrepancy handling, approvals, audit events, and locked records.
- Report Generator: role-scoped report access, Cashbook daily/monthly/yearly views, Annex 8/Annex 11 exports, financial ledger calculations, and operational report filters.
- Donations and Donor Management: evidence validation, Admin verification, Staff preparation, read-only matched donations, donor workflows, and workspace isolation.
- Fund Requests: approval, disbursement, payment idempotency, bank matching, cancellation safeguards, and audit trails.
- Inventory: stock calculations, estimated value, category/unit permissions, archive safeguards, movement history, exports, and workspace isolation.
- Admin/Staff permissions: direct-request authorization, role-specific controls, workspace membership, locked-period protections, and security audit coverage.

The Bank Transactions suite and associated reconciliation tests provide regression evidence for all 16 original Must-Have requirements. This is implementation evidence, not independent COA certification; the qualification in this document remains in force.

### Frontend and browser verification

- `npm run build`: passed with Vite production assets generated successfully.
- `git diff --check`: passed.
- Playwright verification was performed at **1365×768 and 100% browser zoom** using isolated Admin and Staff sessions. The critical pages loaded successfully, including Dashboard, Cashbook, Report Generator, Donations, Fund Requests, Inventory, and all four dedicated Bank Transactions routes.
- Staff and Admin both retained the dedicated Bank Transactions navigation; no legacy combined Deposits & Withdrawals layout was observed.

### Final integration readiness assessment

The branch is integration-ready for the audited regression scope: the original 49 failing tests are now passing, the frontend build is successful, and the critical Admin/Staff pages render at the required viewport. No development database reseeding or historical financial-record modification was performed during Task 6. The working tree remains uncommitted by instruction.
