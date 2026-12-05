<?php

namespace App\Services\Reports;

use App\Models\BankReconciliation;
use App\Models\SystemSetting;

class Annex11ExportPolicy
{
    public const CONFIGURATION_WARNING = 'COA Annex 11 details must be configured by the Admin before exporting the final report.';

    public function currentConfiguration(): array
    {
        $setting = fn (string $key): ?string => SystemSetting::query()->where('key', 'annex11.'.$key)->value('value');
        $barangay = config('disbursements.barangay', []);
        $profile = config('bank_reconciliation.bank_profiles.'.config('bank_reconciliation.bank_accounts.0'), []);

        return [
            'telephone_number' => $setting('telephone_number') ?: ($barangay['tel_no'] ?? null),
            'bank_branch' => $setting('bank_branch') ?: ($profile['branch'] ?? null),
            'current_account_number' => $setting('current_account_number') ?: ($profile['account_number'] ?? null),
            'city_municipal_accountant' => $setting('city_municipal_accountant'),
        ];
    }

    public function isConfigurationComplete(array $configuration): bool
    {
        return collect(['telephone_number', 'bank_branch', 'current_account_number', 'city_municipal_accountant'])
            ->every(fn (string $key) => filled($configuration[$key] ?? null));
    }

    public function snapshot(BankReconciliation $period): array
    {
        $snapshot = $period->annex11_configuration_snapshot;

        return is_array($snapshot) && $snapshot !== [] ? $snapshot : $this->currentConfiguration();
    }

    public function state(?BankReconciliation $period): array
    {
        $configuration = $period ? $this->snapshot($period) : $this->currentConfiguration();
        $isFinalized = $period?->isApproved() === true;
        $varianceBalanced = $period !== null && $period->reconciliation_difference !== null && abs((float) $period->reconciliation_difference) < 0.005;
        $blockingDiscrepancies = $period?->discrepancies()->get()->filter(fn ($item) => $item->needsFurtherAction())->count() ?? 0;
        $eligible = $isFinalized && $this->isConfigurationComplete($configuration) && $varianceBalanced && $blockingDiscrepancies === 0;

        return [
            'configuration' => $configuration,
            'configuration_complete' => $this->isConfigurationComplete($configuration),
            'is_final' => $isFinalized,
            'final_eligible' => $eligible,
            'blocking_discrepancies' => $blockingDiscrepancies,
            'variance_balanced' => $varianceBalanced,
            'warning' => $this->isConfigurationComplete($configuration) ? null : self::CONFIGURATION_WARNING,
        ];
    }

    public function assertCanExport(BankReconciliation $period): void
    {
        if (! $period->isApproved()) {
            return;
        }

        $state = $this->state($period);
        abort_unless($state['configuration_complete'], 422, self::CONFIGURATION_WARNING);
        abort_unless($state['variance_balanced'], 422, 'COA Annex 11 final export requires a zero adjusted variance.');
        abort_unless($state['blocking_discrepancies'] === 0, 422, 'COA Annex 11 final export requires all blocking discrepancies to be resolved.');
    }

    public function snapshotAtFinalization(BankReconciliation $period): array
    {
        return $this->currentConfiguration();
    }
}
