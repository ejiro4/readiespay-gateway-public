<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchant_settlement_accounts', function (Blueprint $table) {
            $table->string('bank_name', 255)->nullable()->after('bank_code');
            $table->string('label', 128)->nullable()->after('account_name');
            $table->boolean('is_default')->default(false)->after('is_active');
            $table->index(['merchant_id', 'is_default'], 'idx_msa_default');
        });
    }

    public function down(): void
    {
        Schema::table('merchant_settlement_accounts', function (Blueprint $table) {
            $table->dropIndex('idx_msa_default');
            $table->dropColumn(['bank_name', 'label', 'is_default']);
        });
    }
};
