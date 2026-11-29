<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('recurring_transaction_id')->constrained('recurring_transactions')->cascadeOnDelete();
            $table->date('due_date')->index();
            $table->decimal('scheduled_amount', 15, 2);
            $table->decimal('paid_amount', 15, 2)->default(0.00);
            $table->decimal('remaining_amount', 15, 2);
            $table->string('status', 20)->default('partial')->index(); // partial, paid
            $table->date('last_paid_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'due_date'], 'idx_rec_inst_user_status_due');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('recurring_installment_id')
                ->nullable()
                ->after('recurring_transaction_id')
                ->constrained('recurring_installments')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recurring_installment_id');
        });

        Schema::dropIfExists('recurring_installments');
    }
};
