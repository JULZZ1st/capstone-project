<?php

namespace App\Services\Disbursements;

use App\Models\CashDisbursement;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RejectDisbursement
{
    public function handle(CashDisbursement $disbursement, string $reason, User $actor): CashDisbursement
    {
        return DB::transaction(function () use ($disbursement, $reason, $actor) {
            $disbursement = CashDisbursement::query()->lockForUpdate()->findOrFail($disbursement->id);

            Gate::forUser($actor)->authorize('reject', $disbursement);

            $disbursement->forceFill([
                'status' => 'rejected',
                'rejected_at' => now(),
                'rejection_reason' => $reason,
                'signed_voucher_status' => 'rejected',
            ])->save();
            $disbursement->latestVoucher->forceFill([
                'review_status' => 'rejected',
                'review_reason' => $reason,
            ])->save();
            SecurityActivityEvent::query()->create([
                'user_id' => $disbursement->requested_by,
                'actor_id' => $actor->id,
                'action' => 'disbursement_rejected',
                'summary' => "{$actor->name} rejected fund request #{$disbursement->id}.",
                'metadata' => ['disbursement_id' => $disbursement->id, 'reason' => $reason],
                'occurred_at' => now(),
            ]);

            return $disbursement;
        });
    }
}
