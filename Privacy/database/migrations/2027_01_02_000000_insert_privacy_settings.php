<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('settings')->insertOrIgnore([
            ['name' => 'privacy_cookie_mode', 'value' => 'off'],
            ['name' => 'privacy_cookie_text', 'value' => ''],
        ]);
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('name', ['privacy_cookie_mode', 'privacy_cookie_text'])->delete();
    }
};
