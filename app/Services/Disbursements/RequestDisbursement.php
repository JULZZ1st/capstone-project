<?php

namespace App\Services\Disbursements;

use App\Models\CashDisbursement;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use App\Support\Workspaces\WorkspaceContext;
use Illuminate\Support\Facades\DB;

class RequestDisbursement
{
    public function handle(array $data, User $user): CashDisbursement
    {
        return DB::transaction(function () use ($data, $user) {
            $requestedDate = now()->parse($data['requested_date']);
            $workspaceId = app(WorkspaceContext::class)->requireId();

            $disbursement = CashDisbursement::query()->create([
                'workspace_id' => $workspaceId,
                'amount' => $data['amount'],
                'purpose' => $data['purpose'],
                'request_type' => $data['request_type'] ?? 'non_emergency',
                'expense_category' => $data['expense_category'] ?? 'other',
                'emergency_category' => $data['emergency_category'] ?? null,
                'recipient' => $data['recipient'],
                'requested_date' => $data['requested_date'],
                'payee_address' => $data['payee_address'],
                'province' => config('disbursements.barangay.province'),
                'city_municipality' => config('disbursements.barangay.city_municipality'),
                'barangay' => config('disbursements.barangay.location_barangay'),
                'payee_tin' => $data['payee_tin'] ?? null,
                // Fund source is configured at deployment level; the request form does not select it.
                'fund_source' => $data['fund_source'] ?? config('disbursements.fund_sources.0'),
                'obr_number' => $data['obr_number'] ?? null,
                // The Annex 12 DV is generated once by the Staff requester for physical signing.
                'dv_number' => null,
                'notes' => $data['notes'] ?? null,
                'requested_by' => $user->id,
                'status' => 'pending',
            ]);

            SecurityActivityEvent::query()->create([
                'user_id' => $user->id,
                'actor_id' => $user->id,
                'action' => 'disbursement_requested',
                'summary' => "{$user->name} created a fund request for {$disbursement->amount}.",
                'metadata' => [
                    'disbursement_id' => $disbursement->id,
                    'purpose' => $disbursement->purpose,
                    'recipient' => $disbursement->recipient,
                    'requested_date' => $disbursement->requested_date?->toDateString(),
                ],
                'occurred_at' => now(),
            ]);

            return $disbursement;
        });
    }
}
