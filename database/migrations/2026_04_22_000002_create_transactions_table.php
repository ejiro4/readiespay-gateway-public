<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->char('reference', 26);
            $table->enum('type', [
                'payment', 'payout', 'refund', 'chargeback', 'fee',
                'reversal', 'fx', 'adjustment', 'reserve_release',
            ]);
            $table->enum('status', ['pending', 'posted', 'reversed', 'failed'])->default('pending');
            $table->unsignedBigInteger('merchant_id')->nullable();
            $table->enum('rail', ['nip', 'card', 'ussd', 'qr', 'internal'])->nullable();
            $table->bigInteger('gross_amount_minor');
            $table->bigInteger('fee_amount_minor')->default(0);
            $table->bigInteger('net_amount_minor');
            $table->char('currency', 3);
            $table->string('idempotency_key', 128)->nullable();
            $table->string('external_reference', 128)->nullable();
            $table->string('narration', 255)->nullable();
            $table->json('settings_snapshot')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('posted_at', 6)->nullable();
            $table->timestamp('reversed_at', 6)->nullable();
            $table->unsignedBigInteger('reversed_by')->nullable();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique('reference', 'uk_transactions_reference');
            $table->unique(['merchant_id', 'idempotency_key'], 'uk_transactions_idempotency');
            $table->index(['merchant_id', 'created_at'], 'idx_transactions_merchant');
            $table->index('external_reference', 'idx_transactions_external');
            $table->index(['status', 'created_at'], 'idx_transactions_status');

            $table->foreign('reversed_by', 'fk_transactions_reversed_by')
                ->references('id')->on('transactions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
