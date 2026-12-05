<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashbookAdjustingEntry extends Model
{
    use Concerns\WorkspaceScoped;

    protected $fillable = [
        'workspace_id', 'created_by', 'bank_account', 'transaction_date',
        'reference_number', 'description', 'explanation', 'direction', 'amount', 'adjustment_type', 'evidence_path',
    ];

    protected function casts(): array
    {
        return ['transaction_date' => 'date', 'amount' => 'decimal:2'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isInflow(): bool
    {
        return $this->direction === 'inflow';
    }

    public function scopeForBankAccount($query, ?string $bankAccount)
    {
        $primary = config('bank_reconciliation.bank_accounts.0');

        return $query->where(function ($query) use ($bankAccount, $primary): void {
            $query->where('bank_account', $bankAccount);
            if ($bankAccount === $primary) {
                $query->orWhereNull('bank_account');
            }
        });
    }
}
