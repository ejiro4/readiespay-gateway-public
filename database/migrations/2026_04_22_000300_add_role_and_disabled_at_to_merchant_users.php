<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchant_users', function (Blueprint $table) {
            $table->enum('role', ['owner', 'developer', 'support', 'viewer'])
                ->default('owner')
                ->after('email');
            $table->timestamp('disabled_at', 6)->nullable()->after('email_verified_at');
            $table->index(['merchant_id', 'role'], 'idx_merchant_users_merchant_role');
            $table->index('disabled_at', 'idx_merchant_users_disabled');
        });

        // Backfill existing rows — first user per merchant becomes owner (already default).
        DB::statement('UPDATE merchant_users SET role = ? WHERE role IS NULL', ['owner']);
    }

    public function down(): void
    {
        Schema::table('merchant_users', function (Blueprint $table) {
            $table->dropIndex('idx_merchant_users_merchant_role');
            $table->dropIndex('idx_merchant_users_disabled');
            $table->dropColumn(['role', 'disabled_at']);
        });
    }
};
