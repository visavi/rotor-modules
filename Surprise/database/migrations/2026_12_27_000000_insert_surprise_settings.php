<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private const array SETTINGS = [
        ['name' => 'surprise_from', 'value' => '25.12'],
        ['name' => 'surprise_to',   'value' => '05.01'],
    ];

    public function up(): void
    {
        DB::table('settings')->insertOrIgnore(self::SETTINGS);
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('name', array_column(self::SETTINGS, 'name'))->delete();
    }
};
