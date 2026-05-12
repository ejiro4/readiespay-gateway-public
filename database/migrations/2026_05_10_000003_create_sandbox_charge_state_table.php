<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sandbox_charge_state', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transaction_id');
            $table->char('pan_last_four', 4)->nullable();
            $table->boolean('otp_required')->default(false);
            $table->unsignedTinyInteger('otp_attempts')->default(0);
            $table->timestamp('settle_at', 6)->nullable();
            $table->boolean('terminal')->default(false);
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique('transaction_id', 'uk_sandbox_charge_state_transaction');

            $table->foreign('transaction_id', 'fk_sandbox_charge_state_transaction')
                ->references('id')->on('transactions')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sandbox_charge_state');
    }
};
