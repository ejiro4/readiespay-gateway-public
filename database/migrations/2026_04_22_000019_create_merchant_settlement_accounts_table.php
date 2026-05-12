<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_settlement_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('merchant_id');
            $table->char('bank_code', 6);
            $table->char('nuban', 10);
            $table->string('account_name', 255);
            $table->boolean('is_active')->default(true);
            $table->timestamp('verified_at', 6)->nullable();
            $table->enum('verified_via', ['nibss_name_enquiry'])->nullable();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->index(['merchant_id', 'is_active'], 'idx_msa_active');

            $table->foreign('merchant_id', 'fk_msa_merchant')
                ->references('id')->on('merchants')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_settlement_accounts');
    }
};
