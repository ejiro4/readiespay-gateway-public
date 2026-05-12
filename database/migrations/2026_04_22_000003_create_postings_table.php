<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('postings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transaction_id');
            $table->unsignedBigInteger('account_id');
            $table->enum('side', ['debit', 'credit']);
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->unsignedSmallInteger('sequence');
            $table->timestamp('posted_at', 6)->useCurrent();

            $table->unique(['transaction_id', 'sequence'], 'uk_postings_tx_seq');
            $table->index(['account_id', 'posted_at', 'id'], 'idx_postings_account_time');

            $table->foreign('transaction_id', 'fk_postings_transaction')
                ->references('id')->on('transactions');
            $table->foreign('account_id', 'fk_postings_account')
                ->references('id')->on('accounts');
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE postings ADD CONSTRAINT ck_postings_amount_positive CHECK (amount_minor > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('postings');
    }
};
