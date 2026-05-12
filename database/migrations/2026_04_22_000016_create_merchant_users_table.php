<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('merchant_id');
            $table->string('name', 255)->nullable();
            $table->string('email', 255);
            $table->timestamp('email_verified_at', 6)->nullable();
            $table->string('password', 255);
            $table->timestamp('accepted_tos_at', 6)->nullable();
            $table->rememberToken();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->unique('email', 'uk_merchant_users_email');
            $table->index('merchant_id', 'idx_merchant_users_merchant');

            $table->foreign('merchant_id', 'fk_merchant_users_merchant')
                ->references('id')->on('merchants')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_users');
    }
};
