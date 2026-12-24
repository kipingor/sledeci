<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Payroll posting needs these. New installs get them from ChartOfAccountsSeeder. */
return new class extends Migration
{
    public function up(): void
    {
        $parent = DB::table('chart_of_accounts')->where('code', '3200')->value('id');
        if (! $parent) {
            return;
        }

        foreach ([
            ['3220', 'PAYE Payable', 'tax_payable', 322],
            ['3230', 'SHIF Payable', 'accrued_liability', 323],
            ['3240', 'NSSF Payable', 'accrued_liability', 324],
            ['3250', 'Housing Levy Payable', 'accrued_liability', 325],
            ['3260', 'Other Payroll Deductions Payable', 'accrued_liability', 326],
        ] as [$code, $name, $subType, $sort]) {
            DB::table('chart_of_accounts')->insertOrIgnore([
                'code' => $code, 'name' => $name, 'type' => 'liability', 'sub_type' => $subType,
                'normal_balance' => 'credit', 'parent_id' => $parent, 'sort_order' => $sort,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Kept: the accounts may already hold postings.
    }
};
