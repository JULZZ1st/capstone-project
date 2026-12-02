<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class November2026BankReconciliationDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(November2026FundRequestBankDemoSeeder::class);
    }
}
