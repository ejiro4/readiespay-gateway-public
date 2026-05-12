<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $scheduleId = DB::table('fee_schedules')->insertGetId([
            'code' => 'default',
            'name' => 'Default Fee Schedule',
            'description' => 'Standard ReadiesPay fees for new merchants',
            'is_default' => true,
        ]);

        $effectiveFrom = Carbon::now()->format('Y-m-d H:i:s.u');

        DB::table('fee_rules')->insert([
            [
                'fee_schedule_id' => $scheduleId,
                'rail' => 'nip',
                'currency' => 'NGN',
                'flat_minor' => 0,
                'percentage_bps' => 150,
                'cap_minor' => 200000,
                'floor_minor' => 0,
                'scheme_expense_bps' => 0,
                'scheme_expense_flat_minor' => 0,
                'effective_from' => $effectiveFrom,
            ],
            [
                'fee_schedule_id' => $scheduleId,
                'rail' => 'card',
                'currency' => 'NGN',
                'flat_minor' => 0,
                'percentage_bps' => 150,
                'cap_minor' => 200000,
                'floor_minor' => 0,
                'scheme_expense_bps' => 100,
                'scheme_expense_flat_minor' => 0,
                'effective_from' => $effectiveFrom,
            ],
        ]);
    }

    public function down(): void
    {
        $scheduleId = DB::table('fee_schedules')->where('code', 'default')->value('id');
        if ($scheduleId) {
            DB::table('fee_rules')->where('fee_schedule_id', $scheduleId)->delete();
            DB::table('fee_schedules')->where('id', $scheduleId)->delete();
        }
    }
};
