<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_keys', function (Blueprint $table) {
            // Stored only for publishable keys — they're public by design, merchants expect to
            // re-read them from the dashboard. Secret keys remain hash-only.
            $table->string('plaintext', 128)->nullable()->after('last_four');
        });

        Schema::table('merchants', function (Blueprint $table) {
            $table->timestamp('live_activation_requested_at', 6)->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('api_keys', function (Blueprint $table) {
            $table->dropColumn('plaintext');
        });

        Schema::table('merchants', function (Blueprint $table) {
            $table->dropColumn('live_activation_requested_at');
        });
    }
};
