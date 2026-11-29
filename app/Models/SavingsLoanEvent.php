<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavingsLoanEvent extends Model
{
    protected $fillable = [
        'savings_loan_id',
        'user_id',
        'event_type',
        'title',
        'details',
        'amount',
        'event_date',
        'meta',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'event_date' => 'date',
        'meta' => 'array',
    ];

    public function loan(): BelongsTo
    {
        return $this->belongsTo(SavingsLoan::class, 'savings_loan_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
