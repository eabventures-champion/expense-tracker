<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavingsLoanSource extends Model
{
    protected $fillable = [
        'savings_loan_id',
        'financial_goal_id',
        'goal_title_snapshot',
        'goal_color_snapshot',
        'principal_taken',
        'repaid_amount',
        'remaining_amount',
        'withdrawal_record_id',
    ];

    protected $casts = [
        'principal_taken' => 'decimal:2',
        'repaid_amount' => 'decimal:2',
        'remaining_amount' => 'decimal:2',
    ];

    public function loan(): BelongsTo
    {
        return $this->belongsTo(SavingsLoan::class, 'savings_loan_id');
    }

    public function financialGoal(): BelongsTo
    {
        return $this->belongsTo(FinancialGoal::class);
    }

    public function withdrawalRecord(): BelongsTo
    {
        return $this->belongsTo(SavingsRecord::class, 'withdrawal_record_id');
    }

    public function getRestoredPercentAttribute(): float
    {
        $taken = (float) $this->principal_taken;
        if ($taken <= 0) {
            return 100.0;
        }

        return min(100.0, round(((float) $this->repaid_amount / $taken) * 100, 1));
    }
}
