<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SavingsLoan extends Model
{
    protected $fillable = [
        'user_id',
        'reference_code',
        'title',
        'purpose',
        'principal_amount',
        'immediate_expense_amount',
        'added_to_monthly_balance',
        'repaid_amount',
        'remaining_amount',
        'borrowed_date',
        'original_due_date',
        'due_date',
        'repaid_at',
        'status',
        'reschedule_count',
        'expense_transaction_id',
        'payment_method_id',
        'notes',
    ];

    protected $casts = [
        'principal_amount' => 'decimal:2',
        'immediate_expense_amount' => 'decimal:2',
        'added_to_monthly_balance' => 'decimal:2',
        'repaid_amount' => 'decimal:2',
        'remaining_amount' => 'decimal:2',
        'borrowed_date' => 'date',
        'original_due_date' => 'date',
        'due_date' => 'date',
        'repaid_at' => 'date',
        'reschedule_count' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function expenseTransaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'expense_transaction_id');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function sources(): HasMany
    {
        return $this->hasMany(SavingsLoanSource::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(SavingsLoanEvent::class)
            ->orderByDesc('event_date')
            ->orderByDesc('id');
    }

    public function getIsOverdueAttribute(): bool
    {
        if ($this->status === 'repaid' || (float) $this->remaining_amount <= 0) {
            return false;
        }

        return $this->due_date->copy()->startOfDay()->lt(now()->startOfDay());
    }

    public function getDaysUntilDueAttribute(): int
    {
        return (int) now()->startOfDay()->diffInDays($this->due_date->copy()->startOfDay(), false);
    }

    public function getRepaymentProgressPercentAttribute(): float
    {
        $principal = (float) $this->principal_amount;
        if ($principal <= 0) {
            return 100.0;
        }

        return min(100.0, round(((float) $this->repaid_amount / $principal) * 100, 1));
    }
}
