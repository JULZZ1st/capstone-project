<?php

namespace App\Services\Disbursements;

use App\Models\CashDisbursement;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ApproveDisbursement
{
    public function handle(CashDisbursement $disbursement, User $approver): CashDisbursement
    {
        return DB::transaction(function () use ($disbursement, $approver) {
            $disbursement = CashDisbursement::query()->lockForUpdate()->findOrFail($disbursement->id);

            Gate::forUser($approver)->authorize('approve', $disbursement);

            $disbursement->forceFill([
                'status' => 'approved',
                'approved_by' => $approver->id,
                'approved_at' => now(),
                'signed_voucher_status' => 'approved',
            ])->save();
            $disbursement->latestVoucher->forceFill(['review_status' => 'approved'])->save();
            $this->audit($disbursement, $approver, 'disbursement_approved');

            return $disbursement;
        });
    }

    private function audit(CashDisbursement $disbursement, User $actor, string $action): void
    {
        SecurityActivityEvent::query()->create([
            'user_id' => $disbursement->requested_by,
            'actor_id' => $actor->id,
            'action' => $action,
            'summary' => "{$actor->name} approved fund request #{$disbursement->id}.",
            'metadata' => ['disbursement_id' => $disbursement->id, 'amount' => $disbursement->amount],
            'occurred_at' => now(),
        ]);
    }
}
