# ERD source and rendering notes

`erd-source.html` is the editable source. It uses inline SVG entities so table headers, columns, PK/FK labels, and relationship paths can be edited without a proprietary diagram application.

The rendered PDF is `barangay-donation-erd.pdf`. It contains five landscape pages sized to 11 × 8.5 inches (short bond). Pages are split by logical module groups to preserve readable text.

The diagrams were cross-checked against `docs/pages-documentation/`, current Laravel models, and database migrations. Framework tables (sessions, cache, jobs, password reset tokens) and PSGC reference tables are intentionally excluded from the business ERD. Ellipses in a column list mean additional non-key attributes exist in the migration; all shown PK/FK fields are the relationships used by the modules.
