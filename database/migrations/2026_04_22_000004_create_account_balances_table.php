<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_balances', function (Blueprint $table) {
            $table->unsignedBigInteger('account_id')->primary();
            $table->bigInteger('balance_minor')->default(0);
            $table->char('currency', 3);
            $table->unsignedBigInteger('version')->default(0);
            $table->timestamp('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->foreign('account_id', 'fk_balances_account')
                ->references('id')->on('accounts');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_balances');
    }
};
