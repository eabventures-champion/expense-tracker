@php
    $expenseCategories = $categories->where('type', 'expense')->values();
    $borrowableGoals = $activeGoals->filter(fn($g) => (float)$g->current_amount > 0)->values();
@endphp

<!-- SAVINGS VAULT LOANS ("BORROW FROM YOURSELF") CENTER -->
<section id="savings-loans" class="section-block theme-ivory" style="border-left: 4px solid var(--plum);">
    <div class="section-header">
        <div>
            <div style="font-size: 10.5px; color: var(--plum); text-transform: uppercase; font-weight: 800; letter-spacing: 0.05em;">
                Self-Financing & Vault Restoration
            </div>
            <h2 class="section-title">Savings Vault Loans ("Borrow From Yourself")</h2>
            <div style="font-size: 12px; color: var(--text-muted); margin-top: 2px;">
                Borrow from specific Financial Goals, expense directly to your ledger, track every lifecycle step, repay in full or installments, and reschedule overdue dates
            </div>
        </div>
        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            @if($overdueSavingsLoansCount > 0)
                <span class="mono" style="font-size: 11px; font-weight: 800; padding: 4px 10px; border-radius: 9999px; background-color: var(--coral-soft); color: var(--coral-dark);">
                    ⚠ {{ $overdueSavingsLoansCount }} Overdue
                </span>
            @endif
            <button type="button" class="btn btn-plum btn-sm" onclick="openTakeSavingsLoanModal()">
                + Take Loan from Savings
            </button>
        </div>
    </div>

    <div class="section-body">
        @if($savingsLoans->isEmpty())
            <div style="background-color: var(--ivory-alt); border: 1px dashed var(--ivory-border); border-radius: 14px; padding: 24px 20px; display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap;">
                <div>
                    <strong style="font-size: 14px; color: var(--text-dark);">No Savings Vault Loans Active</strong>
                    <div style="font-size: 12px; color: var(--text-muted); margin-top: 3px; max-width: 620px;">
                        Need to cover an urgent expense from your {{ $user->currency }}{{ number_format((float)$totalExplicitSavings, 2) }} savings? Take a tracked self-loan from one or more Active Financial Goals — CediLedger will deduct from the chosen goal(s), expense it to your ledger, and remind you to restore your vault on schedule.
                    </div>
                </div>
                <button type="button" class="btn btn-plum btn-sm" onclick="openTakeSavingsLoanModal()">
                    + Take First Savings Loan
                </button>
            </div>
        @else
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr)); gap: 16px;">
                @foreach($savingsLoans as $loan)
                    @php
                        $isRepaid = $loan->status === 'repaid';
                        $isOverdue = $loan->is_overdue;
                        $daysLeft = $loan->days_until_due;
                        $repayPct = $loan->repayment_progress_percent;
                        $borderTopColor = $isRepaid ? 'var(--emerald)' : ($isOverdue ? 'var(--coral)' : '#E5A93C');
                        $cardBg = $isRepaid ? '#F4FBF8' : ($isOverdue ? '#FFF8F6' : 'var(--ivory-alt)');
                        $loanSourcesJson = $loan->sources->map(fn($s) => [
                            'id' => $s->id,
                            'goal_title' => $s->financialGoal?->title ?? $s->goal_title_snapshot,
                            'remaining' => (float) $s->remaining_amount,
                        ])->values();
                    @endphp
                    <div style="background-color: {{ $cardBg }}; border: 1.5px solid {{ $isOverdue ? 'rgba(230, 109, 85, 0.45)' : ($isRepaid ? 'rgba(45, 159, 120, 0.35)' : 'var(--ivory-border)') }}; border-top: 4px solid {{ $borderTopColor }}; border-radius: 14px; padding: 16px; display: flex; flex-direction: column; gap: 11px; min-width: 0; overflow: hidden;">
                        <!-- Top row: Ref + Status Badges -->
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                            <span class="mono" style="font-size: 10.5px; font-weight: 800; color: var(--plum); background-color: #FFFFFF; border: 1px solid var(--ivory-border); padding: 2px 8px; border-radius: 9999px;">
                                {{ $loan->reference_code }}
                            </span>
                            <div style="display: inline-flex; align-items: center; gap: 5px; flex-wrap: wrap;">
                                @if($loan->reschedule_count > 0 && !$isRepaid)
                                    <span class="mono" style="font-size: 9.5px; font-weight: 700; padding: 2px 7px; border-radius: 9999px; background-color: rgba(78, 115, 223, 0.14); color: var(--blue);">
                                        Rescheduled {{ $loan->reschedule_count }}x
                                    </span>
                                @endif
                                @if($isRepaid)
                                    <span class="mono" style="font-size: 10px; font-weight: 800; padding: 2px 9px; border-radius: 9999px; background-color: var(--emerald-soft); color: var(--emerald-dark);">
                                        ✓ 100% RESTORED
                                    </span>
                                @elseif($isOverdue)
                                    <span class="mono" style="font-size: 10px; font-weight: 800; padding: 2px 9px; border-radius: 9999px; background-color: var(--coral-soft); color: var(--coral-dark);">
                                        ⚠ OVERDUE ({{ abs($daysLeft) }}d)
                                    </span>
                                @elseif($loan->status === 'partial')
                                    <span class="mono" style="font-size: 10px; font-weight: 800; padding: 2px 9px; border-radius: 9999px; background-color: rgba(229, 169, 60, 0.22); color: #9E6B12;">
                                        PARTIALLY REPAID • {{ $repayPct }}%
                                    </span>
                                @else
                                    <span class="mono" style="font-size: 10px; font-weight: 800; padding: 2px 9px; border-radius: 9999px; background-color: rgba(30, 27, 46, 0.1); color: var(--plum);">
                                        ACTIVE LOAN
                                    </span>
                                @endif
                            </div>
                        </div>

                        <!-- Title & Purpose -->
                        <div>
                            <h3 style="font-size: 15px; color: var(--text-dark);">{{ $loan->title }}</h3>
                            @if($loan->purpose)
                                <div style="font-size: 11.5px; color: var(--text-muted); margin-top: 2px;">{{ $loan->purpose }}</div>
                            @endif
                        </div>

                        <!-- 3-Column Money Strip -->
                        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; background-color: #FFFFFF; border: 1px solid var(--ivory-border); border-radius: 10px; padding: 9px 10px;">
                            <div>
                                <div style="font-size: 9.5px; text-transform: uppercase; font-weight: 700; color: var(--text-muted);">Borrowed</div>
                                <div class="mono" style="font-size: 13px; font-weight: 800; color: var(--text-dark); margin-top: 2px;">
                                    {{ $user->currency }}{{ number_format((float)$loan->principal_amount, 2) }}
                                </div>
                            </div>
                            <div>
                                <div style="font-size: 9.5px; text-transform: uppercase; font-weight: 700; color: var(--text-muted);">Restored</div>
                                <div class="mono" style="font-size: 13px; font-weight: 800; color: var(--emerald-dark); margin-top: 2px;">
                                    {{ $user->currency }}{{ number_format((float)$loan->repaid_amount, 2) }}
                                </div>
                            </div>
                            <div>
                                <div style="font-size: 9.5px; text-transform: uppercase; font-weight: 700; color: var(--text-muted);">Remaining</div>
                                <div class="mono" style="font-size: 13px; font-weight: 800; color: {{ $isRepaid ? 'var(--emerald-dark)' : 'var(--coral-dark)' }}; margin-top: 2px;">
                                    {{ $user->currency }}{{ number_format((float)$loan->remaining_amount, 2) }}
                                </div>
                            </div>
                        </div>

                        <!-- Progress Bar -->
                        <div>
                            <div style="display: flex; justify-content: space-between; font-size: 10.5px; color: var(--text-muted); margin-bottom: 4px;">
                                <span>Vault Restoration Progress</span>
                                <strong class="mono" style="color: var(--emerald-dark);">{{ number_format($repayPct, 1) }}%</strong>
                            </div>
                            <div class="progress-track" style="height: 8px;">
                                <div class="progress-fill" style="width: {{ $repayPct }}%; background-color: {{ $isRepaid ? 'var(--emerald)' : '#2D9F78' }};"></div>
                            </div>
                        </div>

                        <!-- Source Financial Goals Breakdown -->
                        <div style="display: flex; flex-direction: column; gap: 4px;">
                            <div style="font-size: 10px; font-weight: 800; text-transform: uppercase; color: var(--text-muted);">Drawn From Financial Goal(s)</div>
                            <div style="display: flex; flex-wrap: wrap; gap: 5px;">
                                @foreach($loan->sources as $src)
                                    @php
                                        $srcGoalTitle = $src->financialGoal?->title ?? $src->goal_title_snapshot;
                                        $srcGoalColor = $src->financialGoal?->color ?? $src->goal_color_snapshot;
                                    @endphp
                                    <span class="cat-badge" style="background-color: #FFFFFF; border: 1px solid var(--ivory-border); font-size: 11px; max-width: 100%; white-space: normal; line-height: 1.35; align-items: flex-start; border-radius: 10px; padding: 4px 9px; word-break: break-word; overflow-wrap: anywhere;">
                                        <span class="cat-swatch" style="background-color: {{ $srcGoalColor }}; flex-shrink: 0; margin-top: 3px;"></span>
                                        <span style="min-width: 0;">{{ $srcGoalTitle }}: <strong class="mono" style="white-space: nowrap;">{{ $user->currency }}{{ number_format((float)$src->principal_taken, 2) }}</strong></span>
                                    </span>
                                @endforeach
                            </div>
                        </div>

                        <!-- Linked Expense + Monthly Balance Addition + Key Dates -->
                        <div style="display: flex; flex-direction: column; gap: 4px; font-size: 11.5px; color: var(--text-muted); border-top: 1px dashed var(--ivory-border); padding-top: 8px;">
                            @if($loan->expenseTransaction)
                                <div>
                                    Expensed Now: <strong style="color: var(--text-dark);">{{ $loan->expenseTransaction->category?->name ?? 'Expense' }}</strong>
                                    <span class="mono" style="color: var(--coral-dark); font-weight: 700;">({{ $user->currency }}{{ number_format((float)$loan->expenseTransaction->amount, 2) }})</span>
                                </div>
                            @endif
                            @if((float)$loan->added_to_monthly_balance > 0)
                                <div>
                                    Added to Monthly Balance: <strong class="mono" style="color: var(--blue);">+{{ $user->currency }}{{ number_format((float)$loan->added_to_monthly_balance, 2) }}</strong>
                                    <span>(available to spend later)</span>
                                </div>
                            @endif
                            <div style="display: flex; justify-content: space-between; flex-wrap: wrap; gap: 6px;">
                                <span>Borrowed: <strong class="mono" style="color: var(--text-dark);">{{ $loan->borrowed_date->format('d M Y') }}</strong></span>
                                <span>
                                    @if($isRepaid)
                                        Repaid: <strong class="mono" style="color: var(--emerald-dark);">{{ $loan->repaid_at?->format('d M Y') }}</strong>
                                    @else
                                        Due: <strong class="mono" style="color: {{ $isOverdue ? 'var(--coral-dark)' : 'var(--text-dark)' }};">{{ $loan->due_date->format('d M Y') }}</strong>
                                    @endif
                                </span>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 6px; flex-wrap: wrap; margin-top: auto; padding-top: 4px;">
                            <div style="display: inline-flex; align-items: center; gap: 5px; flex-wrap: wrap;">
                                <button type="button"
                                        class="btn btn-ivory btn-sm"
                                        style="padding: 4px 9px; font-size: 11px;"
                                        onclick="openLoanProcessModal({{ $loan->id }})">
                                    📋 View Process ({{ $loan->events->count() }})
                                </button>
                                <button type="button"
                                        class="btn btn-ivory btn-sm"
                                        style="padding: 4px 9px; font-size: 11px;"
                                        title="Edit loan details, dates, or expense/balance split"
                                        onclick='openEditSavingsLoanModal({
                                            id: {{ $loan->id }},
                                            ref: @json($loan->reference_code),
                                            title: @json($loan->title),
                                            purpose: @json($loan->purpose ?? ""),
                                            borrowedDateIso: @json($loan->borrowed_date->toDateString()),
                                            dueDateIso: @json($loan->due_date->toDateString()),
                                            paymentMethodId: @json($loan->payment_method_id),
                                            principal: {{ (float)$loan->principal_amount }},
                                            immediateExpense: {{ (float)$loan->immediate_expense_amount }},
                                            expenseCategoryId: @json($loan->expenseTransaction?->expense_category_id),
                                            expenseSubcategoryId: @json($loan->expenseTransaction?->expense_subcategory_id)
                                        })'>
                                    ✎ Edit
                                </button>
                            </div>
                            @if(!$isRepaid)
                                <div style="display: inline-flex; align-items: center; gap: 5px; flex-wrap: wrap;">
                                    <button type="button"
                                            class="btn {{ $isOverdue ? 'btn-coral' : 'btn-mustard' }} btn-sm"
                                            style="padding: 4px 9px; font-size: 11px;"
                                            onclick='openRescheduleLoanModal({
                                                id: {{ $loan->id }},
                                                ref: @json($loan->reference_code),
                                                title: @json($loan->title),
                                                currentDueLabel: @json($loan->due_date->format("d M Y")),
                                                currentDueIso: @json($loan->due_date->toDateString()),
                                                borrowedDateIso: @json($loan->borrowed_date->toDateString()),
                                                isOverdue: {{ $isOverdue ? "true" : "false" }}
                                            })'>
                                        {{ $isOverdue ? '📅 Set New Date' : '📅 Reschedule' }}
                                    </button>
                                    <button type="button"
                                            class="btn btn-emerald btn-sm"
                                            style="padding: 4px 10px; font-size: 11px;"
                                            onclick='openRepayLoanModal({
                                                id: {{ $loan->id }},
                                                ref: @json($loan->reference_code),
                                                title: @json($loan->title),
                                                principal: {{ (float)$loan->principal_amount }},
                                                repaid: {{ (float)$loan->repaid_amount }},
                                                remaining: {{ (float)$loan->remaining_amount }},
                                                sources: @json($loanSourcesJson)
                                            })'>
                                        ↩ Repay Loan
                                    </button>
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</section>

