<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankMatchSuggestion extends Model
{
    use Concerns\WorkspaceScoped;

    protected $fillable = [
        'workspace_id', 'bank_ledger_entry_id', 'cash_disbursement_id', 'status',
        'score', 'match_reasons', 'reviewed_by', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'match_reasons' => AsArrayObject::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function bankLedgerEntry(): BelongsTo
    {
        return $this->belongsTo(BankLedgerEntry::class);
    }

    public function cashDisbursement(): BelongsTo
    {
        return $this->belongsTo(CashDisbursement::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
