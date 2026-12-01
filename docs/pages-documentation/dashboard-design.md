# Dashboard Design

## Goal

A single read-only landing page summarizing cash ledger totals, pending verifications, recent activity, and fund disbursements. It's a pure rollup of other modules' data — it writes nothing.

**Requirement traceability**: there is no dedicated SRS functional-requirement code for the Dashboard (confirmed: zero matches for "dashboard" anywhere in the SRS backups). The only traceable code is the informal `A10 — Access Main Dashboard` entry used in `docs/PROJECT_REQUIREMENTS.md`/`docs/TEAM_TASK_ASSIGNMENT.md`.

## Architecture

- Route: `GET /` → `dashboard` (this is the application's home route — there is no separate `/dashboard` URI)
- Controller: `App\Http\Controllers\DashboardController` (single-action `__invoke`)
- Metrics: `App\Support\Dashboard\DashboardMetrics::build()`
- View: `resources/views/dashboard.blade.php`

**Disambiguation note**: there is a *different*, unrelated "dashboard" in the codebase — `SystemSecurityDashboardQuery`, which backs the Staff Account Management page. It has no connection to the module documented here.

## Access

Both Admin and Staff see the **identical** dashboard — confirmed no role branching anywhere (route middleware is `role:admin,staff`; the view has no `@can`/role checks; `DashboardMetrics::build()` has no role parameter).

## Widgets

`DashboardMetrics::build()` computes 10 keys; only 7 are actually rendered:

| Widget | Rendered? | Data source |
|---|---|---|
| Total Cash Ledger (summary card) | ✅ | verified cash `Contribution` sum |
| Pending Cash Verification (summary card) | ✅ | pending cash `Contribution` count |
| In-Kind Batches (summary card, **cached** 300s, workspace-scoped key) | ✅ | `InventoryItem` count |
| Registered Donors (summary card, **cached** 300s, workspace-scoped key) | ✅ | `Donor::registered()` count |
| Recent Donations (panel) | ✅ | latest cash + in-kind `Contribution`s |
| Recent Requests (panel) | ✅ | latest `CashDisbursement`s |
| System Log Activity (panel) | ✅ | merged recent rows from Contribution/InventoryItem/CashDisbursement |
| Staff Finance Action Items | ❌ not rendered | `BankLedgerEntry` reconciliation counts — computed every request, discarded |
| Recent Cash Awaiting Audit | ❌ not rendered | pending cash contributions — computed every request, discarded |
| Staff In-Kind Control (status counts + recent items) | ❌ not rendered | `InventoryItem` — computed every request, discarded |

Both cache keys include the active workspace ID (`dashboard.workspace.{id}.summary.*`) — **this is already workspace-isolated**, contradicting an older note elsewhere claiming the keys look global.

Of the 8 Blade components under `resources/views/components/dashboard/`, only 4 are used: `summary-card`, `panel`, `empty-state`, `activity-list`. `chart`, `chart-legend`, `stat-list`, and `error-state` are never rendered anywhere.

## Page Layout

Greeting banner (date, name, a "Refresh" link that's just a full page reload) → 4 summary cards → 3 panels (Recent Donations, Recent Requests, System Log Activity), each linking into its source module (`donations.show`, `disbursements.show`) or an empty-state link when there's nothing to show yet.

## Known Limitations

1. **No per-widget error isolation.** `DashboardMetrics::build()` has no try/catch around any individual query — one failing widget (e.g. a bad join) breaks the entire page rather than degrading gracefully.
2. **Three computed widgets and four Blade components are dead** (built/rendered nowhere) — see tables above. The project's own test suite comments confirm this is an intentional UI redesign, not an oversight: *"Staff finance action items are no longer rendered on the dashboard (intentional UI redesign), but the underlying calculation still drives other workflows, so verify it directly."*
3. **No caching on the money-total queries** (only the two count-only cards are cached) — a performance note, not a correctness bug; not a concern at current data scale.

## Testing

- `tests/Feature/DashboardMetricsTest.php` — includes a regression test (`test_dashboard_uses_active_contribution_ledger_without_legacy_table_queries`) that asserts zero SQL queries reference the dropped `donations`/`cash_transactions` tables while loading the page.

## Files

`app/Http/Controllers/DashboardController.php`, `app/Support/Dashboard/DashboardMetrics.php`, `resources/views/dashboard.blade.php`, `resources/views/components/dashboard/*`, `config/dashboard.php`
