<?php

namespace App\Support\ActionIndicators;

use App\Models\BankReconciliation;
use App\Models\CashDisbursement;
use App\Models\CashbookCertification;
use App\Models\Contribution;
use App\Models\ReconciliationDiscrepancy;
use App\Models\User;

class ActionIndicatorService
{
    /**
     * Return actionable record counts for the active workspace.
     * WorkspaceScoped models apply the active workspace scope automatically.
     */
    public function forUser(?User $user): array
    {
        if (! $user || ! app(\App\Support\Workspaces\WorkspaceContext::class)->hasWorkspace()) {
            return $this->emptyIndicators();
        }

        return [
            'donations' => $user->hasRole('admin')
                ? $this->adminDonationCount($user)
                : $this->staffDonationCount($user),
            'inventory' => 0,
            'fund_requests' => $user->hasRole('admin')
                ? $this->adminFundRequestCount($user)
                : $this->staffFundRequestCount($user),
            'cashbook' => $user->hasRole('admin')
                ? CashbookCertification::query()->where('status', 'pending_verification')->count()
                : CashbookCertification::query()->where('status', 'returned_for_correction')->count(),
            'bank_reconciliation' => $user->hasRole('admin')
                ? $this->adminReconciliationCount($user)
                : $this->staffReconciliationCount($user),
        ];
    }

    /** @return array<int, array{label: string, tone: string}> */
    public function cashbookMonthStatuses(User $user, int $year): array
    {
        $statuses = [];

        CashbookCertification::query()
            ->where('year', $year)
            ->orderByDesc('id')
            ->get(['year', 'month', 'status'])
            ->each(function (CashbookCertification $certification) use (&$statuses, $user): void {
                $status = match (true) {
                    $certification->status === 'verified' => ['label' => 'Verified', 'tone' => 'success'],
                    $user->hasRole('admin') && $certification->status === 'pending_verification'
                        => ['label' => 'Pending verification', 'tone' => 'danger'],
                    $user->hasRole('staff') && $certification->status === 'returned_for_correction'
                        => ['label' => 'Needs correction', 'tone' => 'warning'],
                    default => null,
                };

                if ($status !== null && ! array_key_exists((int) $certification->month, $statuses)) {
                    $statuses[(int) $certification->month] = $status;
                }
            });

        return $statuses;
    }

    private function adminDonationCount(User $user): int
    {
        return (int) Contribution::query()
            ->whereNull('voided_at')
            ->where(function ($query) use ($user): void {
                $query->where(function ($query) use ($user): void {
                    $query->where(function ($query): void {
                        $query->where(function ($query): void {
                            $query->where('type', 'cash')->where('status', 'pending');
                        })->orWhere(function ($query): void {
                            $query->where('type', 'in_kind')->where('status', 'received');
                        });
                    })->where('created_by', '<>', $user->id)
                        ->whereNull('document_request_reason')
                        ->where(function ($query): void {
                            $query->whereNull('document_review_status')
                                ->orWhere('document_review_status', '<>', 'missing_deed_admin_review');
                        });
                })->orWhere(function ($query): void {
                    $query->where('certificate_requested', true)
                        ->where('certificate_status', 'pending')
                        ->whereNull('document_request_reason')
                        ->where(function ($query): void {
                            $query->whereNull('document_review_status')
                                ->orWhere('document_review_status', '<>', 'missing_deed_admin_review');
                        });
                });
            })
            ->count();
    }

    private function staffDonationCount(User $user): int
    {
        return (int) Contribution::query()
            ->whereNull('voided_at')
            ->where('created_by', $user->id)
            ->where(function ($query): void {
                $query->whereNotNull('document_request_reason')
                    ->orWhere('document_review_status', 'missing_deed_admin_review');
            })
            ->whereIn('status', ['pending', 'received'])
            ->count();
    }

    private function adminFundRequestCount(User $user): int
    {
        return (int) CashDisbursement::query()
            ->with('latestVoucher')
            ->where('status', 'pending')
            ->whereNull('voided_at')
            ->whereNotNull('dv_number')
            ->where('requested_by', '<>', $user->id)
            ->whereHas('latestVoucher', function ($query): void {
                $query->whereIn('review_status', ['pending_review', 'reviewed'])
                    ->whereIn('mime_type', ['application/pdf', 'image/jpeg', 'image/png']);
            })
            ->get()
            ->filter(fn (CashDisbursement $request): bool => $request->hasSignedVoucherForApproval())
            ->count();
    }

    private function staffFundRequestCount(User $user): int
    {
        return (int) CashDisbursement::query()
            ->where('status', 'pending')
            ->whereNull('voided_at')
            ->where('requested_by', $user->id)
            ->where(function ($query): void {
                $query->whereNull('dv_number')->orWhere('signed_voucher_status', 'missing');
            })
            ->count();
    }

    private function adminReconciliationCount(User $user): int
    {
        // A submitted period is one Admin review item. Pending discrepancy
        // reports are separate review items, even when they belong to the same
        // period, so the sidebar badge reflects the work still visible to the
        // Admin rather than only the number of distinct periods.
        $submittedPeriodCount = BankReconciliation::query()
            ->where('status', 'ready_for_review')
            ->where(function ($query) use ($user): void {
                $query->whereNull('prepared_by')->orWhere('prepared_by', '<>', $user->id);
            })
            ->count();

        $pendingDiscrepancyCount = ReconciliationDiscrepancy::query()
            ->where(function ($query): void {
                $query->whereNull('admin_review_status')->orWhere('admin_review_status', 'pending');
            })
            ->whereNotIn('resolution_status', ['resolved', 'accounted'])
            ->whereHas('period', fn ($query) => $query->whereNotIn('status', ['locked', 'approved_locked']))
            ->count();

        return $submittedPeriodCount + $pendingDiscrepancyCount;
    }

    private function staffReconciliationCount(User $user): int
    {
        $periodIds = BankReconciliation::query()
            ->where('status', 'draft')
            ->where('prepared_by', $user->id)
            ->pluck('id');

        $correctionPeriodIds = ReconciliationDiscrepancy::query()
            ->where('admin_review_status', 'correction_requested')
            ->whereHas('period', fn ($query) => $query->whereNotIn('status', ['locked', 'approved_locked']))
            ->pluck('bank_reconciliation_id');

        return $periodIds->merge($correctionPeriodIds)->unique()->count();
    }

    private function emptyIndicators(): array
    {
        return ['donations' => 0, 'inventory' => 0, 'fund_requests' => 0, 'cashbook' => 0, 'bank_reconciliation' => 0];
    }
}
