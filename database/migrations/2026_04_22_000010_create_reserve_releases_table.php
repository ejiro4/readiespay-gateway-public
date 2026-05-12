<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reserve_releases', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('merchant_id');
            $table->unsignedBigInteger('source_tx_id');
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->timestamp('release_at', 6);
            $table->unsignedBigInteger('released_tx_id')->nullable();
            $table->timestamp('released_at', 6)->nullable();
            $table->enum('status', ['scheduled', 'released', 'cancelled'])->default('scheduled');
            $table->timestamp('created_at', 6)->useCurrent();

            $table->index(['status', 'release_at'], 'idx_reserve_due');

            $table->foreign('source_tx_id', 'fk_reserve_source')
                ->references('id')->on('transactions');
            $table->foreign('released_tx_id', 'fk_reserve_released')
                ->references('id')->on('transactions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reserve_releases');
    }
};
