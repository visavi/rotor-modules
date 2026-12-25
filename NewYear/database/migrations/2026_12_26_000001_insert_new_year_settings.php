<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private const array SETTINGS = [
        ['name' => 'new_year_from',      'value' => '20.12'],
        ['name' => 'new_year_to',        'value' => '10.01'],
        ['name' => 'new_year_snow',      'value' => 1],
        ['name' => 'new_year_logo',      'value' => 1],
        ['name' => 'new_year_avatars',   'value' => 1],
        ['name' => 'new_year_garland',   'value' => 1],
        ['name' => 'new_year_countdown', 'value' => 1],
        ['name' => 'new_year_fireworks', 'value' => 1],
        ['name' => 'new_year_snowdrift', 'value' => 1],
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
