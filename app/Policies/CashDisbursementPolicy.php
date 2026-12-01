<?php

namespace App\Policies;

use App\Models\CashDisbursement;
use App\Models\User;

class CashDisbursementPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->active($user) && $user->hasRole(['admin', 'staff']);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user) && (
            $user->hasRole('admin')
            || $user->hasSecurityPermission('submit_fund_requests')
            || ($user->hasRole('staff') && ! $user->securityPermissions()->exists())
        );
    }

    public function update(User $user, CashDisbursement $disbursement): bool
    {
        // Fund Requests are immutable after submission; corrections follow the
        // controlled workflow rather than editing the submitted record.
        return false;
    }

    public function view(User $user, CashDisbursement $disbursement): bool
    {
        return $this->viewAny($user) && $this->sameWorkspace($user, $disbursement);
    }

    public function uploadSignedVoucher(User $user, CashDisbursement $disbursement): bool
    {
        return $this->sameWorkspace($user, $disbursement)
            && ! $disbursement->isVoided()
            && $user->hasRole('staff')
            && (int) $disbursement->requested_by === (int) $user->id
            && $disbursement->status === 'pending'
            && filled($disbursement->dv_number)
            && (! $disbursement->latestVoucher()->exists() || $disbursement->latestVoucher()->where('review_status', 'missing')->exists());
    }

    public function recordPayment(User $user, CashDisbursement $disbursement): bool
    {
        return $this->sameWorkspace($user, $disbursement)
            && $user->hasRole('staff')
            && $disbursement->status === 'approved'
            && ! $disbursement->isVoided()
            && $disbursement->payment_status !== 'disbursed'
            && ! $disbursement->payment()->exists();
    }

    public function approve(User $user, CashDisbursement $disbursement): bool
    {
        return $this->sameWorkspace($user, $disbursement)
            && $user->hasRole('admin')
            && $disbursement->isPending()
            && (int) $disbursement->requested_by !== (int) $user->id
            && filled($disbursement->dv_number)
            && $disbursement->hasSignedVoucherForApproval();
    }

    public function reject(User $user, CashDisbursement $disbursement): bool
    {
        return $this->sameWorkspace($user, $disbursement)
            && $user->hasRole('admin')
            && $disbursement->isPending()
            && (int) $disbursement->requested_by !== (int) $user->id
            && filled($disbursement->dv_number);
    }

    public function generateVoucher(User $user, CashDisbursement $disbursement): bool
    {
        return $this->sameWorkspace($user, $disbursement)
            && $user->hasRole('staff')
            && $disbursement->isPending()
            && ! $disbursement->isVoided()
            && (int) $disbursement->requested_by === (int) $user->id
            && blank($disbursement->dv_number);
    }

    public function viewVoucher(User $user, CashDisbursement $disbursement): bool
    {
        return $this->sameWorkspace($user, $disbursement)
            && $user->hasRole(['admin', 'staff'])
            && filled($disbursement->dv_number)
            && ! $disbursement->isVoided()
            && ($user->hasRole('admin') || (int) $disbursement->requested_by === (int) $user->id);
    }

    public function void(User $user, CashDisbursement $disbursement): bool
    {
        return $this->sameWorkspace($user, $disbursement) && $user->hasRole('admin') && $disbursement->isCancellable();
    }

    private function active(User $user): bool { return app(\App\Support\Workspaces\WorkspaceAuthorizer::class)->hasActiveWorkspace(); }
    private function sameWorkspace(User $user, CashDisbursement $record): bool { return app(\App\Support\Workspaces\WorkspaceAuthorizer::class)->canAccessRecord($user, $record); }
}
