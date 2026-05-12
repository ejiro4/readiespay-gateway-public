<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchants', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['developer', 'sole_prop', 'ltd', 'mda', 'aggregator', 'bank'])->default('developer');
            $table->enum('status', ['sandbox', 'under_review', 'live', 'suspended', 'closed'])->default('sandbox');

            $table->string('business_name', 255)->nullable();
            $table->string('industry_mcc', 8)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('support_email', 255)->nullable();
            $table->string('support_phone', 32)->nullable();
            $table->enum('expected_volume_band', ['lt_5m', '5m_50m', '50m_500m', 'gt_500m'])->nullable();

            $table->enum('kyc_tier_current', ['tier1', 'tier2', 'tier3'])->default('tier1');
            $table->enum('kyc_tier_target', ['tier1', 'tier2', 'tier3'])->default('tier1');

            $table->unsignedBigInteger('fee_schedule_id')->nullable();
            $table->json('risk_flags')->nullable();

            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->index(['status', 'type'], 'idx_merchants_status_type');
            $table->index('business_name', 'idx_merchants_business_name');

            $table->foreign('fee_schedule_id', 'fk_merchants_fee_schedule')
                ->references('id')->on('fee_schedules');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchants');
    }
};
