<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_split_groups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('merchant_id');
            $table->string('name', 128);
            $table->char('currency', 3)->default('NGN');
            // Who bears the cost of transaction (COT / processing fee):
            //   - 'account'    → merchant's residual share (default; matches Paystack "account")
            //   - 'subaccount' → a single named settlement account eats the fee
            //   - 'all'        → fee is prorated across all split entries proportional to their share
            $table->enum('bearer_type', ['account', 'subaccount', 'all'])->default('account');
            $table->unsignedBigInteger('bearer_subaccount_id')->nullable();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['merchant_id', 'name'], 'uk_split_groups_name');
            $table->index('merchant_id', 'idx_split_groups_merchant');

            $table->foreign('merchant_id', 'fk_split_groups_merchant')
                ->references('id')->on('merchants')
                ->cascadeOnDelete();

            $table->foreign('bearer_subaccount_id', 'fk_split_groups_bearer')
                ->references('id')->on('merchant_settlement_accounts')
                ->nullOnDelete();
        });

        Schema::create('merchant_split_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('split_group_id');
            $table->unsignedBigInteger('subaccount_id');
            // 'percentage' stores basis points (10000 = 100%); 'flat' stores minor units.
            $table->enum('mode', ['percentage', 'flat']);
            $table->bigInteger('value');
            $table->string('label', 128)->nullable();
            $table->smallInteger('sort_order')->default(0);
            $table->timestamp('created_at', 6)->useCurrent();

            $table->unique(['split_group_id', 'subaccount_id'], 'uk_split_entries_pair');
            $table->index('split_group_id', 'idx_split_entries_group');

            $table->foreign('split_group_id', 'fk_split_entries_group')
                ->references('id')->on('merchant_split_groups')
                ->cascadeOnDelete();

            $table->foreign('subaccount_id', 'fk_split_entries_subaccount')
                ->references('id')->on('merchant_settlement_accounts')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_split_entries');
        Schema::dropIfExists('merchant_split_groups');
    }
};
