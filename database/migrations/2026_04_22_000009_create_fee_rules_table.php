<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('fee_schedule_id');
            $table->enum('rail', ['nip', 'card', 'ussd', 'qr', 'internal']);
            $table->char('currency', 3);
            $table->bigInteger('flat_minor')->default(0);
            $table->unsignedInteger('percentage_bps')->default(0);
            $table->bigInteger('cap_minor')->nullable();
            $table->bigInteger('floor_minor')->nullable();
            $table->bigInteger('min_amount_minor')->nullable();
            $table->bigInteger('max_amount_minor')->nullable();
            $table->unsignedInteger('scheme_expense_bps')->default(0);
            $table->bigInteger('scheme_expense_flat_minor')->default(0);
            $table->timestamp('effective_from', 6);
            $table->timestamp('effective_to', 6)->nullable();

            $table->index(['fee_schedule_id', 'rail', 'currency', 'effective_from'], 'idx_fee_rules_schedule');

            $table->foreign('fee_schedule_id', 'fk_fee_rules_schedule')
                ->references('id')->on('fee_schedules');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_rules');
    }
};
