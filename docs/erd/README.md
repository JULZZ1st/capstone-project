# Complete Barangay Donation Management System ERD

## Deliverables

- `barangay-donation-erd.pdf` — requested one-page short-bond, landscape overview.
- `erd-overview-source.html` — editable overview with every live table and every PK/UK/FK column.
- `barangay-donation-erd-detailed.pdf` — complete readable reference, paginated by table group.
- `erd-detailed-source.html` — editable detailed source with every live column.
- `schema.json` — read-only `information_schema` snapshot used to generate both diagrams.
- `generate_from_schema.php` — repeatable read-only generator (does not migrate or mutate data).

## Counts and audit reconciliation

The current MySQL database (`barangay_donation_system`) reports **42 base tables, 499 columns, and 70 physical foreign-key constraints**. These counts are represented in `schema.json`, the one-page overview, and the detailed PDF.

The checked-in Database Audit report documents an earlier snapshot of **37 tables and 460 columns**. It explicitly says live schema access was unavailable at that time. The current database includes five additional tables that are present now: `cash_transactions`, `donations`, `legacy_donors`, `cache_locks`, and `password_reset_tokens`. The current database does not contain `bank_match_suggestions`, so it is not drawn even though a later migration/model exists in the checkout.

The diagrams use physical foreign keys returned by `information_schema.KEY_COLUMN_USAGE`. PSGC tables are included as actual tables; relationships without a physical FK are not invented. Framework and compatibility tables are included because the request requires all actual tables.

## Rendering and inspection

The overview is rendered as one PDF page on US Letter/short-bond landscape (11 × 8.5 inches). The detailed PDF is 21 pages at the same paper size so all 499 columns remain readable. The PDFs were checked for valid PDF headers, page counts, table/column counts, and layout bounds; the HTML sources are the editable forms for further visual editing.
