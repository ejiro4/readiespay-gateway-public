<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_users', function (Blueprint $table) {
            $table->id();
            $table->string('email', 255)->unique();
            $table->string('name', 255)->nullable();
            $table->string('password', 255);
            $table->enum('role', ['super_admin', 'compliance', 'support'])->default('compliance');
            $table->timestamp('last_login_at', 6)->nullable();
            $table->timestamp('disabled_at', 6)->nullable();
            $table->rememberToken();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->index('role', 'idx_admin_users_role');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_users');
    }
};
