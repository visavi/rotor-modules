<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('settings')->insertOrIgnore([
            ['name' => 'reaction_author_percent', 'value' => 50],
        ]);
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('name', [
            'reaction_author_percent',
        ])->delete();
    }
};
