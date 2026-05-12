<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kyc_submissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('merchant_id');
            $table->enum('tier', ['tier1', 'tier2', 'tier3']);
            $table->enum('submission_type', ['sole_prop', 'ltd', 'mda', 'aggregator']);
            $table->enum('status', ['pending', 'under_review', 'approved', 'rejected', 'needs_corrections'])->default('pending');

            $table->char('bvn', 11)->nullable();
            $table->timestamp('bvn_verified_at', 6)->nullable();
            $table->string('rc_number', 32)->nullable();
            $table->string('tin', 32)->nullable();

            $table->json('directors')->nullable();
            $table->json('documents')->nullable();
            $table->json('risk_flags')->nullable();
            $table->json('rejection_reasons')->nullable();

            $table->unsignedBigInteger('reviewer_id')->nullable();
            $table->timestamp('reviewed_at', 6)->nullable();
            $table->timestamp('submitted_at', 6);

            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent()->useCurrentOnUpdate();

            $table->index(['merchant_id', 'status'], 'idx_kyc_merchant_status');
            $table->index(['status', 'submitted_at'], 'idx_kyc_queue');

            $table->foreign('merchant_id', 'fk_kyc_merchant')
                ->references('id')->on('merchants')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kyc_submissions');
    }
};
