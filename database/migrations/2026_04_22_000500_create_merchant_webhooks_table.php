<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_webhooks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('merchant_id');
            $table->string('url', 2048);
            $table->string('signing_secret', 128);
            $table->timestamp('last_delivered_at', 6)->nullable();
            $table->unsignedSmallInteger('last_response_status')->nullable();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            // Phase 1: one webhook URL per merchant.
            $table->unique('merchant_id', 'uk_merchant_webhooks_merchant');

            $table->foreign('merchant_id', 'fk_merchant_webhooks_merchant')
                ->references('id')->on('merchants')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_webhooks');
    }
};
