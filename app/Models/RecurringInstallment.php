<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecurringInstallment extends Model
{
    protected $fillable = [
        'user_id',
        'recurring_transaction_id',
        'due_date',
        'scheduled_amount',
        'paid_amount',
        'remaining_amount',
        'status',
        'last_paid_date',
        'notes',
    ];

    protected $casts = [
        'due_date' => 'date',
        'scheduled_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'remaining_amount' => 'decimal:2',
        'last_paid_date' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recurringTransaction(): BelongsTo
    {
        return $this->belongsTo(RecurringTransaction::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function getProgressPercentAttribute(): float
    {
        $scheduled = (float) $this->scheduled_amount;
        if ($scheduled <= 0) {
            return 100.0;
        }

        return min(100.0, round(((float) $this->paid_amount / $scheduled) * 100, 1));
    }
}