<!-- PER-LOAN PROCESS & AUDIT TRAIL MODALS -->
@foreach($savingsLoans as $loan)
    @php
        $isRepaid = $loan->status === 'repaid';
        $isOverdue = $loan->is_overdue;
    @endphp
    <div id="loanProcessModal_{{ $loan->id }}" class="modal-backdrop loan-process-modal" onclick="if(event.target === this) closeLoanProcessModals()">
        <div class="modal-box" style="max-width: 720px;">
            <div class="modal-header">
                <div>
                    <div style="font-size: 10.5px; color: #5CE0B5; text-transform: uppercase; font-weight: 700; letter-spacing: 0.05em;">
                        Savings Vault Loan Process & Audit Trail • {{ $loan->reference_code }}
                    </div>
                    <h3 style="font-size: 16.5px; margin-top: 2px;">{{ $loan->title }}</h3>
                </div>
                <button type="button" class="btn btn-coral btn-sm" onclick="closeLoanProcessModals()">✕ Close</button>
            </div>
            <div class="modal-body" style="display: flex; flex-direction: column; gap: 16px; max-height: 78vh; overflow-y: auto;">
                <!-- 4-Step Lifecycle Stepper -->
                <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; background-color: var(--ivory-alt); border: 1px solid var(--ivory-border); border-radius: 12px; padding: 12px;">
                    <div style="text-align: center;">
                        <div class="mono" style="font-size: 10px; font-weight: 800; color: var(--emerald-dark);">✓ STEP 1</div>
                        <div style="font-size: 11.5px; font-weight: 700; color: var(--text-dark); margin-top: 2px;">Drawn from Goals</div>
                        <div class="mono" style="font-size: 10.5px; color: var(--text-muted);">{{ $loan->borrowed_date->format('d M Y') }}</div>
                    </div>
                    <div style="text-align: center;">
                        <div class="mono" style="font-size: 10px; font-weight: 800; color: {{ $loan->expenseTransaction ? 'var(--emerald-dark)' : 'var(--text-muted)' }};">
                            {{ $loan->expenseTransaction ? '✓ STEP 2' : '• STEP 2' }}
                        </div>
                        <div style="font-size: 11.5px; font-weight: 700; color: var(--text-dark); margin-top: 2px;">Expensed to Ledger</div>
                        <div class="mono" style="font-size: 10.5px; color: var(--text-muted);">{{ $loan->expenseTransaction ? 'Posted' : 'Optional' }}</div>
                    </div>
                    <div style="text-align: center;">
                        <div class="mono" style="font-size: 10px; font-weight: 800; color: {{ (float)$loan->repaid_amount > 0 ? 'var(--emerald-dark)' : '#9E6B12' }};">
                            {{ (float)$loan->repaid_amount > 0 ? '✓ STEP 3' : '⏳ STEP 3' }}
                        </div>
                        <div style="font-size: 11.5px; font-weight: 700; color: var(--text-dark); margin-top: 2px;">Repayment</div>
                        <div class="mono" style="font-size: 10.5px; color: var(--text-muted);">{{ number_format($loan->repayment_progress_percent, 1) }}% Done</div>
                    </div>
                    <div style="text-align: center;">
                        <div class="mono" style="font-size: 10px; font-weight: 800; color: {{ $isRepaid ? 'var(--emerald-dark)' : ($isOverdue ? 'var(--coral-dark)' : 'var(--text-muted)') }};">
                            {{ $isRepaid ? '✓ STEP 4' : ($isOverdue ? '⚠ OVERDUE' : '○ STEP 4') }}
                        </div>
                        <div style="font-size: 11.5px; font-weight: 700; color: var(--text-dark); margin-top: 2px;">Vaults Restored</div>
                        <div class="mono" style="font-size: 10.5px; color: var(--text-muted);">
                            {{ $isRepaid ? $loan->repaid_at?->format('d M Y') : 'Due ' . $loan->due_date->format('d M Y') }}
                        </div>
                    </div>
                </div>

                <!-- Goal-by-Goal Restoration Breakdown -->
                <div>
                    <div style="font-size: 11px; font-weight: 800; text-transform: uppercase; color: var(--text-muted); margin-bottom: 8px;">
                        Goal-by-Goal Restoration Breakdown
                    </div>
                    <div class="table-wrap" style="border: 1px solid var(--ivory-border); border-radius: 10px;">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Source Financial Goal</th>
                                    <th style="text-align: right;">Taken</th>
                                    <th style="text-align: right;">Restored</th>
                                    <th style="text-align: right;">Still Owed</th>
                                    <th style="text-align: right;">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($loan->sources as $src)
                                    @php
                                        $srcGoalTitle = $src->financialGoal?->title ?? $src->goal_title_snapshot;
                                        $srcGoalColor = $src->financialGoal?->color ?? $src->goal_color_snapshot;
                                    @endphp
                                    <tr>
                                        <td>
                                            <span class="cat-swatch" style="background-color: {{ $srcGoalColor }}; margin-right: 6px;"></span>
                                            <strong>{{ $srcGoalTitle }}</strong>
                                        </td>
                                        <td class="mono" style="text-align: right;">{{ $user->currency }}{{ number_format((float)$src->principal_taken, 2) }}</td>
                                        <td class="mono" style="text-align: right; color: var(--emerald-dark); font-weight: 700;">{{ $user->currency }}{{ number_format((float)$src->repaid_amount, 2) }}</td>
                                        <td class="mono" style="text-align: right; color: {{ (float)$src->remaining_amount > 0 ? 'var(--coral-dark)' : 'var(--emerald-dark)' }}; font-weight: 800;">
                                            {{ $user->currency }}{{ number_format((float)$src->remaining_amount, 2) }}
                                        </td>
                                        <td class="mono" style="text-align: right; font-size: 11px; font-weight: 700;">
                                            {{ number_format($src->restored_percent, 0) }}%
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                @if($loan->original_due_date->toDateString() !== $loan->due_date->toDateString())
                    <div style="background-color: #FFFBF2; border: 1px solid #F2D79B; border-radius: 10px; padding: 10px 12px; font-size: 12px; display: flex; justify-content: space-between; flex-wrap: wrap; gap: 6px;">
                        <span>Original Repayment Due Date: <strong class="mono">{{ $loan->original_due_date->format('d M Y') }}</strong></span>
                        <span>Current Due Date: <strong class="mono" style="color: var(--plum);">{{ $loan->due_date->format('d M Y') }}</strong> ({{ $loan->reschedule_count }}x rescheduled)</span>
                    </div>
                @endif

                <!-- Chronological Process Timeline -->
                <div>
                    <div style="font-size: 11px; font-weight: 800; text-transform: uppercase; color: var(--text-muted); margin-bottom: 8px;">
                        Complete Process History ({{ $loan->events->count() }} Events)
                    </div>
                    <div style="display: flex; flex-direction: column; gap: 8px;">
                        @foreach($loan->events as $ev)
                            @php
                                $evColor = match ($ev->event_type) {
                                    'disbursed' => '#4E73DF',
                                    'expensed' => '#E66D55',
                                    'balance_funded' => '#0EA5E9',
                                    'repayment' => '#2D9F78',
                                    'rescheduled' => '#E5A93C',
                                    'edited' => '#646A7A',
                                    'settled' => '#1E1B2E',
                                    default => '#646A7A',
                                };
                                $evIcon = match ($ev->event_type) {
                                    'disbursed' => '🏦',
                                    'expensed' => '🧾',
                                    'balance_funded' => '💳',
                                    'repayment' => '↩',
                                    'rescheduled' => '📅',
                                    'edited' => '✎',
                                    'settled' => '🏆',
                                    default => '•',
                                };
                            @endphp
                            <div style="background-color: #FFFFFF; border: 1px solid var(--ivory-border); border-left: 4px solid {{ $evColor }}; border-radius: 10px; padding: 10px 12px;">
                                <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                                    <strong style="font-size: 12.5px; color: var(--text-dark);">{{ $evIcon }} {{ $ev->title }}</strong>
                                    <div style="display: inline-flex; align-items: center; gap: 8px;">
                                        @if($ev->amount !== null)
                                            <span class="mono" style="font-size: 11.5px; font-weight: 800; color: {{ $evColor }};">
                                                {{ $user->currency }}{{ number_format((float)$ev->amount, 2) }}
                                            </span>
                                        @endif
                                        <span class="mono" style="font-size: 10.5px; color: var(--text-muted);">{{ $ev->event_date->format('d M Y') }}</span>
                                    </div>
                                </div>
                                @if($ev->details)
                                    <div style="font-size: 11.5px; color: var(--text-muted); margin-top: 4px; line-height: 1.45;">{{ $ev->details }}</div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
