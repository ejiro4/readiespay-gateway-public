<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('merchant_id');
            $table->enum('environment', ['sandbox', 'live']);
            $table->enum('key_type', ['publishable', 'secret']);
            $table->char('key_hash', 64);
            $table->string('key_prefix', 24);
            $table->char('last_four', 4);
            $table->string('name', 255)->nullable();
            $table->timestamp('last_used_at', 6)->nullable();
            $table->timestamp('revoked_at', 6)->nullable();
            $table->timestamp('created_at', 6)->useCurrent();

            $table->unique('key_hash', 'uk_api_keys_hash');
            $table->index(['merchant_id', 'environment', 'key_type'], 'idx_api_keys_lookup');
            $table->index('revoked_at', 'idx_api_keys_revoked');

            $table->foreign('merchant_id', 'fk_api_keys_merchant')
                ->references('id')->on('merchants')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_keys');
    }
};
