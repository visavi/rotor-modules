<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // Раньше загрузки проверялись всегда: где они уже есть, так и останется, на новом сайте — выключено
        DB::table('settings')->insertOrIgnore([
            ['name' => 'down_moderation', 'value' => (int) DB::table('downs')->exists()],
        ]);
    }

    public function down(): void
    {
        DB::table('settings')->where('name', 'down_moderation')->delete();
    }
};
