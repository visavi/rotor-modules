<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $settings = [
            ['name' => 'down_paid',      'value' => 0],
            ['name' => 'down_paid_fee',  'value' => 10],
            ['name' => 'down_price_max', 'value' => 100000],
        ];

        foreach ($settings as $setting) {
            DB::table('settings')->insertOrIgnore($setting);
        }
    }

    public function down(): void
    {
    }
};
