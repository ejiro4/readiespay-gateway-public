<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->enum('mode', ['sandbox', 'live'])->default('live')->after('rail');
            $table->string('error_code', 64)->nullable()->after('status');
            $table->string('failure_reason', 255)->nullable()->after('error_code');

            $table->index(['merchant_id', 'mode', 'created_at'], 'idx_transactions_merchant_mode');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('idx_transactions_merchant_mode');
            $table->dropColumn(['mode', 'error_code', 'failure_reason']);
        });
    }
};
