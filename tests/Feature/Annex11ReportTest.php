<?php

namespace Tests\Feature;

use App\Models\BankReconciliation;
use App\Models\ReconciliationDiscrepancy;
use App\Models\User;
use App\Services\BankReconciliation\ReconciliationPeriodService;
use App\Services\Reports\Annex11ReportBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Annex11ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_download_annex11_pdf(): void
    {
        $this->get(route('reports.reconciliation.annex11'))->assertRedirect(route('login'));
    }

    public function test_authorized_user_can_download_annex11_pdf(): void
    {
        $period = $this->periodWithBalance();

        $response = $this->actingAs(User::factory()->create())
            ->get(route('reports.reconciliation.annex11', ['period_id' => $period->id]));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_authorized_user_can_download_annex11_csv(): void
    {
        $period = $this->periodWithBalance();

        $response = $this->actingAs(User::factory()->create())
            ->get(route('reports.reconciliation.annex11.csv', ['period_id' => $period->id]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('Section,Particular,Book,Bank,Comment', $response->streamedContent());
    }

    public function test_missing_period_id_is_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('reports.reconciliation.annex11'))
            ->assertStatus(422);
    }

    public function test_draft_period_shows_draft_badge_and_approved_period_does_not(): void
    {
        $period = $this->periodWithBalance();

        $draftHtml = view('reports.pdf.annex-11', [
            'report' => app(Annex11ReportBuilder::class)->build($period->id),
        ])->render();
        $this->assertStringContainsString('DRAFT', $draftHtml);

        $period->forceFill(['status' => 'approved_locked', 'approved_at' => now(), 'locked_at' => now()])->save();

        $approvedHtml = view('reports.pdf.annex-11', [
            'report' => app(Annex11ReportBuilder::class)->build($period->id),
        ])->render();
        $this->assertStringNotContainsString('DRAFT', $approvedHtml);
    }

    public function test_builder_categorizes_discrepancies_with_signs_matching_the_calc_engine(): void
    {
        $period = $this->periodWithBalance(bankEndingBalance: 1000);

        ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'type' => 'outstanding_check', 'classification' => 'timing_difference',
            'amount' => 500, 'explanation' => 'Check #1021 to supplier', 'evidence_reference' => 'CHK-1021',
            'resolution_status' => 'unresolved', 'carry_forward' => true,
        ]);
        ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'type' => 'deposit_in_transit', 'classification' => 'timing_difference',
            'amount' => 300, 'explanation' => 'GCash cash-in not yet posted', 'evidence_reference' => 'DEP-55',
            'resolution_status' => 'unresolved', 'carry_forward' => true,
        ]);
        ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'type' => 'bank_charge', 'classification' => 'accounting_adjustment',
            'amount' => 50, 'adjustment_amount' => -50, 'explanation' => 'Monthly service charge', 'evidence_reference' => 'SC-01',
            'resolution_status' => 'accounted',
        ]);
        ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'type' => 'interest', 'classification' => 'accounting_adjustment',
            'amount' => 20, 'adjustment_amount' => 20, 'explanation' => 'Interest earned', 'evidence_reference' => 'INT-01',
            'resolution_status' => 'accounted',
        ]);

        $period = app(ReconciliationPeriodService::class)->recalculate($period->fresh());
        $report = app(Annex11ReportBuilder::class)->build($period->id);

        // Index map of $report['lines']: 2 = Check.../By the Bank, 11 = Deposits.../By the Bank,
        // 19 = Debit Memo, 20 = Credit Memo, 21 = Other Reconciling Items.
        $this->assertSame('By the Bank', $report['lines'][2]['label']);
        $this->assertEqualsWithDelta(-500.0, $report['lines'][2]['bank'], 0.001);
        $this->assertNull($report['lines'][2]['book']);

        $this->assertSame('By the Bank', $report['lines'][11]['label']);
        $this->assertEqualsWithDelta(300.0, $report['lines'][11]['bank'], 0.001);

        $this->assertSame('Debit Memo', $report['lines'][19]['label']);
        $this->assertEqualsWithDelta(-50.0, $report['lines'][19]['book'], 0.001);

        $this->assertSame('Credit Memo', $report['lines'][20]['label']);
        $this->assertEqualsWithDelta(20.0, $report['lines'][20]['book'], 0.001);

        $this->assertSame('Other Reconciling Items', $report['lines'][21]['label']);
        $this->assertEqualsWithDelta(0.0, $report['lines'][21]['book'], 0.001);

        // Untracked rows (no "by the Barangay" / overstated-understated data source) stay blank.
        $this->assertFalse($report['lines'][1]['tracked'] ?? true);
        $this->assertNull($report['lines'][1]['bank']);

        // The builder's own unadjusted/adjusted figures must match the calc engine's stored results.
        $this->assertEqualsWithDelta(0.0, $report['book_unadjusted'], 0.001);
        $this->assertEqualsWithDelta(1000.0, $report['bank_unadjusted'], 0.001);
        $this->assertEqualsWithDelta((float) $period->adjusted_book_balance, $report['book_adjusted'], 0.001);
        $this->assertEqualsWithDelta((float) $period->adjusted_bank_balance, $report['bank_adjusted'], 0.001);
        $this->assertEqualsWithDelta(-30.0, $report['book_adjusted'], 0.001);
        $this->assertEqualsWithDelta(800.0, $report['bank_adjusted'], 0.001);
    }

    public function test_annex11_csv_preserves_separate_timing_sections_and_authoritative_variance(): void
    {
        $period = $this->periodWithBalance(bankEndingBalance: 1000);

        ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'type' => 'outstanding_check', 'classification' => 'timing_difference',
            'amount' => 500, 'explanation' => 'Issued check not presented', 'evidence_reference' => 'CHK-500',
            'resolution_status' => 'unresolved', 'carry_forward' => true,
        ]);
        ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'type' => 'deposit_in_transit', 'classification' => 'timing_difference',
            'amount' => 300, 'explanation' => 'Deposit not yet posted', 'evidence_reference' => 'DEP-300',
            'resolution_status' => 'unresolved', 'carry_forward' => true,
        ]);

        $period = app(ReconciliationPeriodService::class)->recalculate($period->fresh());
        $report = app(Annex11ReportBuilder::class)->build($period->id);
        $response = $this->actingAs(User::factory()->create())
            ->get(route('reports.reconciliation.annex11.csv', ['period_id' => $period->id]));
        $csv = $response->streamedContent();

        $response->assertOk();
        $this->assertStringContainsString('"Reconciling Item","Check Issued not taken up:",,,', $csv);
        $this->assertStringContainsString('"Reconciling Item","Deposits not taken up:",,,', $csv);
        $this->assertStringContainsString('"Reconciling Item","By the Bank",,-500,"CHK-500', $csv);
        $this->assertStringContainsString('"Reconciling Item","By the Bank",,300,"DEP-300', $csv);
        $this->assertStringNotContainsString('"Bank Balance","Deposits in Transit"', $csv);
        $this->assertStringContainsString(
            sprintf('Variance,"Adjusted Bank minus Adjusted Book",,800,', $csv),
            $csv
        );
        $this->assertEqualsWithDelta(-200.0, (float) $report['bank_adjusted'] - (float) $report['bank_unadjusted'], 0.001);
        $this->assertEqualsWithDelta(
            (float) $report['bank_adjusted'] - (float) $report['book_adjusted'],
            800.0,
            0.001
        );
    }

    public function test_transaction_schedule_uses_actual_discrepancy_statuses_and_peso_formatting(): void
    {
        $period = $this->periodWithBalance();

        ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'type' => 'outstanding_check', 'classification' => 'timing_difference',
            'amount' => 1250, 'evidence_reference' => 'CHK-ACCEPTED',
            'explanation' => 'Accepted timing item', 'resolution_status' => 'unresolved',
            'admin_review_status' => 'accepted', 'carry_forward' => true,
        ]);
        ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'type' => 'deposit_in_transit', 'classification' => 'timing_difference',
            'amount' => 500, 'evidence_reference' => 'DEP-RESOLVED',
            'explanation' => 'Resolved deposit', 'resolution_status' => 'resolved',
        ]);
        ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'type' => 'unidentified_transaction', 'classification' => 'other',
            'amount' => 75, 'evidence_reference' => 'UNRESOLVED-001',
            'explanation' => 'Needs investigation', 'resolution_status' => 'unresolved',
        ]);

        $html = view('reports.pdf.reconciliation', [
            'report' => app(\App\Services\Reports\ReconciliationReportBuilder::class)->build($period->id),
        ])->render();

        $this->assertStringContainsString('Accepted', $html);
        $this->assertStringContainsString('Resolved', $html);
        $this->assertStringContainsString('Unresolved', $html);
        $this->assertStringContainsString('₱1,250.00', $html);
        $this->assertStringNotContainsString('PHP 1,250.00', $html);
    }

    public function test_missing_identity_config_renders_dashes_without_fabricating_values(): void
    {
        config(['disbursements.barangay' => ['name' => null, 'city_municipality' => null, 'province' => null, 'location_barangay' => null, 'tel_no' => null]]);
        config(['bank_reconciliation.bank_profiles' => []]);

        $period = $this->periodWithBalance(bankEndingBalance: null);
        $report = app(Annex11ReportBuilder::class)->build($period->id);
        $html = view('reports.pdf.annex-11', ['report' => $report])->render();

        $this->assertStringNotContainsString('[NOT CONFIGURED]', $html);
        $this->assertStringContainsString('Date:', $html);
        $this->assertStringContainsString('—', $html);
    }

    public function test_annex11_uses_configured_accountant_and_actual_reconciling_details(): void
    {
        $period = $this->periodWithBalance();
        \App\Models\SystemSetting::query()->create(['key' => 'annex11.city_municipal_accountant', 'value' => 'Maria Santos, CPA']);
        \App\Models\SystemSetting::query()->create(['key' => 'annex11.telephone_number', 'value' => '032-123-4567']);
        \App\Models\SystemSetting::query()->create(['key' => 'annex11.bank_branch', 'value' => 'Cebu Main Branch']);
        \App\Models\SystemSetting::query()->create(['key' => 'annex11.current_account_number', 'value' => '001-234-567-890']);
        ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'type' => 'outstanding_check', 'classification' => 'timing_difference',
            'amount' => 1250, 'evidence_reference' => 'CHK-2026-0042',
            'explanation' => 'Payee: Cebu Medical Supplies', 'resolution_status' => 'unresolved', 'carry_forward' => true,
        ]);

        $html = view('reports.pdf.annex-11', ['report' => app(Annex11ReportBuilder::class)->build($period->id)])->render();

        $this->assertStringContainsString('Maria Santos, CPA', $html);
        $this->assertStringContainsString('032-123-4567', $html);
        $this->assertStringContainsString('Cebu Main Branch', $html);
        $this->assertStringContainsString('001-234-567-890', $html);
        $this->assertStringContainsString('Cheque No. CHK-2026-0042', $html);
        $this->assertStringContainsString('Amount PHP 1,250.00', $html);
        $this->assertStringContainsString('Explanation: Payee: Cebu Medical Supplies', $html);
    }

    public function test_annex11_keeps_the_official_accountant_certification_format(): void
    {
        $period = $this->periodWithBalance();
        $html = view('reports.pdf.annex-11', [
            'report' => app(Annex11ReportBuilder::class)->build($period->id),
        ])->render();

        $this->assertStringContainsString('Prepared by:', $html);
        $this->assertStringContainsString('City/Municipal Accountant', $html);
        $this->assertStringNotContainsString('Barangay Treasurer', $html);
        $this->assertStringNotContainsString('Punong Barangay', $html);
    }

    public function test_draft_export_is_available_but_marked_for_review_when_configuration_is_incomplete(): void
    {
        $period = $this->periodWithBalance();

        $report = app(Annex11ReportBuilder::class)->build($period->id);
        $html = view('reports.pdf.annex-11', ['report' => $report])->render();

        $this->assertTrue($report['is_draft']);
        $this->assertStringContainsString('DRAFT', $html);
        $this->assertStringContainsString('NOT FOR OFFICIAL SUBMISSION', $html);
        $this->assertStringContainsString('COA Annex 11 details must be configured by the Admin before exporting the final report.', $html);
    }

    public function test_approved_export_requires_complete_official_configuration(): void
    {
        $period = $this->periodWithBalance();
        $period->forceFill(['status' => 'approved_locked', 'approved_at' => now(), 'locked_at' => now()])->save();

        $this->actingAs(User::factory()->create())
            ->get(route('reports.reconciliation.annex11', ['period_id' => $period->id]))
            ->assertRedirect(route('reports.index', ['tab' => 'reconciliation', 'period_id' => $period->id]))
            ->assertSessionHas('error', 'COA Annex 11 details must be configured by the Admin before exporting the final report.');
    }

    private function periodWithBalance(?float $bankEndingBalance = 1000): BankReconciliation
    {
        $period = app(ReconciliationPeriodService::class)->create([
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'opening_balance' => 0,
            'bank_account' => config('bank_reconciliation.bank_accounts.0'),
        ]);

        $period->forceFill(['bank_ending_balance' => $bankEndingBalance])->save();

        return app(ReconciliationPeriodService::class)->recalculate($period->fresh());
    }
}
