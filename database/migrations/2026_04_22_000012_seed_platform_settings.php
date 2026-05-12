<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $settings = [
            ['key' => 'fee.schedule_code',             'value' => 'default',          'type' => 'string'],
            ['key' => 'settlement.cycle',              'value' => 't_plus_1',         'type' => 'enum'],
            ['key' => 'settlement.cutoff_time_wat',    'value' => '17:00',            'type' => 'string'],
            ['key' => 'settlement.auto_payout',        'value' => true,               'type' => 'bool'],
            ['key' => 'settlement.min_payout_minor',   'value' => 100000,             'type' => 'int'],
            ['key' => 'reserve.enabled',               'value' => false,              'type' => 'bool'],
            ['key' => 'reserve.percentage_bps',        'value' => 0,                  'type' => 'int'],
            ['key' => 'reserve.duration_days',         'value' => 30,                 'type' => 'int'],
            ['key' => 'reserve.cap_minor',             'value' => null,               'type' => 'int'],
            ['key' => 'hold.pending_duration_minutes', 'value' => 0,                  'type' => 'int'],
            ['key' => 'wallet.allow_negative',         'value' => false,              'type' => 'bool'],
            ['key' => 'wallet.negative_cap_minor',     'value' => 0,                  'type' => 'int'],
            ['key' => 'wallet.writeoff_account',       'value' => 'chargeback_loss',  'type' => 'string'],
            ['key' => 'limits.single_txn_minor',       'value' => 50000000,           'type' => 'int'],
            ['key' => 'limits.daily_volume_minor',     'value' => null,               'type' => 'int'],
        ];

        foreach ($settings as $s) {
            DB::table('platform_settings')->insert([
                'scope_rail' => null,
                'key_name' => $s['key'],
                'value' => json_encode($s['value']),
                'value_type' => $s['type'],
            ]);
        }
    }

    public function down(): void
    {
        DB::table('platform_settings')->whereIn('key_name', [
            'fee.schedule_code', 'settlement.cycle', 'settlement.cutoff_time_wat',
            'settlement.auto_payout', 'settlement.min_payout_minor',
            'reserve.enabled', 'reserve.percentage_bps', 'reserve.duration_days', 'reserve.cap_minor',
            'hold.pending_duration_minutes',
            'wallet.allow_negative', 'wallet.negative_cap_minor', 'wallet.writeoff_account',
            'limits.single_txn_minor', 'limits.daily_volume_minor',
        ])->whereNull('scope_rail')->delete();
    }
};
