# Donation Portal — Page-by-Page UI Guide

This guide walks through exactly what a Staff or Admin user sees and can click on each Donation Portal page, as the application is actually built today. For the data model, permission rules, and known gaps, see the companion doc: [`donation-portal-design.md`](./donation-portal-design.md) — this guide intentionally doesn't repeat those tables.

## 1. Donations List — `/donations`

What you see:

- A filter bar for narrowing the list.
- A "View All Donors" link (if you're allowed to view donors) and an **"Add Donation"** button (if you're allowed to create one) → takes you to the Create page.
- A table of donations, one row each.

Buttons and actions:

- Each row has a single **"View"** button. It does **not** navigate anywhere — it opens a pop-up dialog (the "contribution details modal") right there on the list page.
- Inside that dialog: a summary of the donation, the in-kind items table (if applicable), its supporting documents with a preview option, and a footer with:
  - A **Verify** form, if you're allowed to verify it.
  - A **"Reject Donation"** button, if you're Admin, the donation is still pending, and you didn't record it yourself.
  - An **"Update Record"** button, which opens a further sub-dialog to edit notes or change the status.
  - **Close.**
  - **There is no Void button anywhere in this dialog** — see the Donation Details page below for where Void actually lives.

No DV-style progress tracker exists here — donations are simpler, with just the status badge.

## 2. Create Donation — `/donations/create`

A tab toggle switches the form between **Cash** and **In-Kind**.

**Donor selection** (shared by both tabs): a searchable dropdown of existing, active donors. The blank/default option is explicitly labeled **"Anonymous donation"** — picking it (or leaving it blank) records the donation against a shared system "Anonymous" donor record instead of a real profile. If the donor you need isn't listed, an **"Add donor"** link takes you away to the separate Donors module to create one, then you'd return and search for them — there's no inline "create donor without leaving this page" option.

**Cash fields**: Amount, Received Date, Payment Method (Cash / Check / Bank Transfer, plus a couple of legacy-only options), a payment-method-name field (only if you picked "Other"), Official Receipt Number, an Official Receipt document upload, a Certificate of Acceptance document upload, and — only when the amount is ₱5,000 or more — a Deed of Donation document upload (or a checkbox to decline it with a required reason). Payment-method-specific fields appear conditionally: Check Number + Bank Name for checks, a Registered Bank Account for bank transfers, and a Reference Number whenever the method requires one. An optional photo and optional notes round out the form.

**In-Kind fields**: Donor (same picker), then an items table where you add one or more rows, each with Item Name, Category (a fixed list), a Category Description (only required if you pick "Others"), Quantity, Unit, Condition (New/Good/Used/Damaged), and optional Expiration Date, Brand, Model, Serial Number, Estimated Value, and Notes. Same optional photo/notes at the bottom.

Buttons: **"Cancel"** (back to the list, nothing saved) and **"Save Contribution"**.

## 3. Donation Details — `/donations/{id}`

This full page shows everything about one donation, and is where the complete set of review actions live — but note up front: **nothing inside the Donations Portal's own list or modal links here.** You only land on this page via the dashboard's recent-donations widget, a reference from an inventory stock-movement entry, a link inside a verification-error message, or a redirect after a failed form submission. If you're looking for the Void button, this is the only page that has it — you have to arrive here some other way first.

What you see:
- The donation's fields (donor, type, amount or items, payment detail, notes), its photo if one was uploaded, and its list of supporting documents (each downloadable).
- A right-hand "Update Record" panel, which only appears if you're allowed to do at least one of the actions below:
  - **Verify form** — if you can verify this donation (Admin, not the recorder, still pending, cash only).
  - **"Request Missing Documents" form** — if you're Admin and the donation is still pending.
  - **Certificate upload / status** — shows a form to issue a certificate if one was requested and is still pending, or just the current certificate status otherwise.
  - **"Reject Donation" button** — Admin, pending, not the recorder.
  - **"Void Contribution" form** — Admin, pending, cash only, not already voided, not bank-matched. This is the only place in the whole module this control exists.
  - **"Save Update" form** — lets you change notes or (if you're allowed) the status directly from a dropdown.

## A note on pages and scripts you will never see

A few extra files exist in the project but are never actually wired up: a second, duplicate "log a donation" pop-up form; a donor-directory pop-up (along with real, working search/filter JavaScript written for it) that no page ever displays; and a donor "card" and "history summary" component meant to show a donor's giving totals, which were built but never included anywhere. None of these will appear while using the app normally.
### Cheque and PDC fields

The cash donation form shows Instrument Type only for cheque payments. Selecting Post-Dated Cheque (PDC) dynamically reveals the required Maturity Date and prevents saving an invalid date. The persisted values are reused by Bank Transactions and Report Generator; legacy records without values remain unclassified.
