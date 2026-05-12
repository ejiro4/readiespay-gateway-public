<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->unsignedBigInteger('merchant_id');
            $table->string('key_value', 128);
            $table->char('request_hash', 64);
            $table->unsignedBigInteger('transaction_id');
            $table->json('response_snapshot')->nullable();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('expires_at', 6);

            $table->primary(['merchant_id', 'key_value']);
            $table->index('expires_at', 'idx_idempotency_expiry');

            $table->foreign('transaction_id', 'fk_idempotency_transaction')
                ->references('id')->on('transactions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
