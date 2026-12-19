<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\ActionIndicatorController;
use App\Http\Controllers\Auth\ChangePasswordController;
use App\Http\Controllers\BankReconciliationController;
use App\Http\Controllers\CashbookController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DisbursementController;
use App\Http\Controllers\DonationPortalController;
use App\Http\Controllers\DonorController;
use App\Http\Controllers\InventoryCategoryController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InventoryDonorRecommendationController;
use App\Http\Controllers\InventoryStockAdjustmentController;
use App\Http\Controllers\InventorySubcategoryController;
use App\Http\Controllers\InventoryUnitController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StaffAccountController;
use App\Http\Controllers\SystemSecurityController;
use App\Http\Controllers\WorkspaceManagementController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/password/change', [ChangePasswordController::class, 'create'])->name('password.change');
    Route::post('/password/change', [ChangePasswordController::class, 'store'])->name('password.change.store');
});

Route::middleware([
    'auth',
    'audit.mutations',
    'password.change',
    'role:admin,staff',
    'workspace',
    'workspace.required',
    'workspace.models',
])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/action-indicators', ActionIndicatorController::class)->name('action-indicators');
    Route::get('/cashbook', [CashbookController::class, 'index'])->name('cashbook.index');
    Route::get('/cashbook/export', [CashbookController::class, 'exportCsv'])->name('cashbook.export');
    Route::get('/cashbook/export/csv', [CashbookController::class, 'exportCsv'])->name('cashbook.export.csv');
    Route::get('/cashbook/export/pdf', [CashbookController::class, 'exportPdf'])->name('cashbook.export.pdf');
    Route::get('/cashbook/bank-deposits/create', [CashbookController::class, 'createBankDeposit'])->middleware('role:staff')->name('cashbook.bank-deposits.create');
    Route::post('/cashbook/bank-deposits', [CashbookController::class, 'storeBankDeposit'])->name('cashbook.bank-deposits.store');
    Route::get('/cashbook/adjusting-entries/create', [CashbookController::class, 'createAdjustingEntry'])->middleware('role:staff')->name('cashbook.adjusting-entries.create');
    Route::post('/cashbook/adjusting-entries', [CashbookController::class, 'storeAdjustingEntry'])->name('cashbook.adjusting-entries.store');
    Route::post('/cashbook/certification/submit', [CashbookController::class, 'submit'])->name('cashbook.certification.submit');
    Route::post('/cashbook/certification/{certification}/verify', [CashbookController::class, 'verify'])->middleware('role:admin')->name('cashbook.certification.verify');
    Route::post('/cashbook/certification/{certification}/return', [CashbookController::class, 'returnForCorrection'])->middleware('role:admin')->name('cashbook.certification.return');
    Route::get('/donors', [DonorController::class, 'index'])->name('donors.index');
    Route::post('/donors', [DonorController::class, 'store'])->middleware('role:staff')->name('donors.store');
    Route::get('/donors/{donor}', [DonorController::class, 'show'])->name('donors.show');
    Route::patch('/donors/{donor}', [DonorController::class, 'update'])->middleware('role:staff')->name('donors.update');
    Route::delete('/donors/{donor}', [DonorController::class, 'destroy'])->middleware('role:staff')->name('donors.destroy');
    Route::get('/locations/provinces', [LocationController::class, 'provinces'])->name('locations.provinces');
    Route::get('/locations/cities', [LocationController::class, 'cities'])->name('locations.cities');
    Route::get('/locations/barangays', [LocationController::class, 'barangays'])->name('locations.barangays');
    Route::get('/donations', [DonationPortalController::class, 'index'])->name('donations.index');
    Route::get('/donations/create', [DonationPortalController::class, 'create'])->middleware('role:staff')->name('donations.create');
    Route::get('/donations/select-type', [DonationPortalController::class, 'selectType'])->middleware('role:staff')->name('donations.type-selection');
    Route::get('/donations/create/{type}', [DonationPortalController::class, 'createTyped'])->middleware('role:staff')->whereIn('type', ['cash', 'in_kind'])->name('donations.create.type');
    Route::post('/donations', [DonationPortalController::class, 'store'])->middleware('role:staff')->name('donations.store');
    Route::get('/donations/{contribution}/photo', [DonationPortalController::class, 'photo'])->name('donations.photo');
    Route::get('/donations/{contribution}', [DonationPortalController::class, 'show'])->name('donations.show');
    Route::get('/donations/{contribution}/evidence/{evidence}', [DonationPortalController::class, 'downloadEvidence'])->name('donations.evidence');
    Route::patch('/donations/{contribution}', [DonationPortalController::class, 'update'])->name('donations.update');
    Route::patch('/donations/{contribution}/verify', [DonationPortalController::class, 'verify'])->middleware('role:admin')->name('donations.verify');
    Route::patch('/donations/{contribution}/deed', [DonationPortalController::class, 'uploadDeed'])->middleware('role:staff')->name('donations.deed.upload');
    Route::patch('/donations/{contribution}/resubmit', [DonationPortalController::class, 'resubmit'])->middleware('role:staff')->name('donations.resubmit');
    Route::patch('/donations/{contribution}/request-documents', [DonationPortalController::class, 'requestDocuments'])->middleware('role:admin')->name('donations.request-documents');
    Route::patch('/donations/{contribution}/certificate', [DonationPortalController::class, 'issueCertificate'])->middleware('role:admin')->name('donations.certificate.issue');

    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::get('/inventory/create', [InventoryController::class, 'create'])->middleware('role:staff')->name('inventory.create');
    Route::post('/inventory', [InventoryController::class, 'store'])->middleware('role:staff')->name('inventory.store');
    Route::get('/inventory/export/pdf', [InventoryController::class, 'exportPdf'])->name('inventory.export.pdf');
    Route::get('/inventory/movements', [InventoryController::class, 'movements'])->name('inventory.movements');
    Route::get('/inventory/stock-out', [\App\Http\Controllers\InventoryStockOutController::class, 'create'])->middleware('role:staff')->name('inventory.stock-out');
    Route::post('/inventory/stock-out', [\App\Http\Controllers\InventoryStockOutController::class, 'storeMany'])->middleware('role:staff')->name('inventory.stock-out.bulk.store');
    Route::post('/inventory/stock-out/{inventoryItem}', [\App\Http\Controllers\InventoryStockOutController::class, 'store'])->middleware('role:staff')->name('inventory.stock-out.store');
    Route::post('/inventory/{inventoryItem}/movements/{movement}/returns', [\App\Http\Controllers\InventoryReturnController::class, 'store'])->middleware('role:staff')->name('inventory.returns.store');

    Route::get('/inventory/categories', [InventoryCategoryController::class, 'index'])->name('inventory.categories.index');
    Route::post('/inventory/categories', [InventoryCategoryController::class, 'store'])->middleware('role:staff')->name('inventory.categories.store');
    Route::patch('/inventory/categories/{inventoryCategory}', [InventoryCategoryController::class, 'update'])->middleware('role:staff')->name('inventory.categories.update');
    Route::delete('/inventory/categories/{inventoryCategory}', [InventoryCategoryController::class, 'destroy'])->middleware('role:staff')->name('inventory.categories.destroy');
    Route::patch('/inventory/categories/{inventoryCategory}/deactivate', [InventoryCategoryController::class, 'deactivate'])->middleware('role:staff')->name('inventory.categories.deactivate');
    Route::patch('/inventory/categories/{inventoryCategory}/reactivate', [InventoryCategoryController::class, 'reactivate'])->middleware('role:staff')->name('inventory.categories.reactivate');
    Route::post('/inventory/subcategories', [InventorySubcategoryController::class, 'store'])->middleware('role:staff')->name('inventory.subcategories.store');
    Route::patch('/inventory/subcategories/{inventorySubcategory}', [InventorySubcategoryController::class, 'update'])->middleware('role:staff')->name('inventory.subcategories.update');
    Route::delete('/inventory/subcategories/{inventorySubcategory}', [InventorySubcategoryController::class, 'destroy'])->middleware('role:staff')->name('inventory.subcategories.destroy');
    Route::patch('/inventory/subcategories/{inventorySubcategory}/deactivate', [InventorySubcategoryController::class, 'deactivate'])->middleware('role:staff')->name('inventory.subcategories.deactivate');
    Route::patch('/inventory/subcategories/{inventorySubcategory}/reactivate', [InventorySubcategoryController::class, 'reactivate'])->middleware('role:staff')->name('inventory.subcategories.reactivate');

    Route::post('/inventory/units', [InventoryUnitController::class, 'store'])->middleware('role:staff')->name('inventory.units.store');
    Route::patch('/inventory/units/{inventoryUnit}', [InventoryUnitController::class, 'update'])->middleware('role:staff')->name('inventory.units.update');
    Route::delete('/inventory/units/{inventoryUnit}', [InventoryUnitController::class, 'destroy'])->middleware('role:staff')->name('inventory.units.destroy');
    Route::patch('/inventory/units/{inventoryUnit}/deactivate', [InventoryUnitController::class, 'deactivate'])->middleware('role:staff')->name('inventory.units.deactivate');
    Route::patch('/inventory/units/{inventoryUnit}/reactivate', [InventoryUnitController::class, 'reactivate'])->middleware('role:staff')->name('inventory.units.reactivate');

    Route::get('/inventory/{inventoryItem}', [InventoryController::class, 'show'])->name('inventory.show');
    Route::get('/inventory/{inventoryItem}/edit', [InventoryController::class, 'edit'])->middleware('role:staff')->name('inventory.edit');
    Route::patch('/inventory/{inventoryItem}', [InventoryController::class, 'update'])->middleware('role:staff')->name('inventory.update');
    Route::post('/inventory/{inventoryItem}/adjustments', [InventoryStockAdjustmentController::class, 'store'])
        ->middleware('role:staff')
        ->name('inventory.adjustments.store');
    Route::get('/inventory/{inventoryItem}/donor-recommendations', [InventoryDonorRecommendationController::class, 'show'])
        ->middleware('role:admin')
        ->name('inventory.donors.suggested');
    Route::patch('/inventory/{inventoryItem}/donor-recommendations', [InventoryDonorRecommendationController::class, 'update'])
        ->middleware('role:staff')
        ->name('inventory.donors.suggested.update');

    Route::get('/bank-reconciliation', [BankReconciliationController::class, 'index'])->name('bank-reconciliation.index');
    Route::get('/bank-reconciliation/deposits', [BankReconciliationController::class, 'depositsPage'])->name('bank-reconciliation.deposits');
    Route::get('/bank-reconciliation/withdrawals', [BankReconciliationController::class, 'withdrawalsPage'])->name('bank-reconciliation.withdrawals');
    Route::get('/bank-reconciliation/cheques', [BankReconciliationController::class, 'chequesPage'])->name('bank-reconciliation.cheques');
    Route::get('/bank-reconciliation/reconciliation', [BankReconciliationController::class, 'reconciliationPage'])->name('bank-reconciliation.reconciliation');
    Route::get('/bank-reconciliation/periods/create', [BankReconciliationController::class, 'createPeriodPage'])->name('bank-reconciliation.periods.create');
    Route::get('/bank-reconciliation/periods/{period}/manage', [BankReconciliationController::class, 'managePeriodPage'])->name('bank-reconciliation.periods.manage');
    Route::get('/bank-reconciliation/pending-discrepancies', [BankReconciliationController::class, 'pendingDiscrepancies'])->name('bank-reconciliation.discrepancies.pending');
    Route::get('/bank-reconciliation/pending-discrepancies/{discrepancy}', [BankReconciliationController::class, 'reviewPendingDiscrepancy'])->name('bank-reconciliation.discrepancies.pending.show');
    Route::get('/bank-reconciliation/periods/{period}', [BankReconciliationController::class, 'details'])->name('bank-reconciliation.periods.show');
    Route::get('/bank-reconciliation/periods/{period}/statement-document', [BankReconciliationController::class, 'statementDocument'])->name('bank-reconciliation.periods.statement-document');
    Route::post('/bank-reconciliation/periods/{period}/statement-transactions', [BankReconciliationController::class, 'storeManualStatementTransaction'])->name('bank-reconciliation.periods.statement-transactions.store');
    Route::get('/bank-reconciliation/cheques/incoming/{contribution}/status', [BankReconciliationController::class, 'incomingChequeStatusPage'])->name('bank-reconciliation.cheques.incoming.edit');
    Route::post('/bank-reconciliation/cheques/incoming/{contribution}/status', [BankReconciliationController::class, 'updateIncomingChequeStatus'])->name('bank-reconciliation.cheques.incoming.status');
    Route::get('/bank-reconciliation/cheques/outgoing/{payment}/status', [BankReconciliationController::class, 'outgoingChequeStatusPage'])->name('bank-reconciliation.cheques.outgoing.edit');
    Route::post('/bank-reconciliation/cheques/outgoing/{payment}/status', [BankReconciliationController::class, 'updateOutgoingChequeStatus'])->name('bank-reconciliation.cheques.outgoing.status');
    Route::get('/bank-reconciliation/cheques/incoming/{contribution}', [BankReconciliationController::class, 'incomingChequeDetails'])->name('bank-reconciliation.cheques.incoming.details');
    Route::get('/bank-reconciliation/cheques/outgoing/{payment}', [BankReconciliationController::class, 'outgoingChequeDetails'])->name('bank-reconciliation.cheques.outgoing.details');
    Route::get('/bank-reconciliation/cheques/incoming/{contribution}/document', [BankReconciliationController::class, 'incomingChequeStatusDocument'])->name('bank-reconciliation.cheques.incoming.document');
    Route::get('/bank-reconciliation/cheques/outgoing/{payment}/document', [BankReconciliationController::class, 'outgoingChequeStatusDocument'])->name('bank-reconciliation.cheques.outgoing.document');
    Route::post('/bank-reconciliation/periods', [BankReconciliationController::class, 'createPeriod'])->name('bank-reconciliation.periods.store');
    Route::patch('/bank-reconciliation/periods/{period}', [BankReconciliationController::class, 'updatePeriod'])->name('bank-reconciliation.periods.update');
    Route::post('/bank-reconciliation/periods/{period}/discrepancies', [BankReconciliationController::class, 'createDiscrepancy'])->name('bank-reconciliation.discrepancies.store');
    Route::patch('/bank-reconciliation/periods/{period}/discrepancies/{discrepancy}', [BankReconciliationController::class, 'updateDiscrepancy'])->name('bank-reconciliation.discrepancies.update');
    Route::post('/bank-reconciliation/periods/{period}/discrepancies/{discrepancy}/review/{decision}', [BankReconciliationController::class, 'reviewDiscrepancy'])->whereIn('decision', ['accepted', 'correction_requested'])->name('bank-reconciliation.discrepancies.review');
    Route::post('/bank-reconciliation/periods/{period}/discrepancies/{discrepancy}/resolve', [BankReconciliationController::class, 'resolveDiscrepancy'])->name('bank-reconciliation.discrepancies.resolve');
    Route::get('/bank-reconciliation/periods/{period}/discrepancies/{discrepancy}/resolution-evidence', [BankReconciliationController::class, 'discrepancyResolutionEvidence'])->name('bank-reconciliation.discrepancies.resolution-evidence');
    Route::get('/bank-reconciliation/periods/{period}/discrepancies/{discrepancy}/evidence', [BankReconciliationController::class, 'discrepancyEvidence'])->name('bank-reconciliation.discrepancies.evidence');
    Route::post('/bank-reconciliation/periods/{period}/submit', [BankReconciliationController::class, 'submitPeriod'])->name('bank-reconciliation.periods.submit');
    Route::post('/bank-reconciliation/periods/{period}/approve', [BankReconciliationController::class, 'approvePeriod'])->name('bank-reconciliation.periods.approve');
    Route::post('/bank-reconciliation/periods/{period}/reject', [BankReconciliationController::class, 'rejectPeriod'])->name('bank-reconciliation.periods.reject');
    Route::post('/bank-reconciliation/periods/{period}/reopen', [BankReconciliationController::class, 'reopenPeriod'])->name('bank-reconciliation.periods.reopen');
    Route::post('/bank-reconciliation/import', [BankReconciliationController::class, 'import'])->name('bank-reconciliation.import');
    Route::post('/bank-reconciliation/withdrawals', [BankReconciliationController::class, 'storeWithdrawal'])->name('bank-reconciliation.withdrawals.store');
    Route::post('/bank-reconciliation/withdrawals/{withdrawal}/matches', [BankReconciliationController::class, 'storeWithdrawalMatches'])->name('bank-reconciliation.withdrawals.matches.store');
    Route::post('/bank-reconciliation/withdrawals/{withdrawal}/suggestions/reject', [BankReconciliationController::class, 'rejectWithdrawalSuggestion'])->name('bank-reconciliation.withdrawals.suggestions.reject');
    Route::post('/bank-reconciliation/withdrawals/{withdrawal}/reconcile', [BankReconciliationController::class, 'finalizeWithdrawal'])->name('bank-reconciliation.withdrawals.reconcile');
    Route::get('/bank-reconciliation/withdrawals/{withdrawal}/document', [BankReconciliationController::class, 'withdrawalDocument'])->name('bank-reconciliation.withdrawals.document');
    Route::get('/bank-reconciliation/deposits/{deposit}/document', [CashbookController::class, 'bankDepositDocument'])->name('bank-reconciliation.deposits.document');
    Route::get('/bank-reconciliation/deposits/{deposit}/document-name/edit', [CashbookController::class, 'editBankDepositDocumentName'])->name('bank-reconciliation.deposits.document-name.edit');
    Route::patch('/bank-reconciliation/deposits/{deposit}/document-name', [CashbookController::class, 'updateBankDepositDocumentName'])->name('bank-reconciliation.deposits.document-name.update');
    Route::get('/bank-reconciliation/withdrawals/{withdrawal}', [BankReconciliationController::class, 'withdrawalDetails'])->name('bank-reconciliation.withdrawals.show');
    Route::post('/bank-reconciliation/reconcile', [BankReconciliationController::class, 'reconcile'])->name('bank-reconciliation.reconcile');
    Route::get('/disbursements', [DisbursementController::class, 'index'])->name('disbursements.index');
    Route::get('/disbursements/create', [DisbursementController::class, 'create'])->name('disbursements.create');
    Route::post('/disbursements', [DisbursementController::class, 'store'])->name('disbursements.store');
    Route::patch('/disbursements/{disbursement}', [DisbursementController::class, 'update'])->name('disbursements.update');
    Route::get('/disbursements/{disbursement}', [DisbursementController::class, 'show'])->name('disbursements.show');
    Route::get('/disbursements/{disbursement}/voucher', [DisbursementController::class, 'voucher'])->name('disbursements.voucher');
    Route::post('/disbursements/{disbursement}/signed-voucher', [DisbursementController::class, 'uploadSignedVoucher'])->name('disbursements.signed-voucher.upload');
    Route::get('/disbursements/{disbursement}/signed-voucher/preview', [DisbursementController::class, 'previewSignedVoucher'])->name('disbursements.signed-voucher.preview');
    Route::post('/disbursements/{disbursement}/payment', [DisbursementController::class, 'recordPayment'])->name('disbursements.payment.store');
    Route::patch('/disbursements/{disbursement}/review', [DisbursementController::class, 'review'])->name('disbursements.review');
    Route::patch('/disbursements/{disbursement}/request-documents', [DisbursementController::class, 'requestDocuments'])->name('disbursements.documents.request');
    Route::patch('/disbursements/{disbursement}/approve', [DisbursementController::class, 'approve'])->name('disbursements.approve');
    Route::patch('/disbursements/{disbursement}/reject', [DisbursementController::class, 'reject'])->name('disbursements.reject');
    Route::patch('/disbursements/{disbursement}/void', [DisbursementController::class, 'voidDisbursement'])->name('disbursements.void');
    Route::patch('/contributions/{contribution}/void', [DisbursementController::class, 'voidContribution'])->middleware('role:admin')->name('contributions.void');

    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/financial/csv', [ReportController::class, 'financialCsv'])->name('reports.financial.csv');
    Route::get('/reports/financial/pdf', [ReportController::class, 'financialPdf'])->name('reports.financial.pdf');
    Route::get('/reports/inventory/csv', [ReportController::class, 'inventoryCsv'])->name('reports.inventory.csv');
    Route::get('/reports/inventory/pdf', [ReportController::class, 'inventoryPdf'])->name('reports.inventory.pdf');
    Route::get('/reports/audit/csv', [ReportController::class, 'auditCsv'])->name('reports.audit.csv');
    Route::get('/reports/audit/pdf', [ReportController::class, 'auditPdf'])->name('reports.audit.pdf');
    Route::get('/reports/financial-ledgers/csv', [ReportController::class, 'financialLedgersCsv'])->name('reports.financial-ledgers.csv');
    Route::get('/reports/financial-ledgers/pdf', [ReportController::class, 'financialLedgersPdf'])->name('reports.financial-ledgers.pdf');
    Route::get('/reports/cashbook-summary/csv', [ReportController::class, 'cashbookSummaryCsv'])->name('reports.cashbook.summary.csv');
    Route::get('/reports/cashbook-summary/pdf', [ReportController::class, 'cashbookSummaryPdf'])->name('reports.cashbook.summary.pdf');
    Route::get('/reports/reconciliation/csv', [ReportController::class, 'reconciliationCsv'])->name('reports.reconciliation.csv');
    Route::get('/reports/reconciliation/pdf', [ReportController::class, 'reconciliationPdf'])->name('reports.reconciliation.pdf');
    Route::get('/reports/reconciliation/annex-11', [ReportController::class, 'reconciliationAnnex11Pdf'])->name('reports.reconciliation.annex11');
    Route::get('/reports/reconciliation/annex-11/csv', [ReportController::class, 'reconciliationAnnex11Csv'])->name('reports.reconciliation.annex11.csv');
    Route::get('/reports/in-kind-audits/csv', [ReportController::class, 'inKindAuditCsv'])->name('reports.in-kind-audits.csv');
    Route::get('/reports/in-kind-audits/pdf', [ReportController::class, 'inKindAuditPdf'])->name('reports.in-kind-audits.pdf');
    Route::get('/reports/philanthropy-roster/pdf', [ReportController::class, 'philanthropyRosterPdf'])->name('reports.philanthropy-roster.pdf');
    Route::get('/reports/philanthropy-roster/csv', [ReportController::class, 'philanthropyRosterCsv'])->name('reports.philanthropy-roster.csv');
    Route::get('/reports/operational/{type}/csv', [ReportController::class, 'operationalCsv'])->name('reports.operational.csv');
    Route::get('/reports/operational/{type}/pdf', [ReportController::class, 'operationalPdf'])->name('reports.operational.pdf');
    Route::get('/system-security', [SystemSecurityController::class, 'index'])
        ->middleware('role:admin')
        ->name('system-security.index');
    Route::patch('/system-security/annex-11-settings', [SystemSecurityController::class, 'updateAnnex11Settings'])
        ->middleware('role:admin')
        ->name('system-security.annex11-settings.update');
    Route::post('/system-security/users', [StaffAccountController::class, 'store'])
        ->middleware('role:admin')
        ->name('system-security.users.store');
    Route::patch('/system-security/users/{user}', [StaffAccountController::class, 'update'])
        ->middleware('role:admin')
        ->name('system-security.users.update');
    Route::patch('/system-security/users/{user}/deactivate', [StaffAccountController::class, 'deactivate'])
        ->middleware('role:admin')
        ->name('system-security.users.deactivate');
    Route::patch('/system-security/users/{user}/status', [StaffAccountController::class, 'toggleStatus'])
        ->middleware('role:admin')
        ->name('system-security.users.toggle-status');
    Route::get('/system-security/users/{user}/temporary-password', [StaffAccountController::class, 'temporaryPassword'])
        ->middleware('role:admin')
        ->name('system-security.users.temporary-password');
});

Route::middleware(['auth', 'password.change', 'role:admin'])->group(function () {
    Route::get('/workspaces', [WorkspaceManagementController::class, 'index'])->name('workspaces.index');
    Route::post('/workspaces', [WorkspaceManagementController::class, 'store'])->name('workspaces.store');
    Route::patch('/workspaces/{workspace}/toggle', [WorkspaceManagementController::class, 'toggle'])->name('workspaces.toggle');
});
