<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('customer_email', 255)->nullable()->after('rail');
            $table->string('customer_name', 255)->nullable()->after('customer_email');
            $table->string('customer_phone', 32)->nullable()->after('customer_name');

            $table->index(['merchant_id', 'customer_email'], 'idx_transactions_merchant_customer_email');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('idx_transactions_merchant_customer_email');
            $table->dropColumn(['customer_email', 'customer_name', 'customer_phone']);
        });
    }
};
