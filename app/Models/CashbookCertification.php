<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashbookCertification extends Model
{
    use Concerns\WorkspaceScoped;

    protected $fillable = ['workspace_id', 'year', 'month', 'status', 'prepared_by', 'submitted_at', 'verified_by', 'verified_at', 'returned_by', 'returned_at', 'remarks', 'treasurer_name', 'certification_date'];
    protected function casts(): array { return ['submitted_at' => 'datetime', 'verified_at' => 'datetime', 'returned_at' => 'datetime', 'certification_date' => 'date']; }
    public function preparer(): BelongsTo { return $this->belongsTo(User::class, 'prepared_by'); }
    public function verifier(): BelongsTo { return $this->belongsTo(User::class, 'verified_by'); }
    public function returner(): BelongsTo { return $this->belongsTo(User::class, 'returned_by'); }
    public function isLocked(): bool { return $this->status === 'verified'; }
}