@endforeach

<!-- MODAL: TAKE LOAN FROM SAVINGS -->
<div id="takeSavingsLoanModal" class="modal-backdrop" onclick="if(event.target === this) closeTakeSavingsLoanModal()">
    <div class="modal-box" style="max-width: 640px;">
        <div class="modal-header">
            <div>
                <div style="font-size: 10.5px; color: #F5C469; text-transform: uppercase; font-weight: 700;">Borrow From Yourself</div>
                <h3 style="font-size: 16px;">Take a Loan from Savings Goals</h3>
            </div>
            <button type="button" class="btn btn-coral btn-sm" onclick="closeTakeSavingsLoanModal()">✕ Close</button>
        </div>
        <div class="modal-body" style="max-height: 78vh; overflow-y: auto;">
            @if($borrowableGoals->isEmpty())
                <div style="text-align: center; padding: 20px; color: var(--text-muted);">
                    You need at least one Active Financial Goal with a positive balance before taking a Savings Vault Loan.
                </div>
            @else
                <form action="{{ route('savings.loans.store') }}" method="POST" style="display: flex; flex-direction: column; gap: 14px;">
                    @csrf
                    <div class="form-grid" style="grid-template-columns: 1.4fr 1fr;">
                        <div class="form-group">
                            <label class="form-label">Loan Title / What is this for?</label>
                            <input type="text" name="title" id="loan_modal_title" class="form-control" placeholder="e.g., Urgent Vehicle Repair" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Payment Method</label>
                            <select name="payment_method_id" class="form-control">
                                @foreach($paymentMethods as $pm)
                                    <option value="{{ $pm->id }}">{{ $pm->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Purpose / Process Notes (Optional)</label>
                        <input type="text" name="purpose" class="form-control" placeholder="e.g., Short-term bridge until month-end salary">
                    </div>

                    <!-- Step 1: Goal-by-Goal Allocation -->
                    <div style="background-color: var(--ivory-alt); border: 1px solid var(--ivory-border); border-radius: 12px; padding: 12px 14px; display: flex; flex-direction: column; gap: 10px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                            <div>
                                <div style="font-size: 11px; font-weight: 800; text-transform: uppercase; color: var(--plum);">
                                    1. Specify Which Financial Goal(s) to Borrow From
                                </div>
                                <div style="font-size: 11px; color: var(--text-muted);">
                                    Take the full amount from one goal or split across multiple goals
                                </div>
                            </div>
                            <span class="mono" style="font-size: 11.5px; font-weight: 800; color: var(--emerald-dark);">
                                Total Savings: {{ $user->currency }}{{ number_format((float)$totalExplicitSavings, 2) }}
                            </span>
                        </div>

                        @foreach($borrowableGoals as $idx => $bGoal)
                            <div style="background-color: #FFFFFF; border: 1px solid var(--ivory-border); border-left: 4px solid {{ $bGoal->color }}; border-radius: 10px; padding: 9px 11px; display: grid; grid-template-columns: 1fr 150px; gap: 10px; align-items: center;">
                                <div>
                                    <div style="font-weight: 700; font-size: 12.5px; color: var(--text-dark);">{{ $bGoal->title }}</div>
                                    <div class="mono" style="font-size: 11px; color: var(--text-muted); margin-top: 2px;">
                                        Available: <strong style="color: var(--emerald-dark);">{{ $user->currency }}{{ number_format((float)$bGoal->current_amount, 2) }}</strong>
                                        <span id="loan_goal_after_{{ $bGoal->id }}" style="margin-left: 6px;"></span>
                                    </div>
                                </div>
                                <div>
                                    <input type="hidden" name="allocations[{{ $idx }}][financial_goal_id]" value="{{ $bGoal->id }}">
                                    <input type="number"
                                           step="0.01"
                                           min="0"
                                           max="{{ number_format((float)$bGoal->current_amount, 2, '.', '') }}"
                                           name="allocations[{{ $idx }}][amount]"
                                           id="loan_alloc_goal_{{ $bGoal->id }}"
                                           data-goal-id="{{ $bGoal->id }}"
                                           data-available="{{ number_format((float)$bGoal->current_amount, 2, '.', '') }}"
                                           class="form-control mono loan-alloc-input"
                                           placeholder="0.00"
                                           oninput="recalculateSavingsLoanPreview()">
                                </div>
                            </div>
                        @endforeach

                        <div id="loan_total_preview_banner" style="background: linear-gradient(135deg, #1E1B2E 0%, #2D2747 100%); color: #FFFFFF; border-radius: 10px; padding: 10px 13px; display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;">
                            <div>
                                <div style="font-size: 10px; text-transform: uppercase; color: #F5C469; font-weight: 700;">Total Loan Principal</div>
                                <div id="loan_total_principal_display" class="mono" style="font-size: 16px; font-weight: 800;">{{ $user->currency }}0.00</div>
                            </div>
                            <div style="text-align: right;">
                                <div style="font-size: 10px; text-transform: uppercase; color: #5CE0B5; font-weight: 700;">Projected Explicit Savings After Loan</div>
                                <div id="loan_projected_savings_display" class="mono" style="font-size: 14px; font-weight: 800;">
                                    {{ $user->currency }}{{ number_format((float)$totalExplicitSavings, 2) }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Step 2: Dates -->
                    <div class="form-grid" style="grid-template-columns: repeat(2, 1fr);">
                        <div class="form-group">
                            <label class="form-label">2. Borrowing Date</label>
                            <input type="date" name="borrowed_date" value="{{ now()->toDateString() }}" class="form-control mono" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Planned Repayment Due Date</label>
                            <input type="date" name="due_date" value="{{ now()->addDays(30)->toDateString() }}" class="form-control mono" required>
                        </div>
                    </div>

                    <!-- Step 3: Expense Now vs Add Remaining to Monthly Balance -->
                    <div style="background-color: #FFFBF2; border: 1px solid #F2D79B; border-radius: 12px; padding: 12px 14px; display: flex; flex-direction: column; gap: 10px;">
                        <label style="display: flex; align-items: center; gap: 8px; font-size: 12.5px; font-weight: 700; color: var(--text-dark); cursor: pointer;">
                            <input type="hidden" name="record_as_expense" value="0">
                            <input type="checkbox" name="record_as_expense" id="loan_record_as_expense" value="1" checked onchange="toggleLoanExpenseCategoryRow()">
                            <span>3. Expense part or all of this loan immediately (unused portion goes to Monthly Net Balance)</span>
                        </label>
                        <div id="loan_expense_category_row" style="display: flex; flex-direction: column; gap: 10px;">
                            <div class="form-group" style="margin: 0;">
                                <div style="display: flex; align-items: center; justify-content: space-between; gap: 6px; margin-bottom: 4px; flex-wrap: wrap;">
                                    <label class="form-label" style="margin: 0;">Amount to Expense Immediately ({{ $user->currency }})</label>
                                    <div style="display: inline-flex; gap: 4px;">
                                        <button type="button" class="btn btn-ivory btn-sm" style="padding: 1.5px 7px; font-size: 10px;" onclick="setImmediateExpenseRatio(0)">0% (All to Balance)</button>
                                        <button type="button" class="btn btn-ivory btn-sm" style="padding: 1.5px 7px; font-size: 10px;" onclick="setImmediateExpenseRatio(0.5)">50%</button>
                                        <button type="button" class="btn btn-ivory btn-sm" style="padding: 1.5px 7px; font-size: 10px;" onclick="setImmediateExpenseRatio(1)">100% Expense</button>
                                    </div>
                                </div>
                                <input type="number"
                                       step="0.01"
                                       min="0"
                                       name="immediate_expense_amount"
                                       id="loan_immediate_expense_input"
                                       class="form-control mono"
                                       placeholder="Leave blank for full amount, or enter partial amount (e.g. 400.00)"
                                       oninput="recalculateSavingsLoanPreview()">
                            </div>
                            <div class="form-grid" style="grid-template-columns: repeat(2, 1fr);">
                                <div class="form-group" style="margin: 0;">
                                    <label class="form-label">Expense Category</label>
                                    <select name="expense_category_id" id="loan_expense_category" class="form-control" onchange="syncLoanExpenseSubcategories()">
                                        @foreach($expenseCategories as $cat)
                                            <option value="{{ $cat->id }}" data-subcategories='@json($cat->subcategories)'>{{ $cat->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="form-group" style="margin: 0;">
                                    <label class="form-label">Subcategory (Optional)</label>
                                    <select name="expense_subcategory_id" id="loan_expense_subcategory" class="form-control">
                                        <option value="">General / Unspecified</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div style="background-color: #FFFFFF; border: 1px solid #E6CFA0; border-radius: 9px; padding: 9px 11px; display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; font-size: 11.5px;">
                            <div>
                                <div style="font-size: 9.5px; text-transform: uppercase; font-weight: 700; color: var(--text-muted);">Expensed Now</div>
                                <div id="loan_split_expense_display" class="mono" style="font-size: 13px; font-weight: 800; color: var(--coral-dark); margin-top: 2px;">{{ $user->currency }}0.00</div>
                            </div>
                            <div>
                                <div style="font-size: 9.5px; text-transform: uppercase; font-weight: 700; color: var(--text-muted);">Added to Monthly Net Balance</div>
                                <div id="loan_split_balance_display" class="mono" style="font-size: 13px; font-weight: 800; color: var(--blue); margin-top: 2px;">+{{ $user->currency }}0.00</div>
                            </div>
                        </div>
                    </div>

                    <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 4px;">
                        <button type="button" class="btn btn-ivory" onclick="closeTakeSavingsLoanModal()">Cancel</button>
                        <button type="submit" class="btn btn-plum">Confirm & Disburse Savings Loan</button>
                    </div>
                </form>
            @endif
        </div>
    </div>
</div>

<!-- MODAL: REPAY SAVINGS LOAN -->
<div id="repayLoanModal" class="modal-backdrop" onclick="if(event.target === this) closeRepayLoanModal()">
    <div class="modal-box" style="max-width: 500px;">
        <div class="modal-header">
            <div>
                <div style="font-size: 10.5px; color: #5CE0B5; text-transform: uppercase; font-weight: 700;">Restore Savings Vault</div>
                <h3 id="repay_loan_modal_title" style="font-size: 16px;">Repay Savings Loan</h3>
            </div>
            <button type="button" class="btn btn-coral btn-sm" onclick="closeRepayLoanModal()">✕ Close</button>
        </div>
        <div class="modal-body">
            <form id="repayLoanForm" method="POST" style="display: flex; flex-direction: column; gap: 13px;">
                @csrf
                <div style="background-color: var(--ivory-alt); border: 1px solid var(--ivory-border); border-radius: 10px; padding: 10px 12px; display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; text-align: center;">
                    <div>
                        <div style="font-size: 9.5px; text-transform: uppercase; color: var(--text-muted); font-weight: 700;">Borrowed</div>
                        <div id="repay_principal_disp" class="mono" style="font-size: 13px; font-weight: 700; margin-top: 2px;">—</div>
                    </div>
                    <div>
                        <div style="font-size: 9.5px; text-transform: uppercase; color: var(--text-muted); font-weight: 700;">Restored</div>
                        <div id="repay_repaid_disp" class="mono" style="font-size: 13px; font-weight: 700; color: var(--emerald-dark); margin-top: 2px;">—</div>
                    </div>
                    <div>
                        <div style="font-size: 9.5px; text-transform: uppercase; color: var(--text-muted); font-weight: 700;">Remaining</div>
                        <div id="repay_remaining_disp" class="mono" style="font-size: 13px; font-weight: 800; color: var(--coral-dark); margin-top: 2px;">—</div>
                    </div>
                </div>

                <div class="form-grid" style="grid-template-columns: repeat(2, 1fr);">
                    <div class="form-group">
                        <label class="form-label">Repayment Amount ({{ $user->currency }})</label>
                        <input type="number" step="0.01" min="0.01" name="amount" id="repay_loan_amount" class="form-control mono" oninput="updateRepayLoanPreview()" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Repayment Date</label>
                        <input type="date" name="repayment_date" value="{{ now()->toDateString() }}" class="form-control mono" required>
                    </div>
                </div>

                <div class="form-grid" style="grid-template-columns: repeat(2, 1fr);">
                    <div class="form-group">
                        <label class="form-label">Funding Source</label>
                        <select name="funding_source" class="form-control">
                            <option value="monthly_income" selected>From Monthly Income</option>
                            <option value="free_capital">Free / External Capital</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Payment Method</label>
                        <select name="payment_method_id" class="form-control">
                            @foreach($paymentMethods as $pm)
                                <option value="{{ $pm->id }}">{{ $pm->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div id="repay_target_source_wrap" class="form-group" style="display: none;">
                    <label class="form-label">Goal Restoration Priority</label>
                    <select name="target_source_id" id="repay_target_source_select" class="form-control"></select>
                </div>

                <div class="form-group">
                    <label class="form-label">Repayment Note (Optional)</label>
                    <input type="text" name="notes" class="form-control" placeholder="e.g., First installment from November salary">
                </div>

                <div id="repay_live_preview" class="mono" style="font-size: 11.5px; background-color: #F4FBF8; border: 1px solid rgba(45, 159, 120, 0.3); border-radius: 8px; padding: 9px 11px; color: var(--text-dark);"></div>

                <div style="display: flex; justify-content: flex-end; gap: 10px;">
                    <button type="button" class="btn btn-ivory" onclick="closeRepayLoanModal()">Cancel</button>
                    <button type="submit" class="btn btn-emerald">Post Repayment & Restore Vault</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: RESCHEDULE DUE DATE -->
<div id="rescheduleLoanModal" class="modal-backdrop" onclick="if(event.target === this) closeRescheduleLoanModal()">
    <div class="modal-box" style="max-width: 450px;">
        <div class="modal-header">
            <div>
                <div style="font-size: 10.5px; color: #F5C469; text-transform: uppercase; font-weight: 700;">Repayment Schedule</div>
                <h3 id="reschedule_loan_modal_title" style="font-size: 16px;">Set New Repayment Due Date</h3>
            </div>
            <button type="button" class="btn btn-coral btn-sm" onclick="closeRescheduleLoanModal()">✕ Close</button>
        </div>
        <div class="modal-body">
            <form id="rescheduleLoanForm" method="POST" style="display: flex; flex-direction: column; gap: 13px;">
                @csrf
                <div id="reschedule_status_banner" style="background-color: #FFFBF2; border: 1px solid #F2D79B; border-radius: 10px; padding: 10px 12px; font-size: 12px; color: var(--text-dark);"></div>
                <div class="form-group">
                    <label class="form-label">New Repayment Due Date</label>
                    <input type="date" name="new_due_date" id="reschedule_new_due_date" class="form-control mono" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Reason for New Date (Optional)</label>
                    <input type="text" name="reason" class="form-control" placeholder="e.g., Extending repayment to next salary cycle">
                </div>
                <div style="display: flex; justify-content: flex-end; gap: 10px;">
                    <button type="button" class="btn btn-ivory" onclick="closeRescheduleLoanModal()">Cancel</button>
                    <button type="submit" class="btn btn-plum">Save New Due Date</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: EDIT SAVINGS VAULT LOAN -->
<div id="editSavingsLoanModal" class="modal-backdrop" onclick="if(event.target === this) closeEditSavingsLoanModal()">
    <div class="modal-box" style="max-width: 560px;">
        <div class="modal-header">
            <div>
                <div style="font-size: 10.5px; color: #5CE0B5; text-transform: uppercase; font-weight: 700;">Edit Savings Loan</div>
                <h3 id="edit_loan_modal_title" style="font-size: 16px;">Edit Savings Vault Loan</h3>
            </div>
            <button type="button" class="btn btn-coral btn-sm" onclick="closeEditSavingsLoanModal()">✕ Close</button>
        </div>
        <div class="modal-body" style="max-height: 78vh; overflow-y: auto;">
            <form id="editSavingsLoanForm" method="POST" style="display: flex; flex-direction: column; gap: 13px;">
                @csrf
                @method('PUT')

                <div class="form-grid" style="grid-template-columns: 1.4fr 1fr;">
                    <div class="form-group">
                        <label class="form-label">Loan Title</label>
                        <input type="text" name="title" id="edit_loan_title" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Payment Method</label>
                        <select name="payment_method_id" id="edit_loan_pm" class="form-control">
                            @foreach($paymentMethods as $pm)
                                <option value="{{ $pm->id }}">{{ $pm->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Purpose / Notes (Optional)</label>
                    <input type="text" name="purpose" id="edit_loan_purpose" class="form-control">
                </div>

                <div class="form-grid" style="grid-template-columns: repeat(2, 1fr);">
                    <div class="form-group">
                        <label class="form-label">Borrowing Date</label>
                        <input type="date" name="borrowed_date" id="edit_loan_borrowed_date" class="form-control mono" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Repayment Due Date</label>
                        <input type="date" name="due_date" id="edit_loan_due_date" class="form-control mono" required>
                    </div>
                </div>

                <!-- Immediate Expense vs Monthly Net Balance Split -->
                <div style="background-color: #FFFBF2; border: 1px solid #F2D79B; border-radius: 12px; padding: 12px 14px; display: flex; flex-direction: column; gap: 10px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 6px; flex-wrap: wrap;">
                        <label class="form-label" style="margin: 0;">Expensed Immediately ({{ $user->currency }})</label>
                        <span class="mono" style="font-size: 11px; color: var(--text-muted);">
                            Principal: <strong id="edit_loan_principal_disp" style="color: var(--text-dark);">—</strong>
                        </span>
                    </div>
                    <input type="number"
                           step="0.01"
                           min="0"
                           name="immediate_expense_amount"
                           id="edit_loan_immediate_expense"
                           class="form-control mono"
                           oninput="updateEditLoanSplitPreview()">

                    <div id="edit_loan_category_grid" class="form-grid" style="grid-template-columns: repeat(2, 1fr);">
                        <div class="form-group" style="margin: 0;">
                            <label class="form-label">Expense Category</label>
                            <select name="expense_category_id" id="edit_loan_expense_category" class="form-control" onchange="syncEditLoanSubcategories()">
                                @foreach($expenseCategories as $cat)
                                    <option value="{{ $cat->id }}" data-subcategories='@json($cat->subcategories)'>{{ $cat->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group" style="margin: 0;">
                            <label class="form-label">Subcategory (Optional)</label>
                            <select name="expense_subcategory_id" id="edit_loan_expense_subcategory" class="form-control">
                                <option value="">General / Unspecified</option>
                            </select>
                        </div>
                    </div>

                    <div style="background-color: #FFFFFF; border: 1px solid #E6CFA0; border-radius: 9px; padding: 8px 11px; display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; font-size: 11.5px;">
                        <div>
                            <div style="font-size: 9.5px; text-transform: uppercase; font-weight: 700; color: var(--text-muted);">Expensed Now</div>
                            <div id="edit_loan_split_exp_disp" class="mono" style="font-size: 13px; font-weight: 800; color: var(--coral-dark); margin-top: 2px;">—</div>
                        </div>
                        <div>
                            <div style="font-size: 9.5px; text-transform: uppercase; font-weight: 700; color: var(--text-muted);">Added to Monthly Balance</div>
                            <div id="edit_loan_split_bal_disp" class="mono" style="font-size: 13px; font-weight: 800; color: var(--blue); margin-top: 2px;">—</div>
                        </div>
                    </div>
                </div>

                <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-top: 4px; padding-top: 10px; border-top: 1px solid var(--ivory-border);">
                    <button type="button"
                            class="btn btn-coral btn-sm"
                            onclick="confirmDeleteSavingsLoan()">
                        Delete Loan & Restore Vault
                    </button>
                    <div style="display: inline-flex; gap: 8px;">
                        <button type="button" class="btn btn-ivory" onclick="closeEditSavingsLoanModal()">Cancel</button>
                        <button type="submit" class="btn btn-emerald">Save Loan Changes</button>
                    </div>
                </div>
            </form>
            <form id="deleteSavingsLoanForm" method="POST" style="display: none;">
                @csrf
                @method('DELETE')
            </form>
        </div>
    </div>
</div>
