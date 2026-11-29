<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('savings_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('reference_code', 32)->index();
            $table->string('title', 180);
            $table->text('purpose')->nullable();
            $table->decimal('principal_amount', 15, 2);
            $table->decimal('repaid_amount', 15, 2)->default(0.00);
            $table->decimal('remaining_amount', 15, 2);
            $table->date('borrowed_date');
            $table->date('original_due_date');
            $table->date('due_date')->index();
            $table->date('repaid_at')->nullable();
            $table->string('status', 25)->default('active')->index(); // active, partial, repaid
            $table->unsignedSmallInteger('reschedule_count')->default(0);
            $table->foreignId('expense_transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->foreignId('payment_method_id')->nullable()->constrained('payment_methods')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'due_date'], 'idx_sav_loans_user_status_due');
        });

        Schema::create('savings_loan_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('savings_loan_id')->constrained('savings_loans')->cascadeOnDelete();
            $table->foreignId('financial_goal_id')->nullable()->constrained('financial_goals')->nullOnDelete();
            $table->string('goal_title_snapshot', 160);
            $table->string('goal_color_snapshot', 20)->default('#2D9F78');
            $table->decimal('principal_taken', 15, 2);
            $table->decimal('repaid_amount', 15, 2)->default(0.00);
            $table->decimal('remaining_amount', 15, 2);
            $table->foreignId('withdrawal_record_id')->nullable()->constrained('savings_records')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('savings_loan_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('savings_loan_id')->constrained('savings_loans')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('event_type', 30)->index(); // disbursed, expensed, repayment, rescheduled, settled
            $table->string('title', 180);
            $table->text('details')->nullable();
            $table->decimal('amount', 15, 2)->nullable();
            $table->date('event_date');
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('savings_loan_events');
        Schema::dropIfExists('savings_loan_sources');
        Schema::dropIfExists('savings_loans');
    }
};
