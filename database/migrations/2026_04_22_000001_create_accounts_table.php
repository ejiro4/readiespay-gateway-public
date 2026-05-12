<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64);
            $table->enum('owner_type', ['system', 'merchant', 'customer']);
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->enum('type', ['asset', 'liability', 'income', 'expense', 'equity']);
            $table->enum('normal_side', ['debit', 'credit']);
            $table->char('currency', 3);
            $table->enum('status', ['active', 'frozen', 'closed'])->default('active');
            $table->json('metadata')->nullable();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique('code', 'uk_accounts_code');
            $table->index(['owner_type', 'owner_id'], 'idx_accounts_owner');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
