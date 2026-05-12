<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $accounts = [
            ['code' => 'nip_clearing',       'type' => 'asset',     'normal_side' => 'debit'],
            ['code' => 'isw_receivable',     'type' => 'asset',     'normal_side' => 'debit'],
            ['code' => 'bank_operating',     'type' => 'asset',     'normal_side' => 'debit'],
            ['code' => 'settlement_payable', 'type' => 'liability', 'normal_side' => 'credit'],
            ['code' => 'fee_income',         'type' => 'income',    'normal_side' => 'credit'],
            ['code' => 'scheme_expense',     'type' => 'expense',   'normal_side' => 'debit'],
            ['code' => 'chargeback_loss',    'type' => 'expense',   'normal_side' => 'debit'],
            ['code' => 'suspense',           'type' => 'equity',    'normal_side' => 'credit'],
            ['code' => 'rounding',           'type' => 'equity',    'normal_side' => 'credit'],
        ];

        foreach ($accounts as $a) {
            DB::table('accounts')->insert([
                'code' => $a['code'],
                'owner_type' => 'system',
                'owner_id' => null,
                'type' => $a['type'],
                'normal_side' => $a['normal_side'],
                'currency' => 'NGN',
                'status' => 'active',
            ]);
        }

        DB::statement(
            "INSERT INTO account_balances (account_id, balance_minor, currency, version)
             SELECT id, 0, 'NGN', 0 FROM accounts WHERE owner_type = 'system'"
        );
    }

    public function down(): void
    {
        $systemAccountIds = DB::table('accounts')->where('owner_type', 'system')->pluck('id');
        DB::table('account_balances')->whereIn('account_id', $systemAccountIds)->delete();
        DB::table('accounts')->where('owner_type', 'system')->delete();
    }
};
