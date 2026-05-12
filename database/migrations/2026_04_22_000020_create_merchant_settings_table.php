<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('merchant_id');
            $table->enum('scope_rail', ['nip', 'card', 'ussd', 'qr', 'internal'])->nullable();
            $table->string('key_name', 128);
            $table->json('value');
            $table->enum('value_type', ['string', 'int', 'decimal', 'bool', 'enum', 'json']);
            $table->string('reason', 255)->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique(['merchant_id', 'scope_rail', 'key_name'], 'uk_merchant_settings');

            $table->foreign('merchant_id', 'fk_merchant_settings_merchant')
                ->references('id')->on('merchants')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_settings');
    }
};
