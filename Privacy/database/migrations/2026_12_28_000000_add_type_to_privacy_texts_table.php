<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('privacy_texts', 'type')) {
            // Всё, что сохранено раньше, — тексты согласия
            Schema::table('privacy_texts', function (Blueprint $table) {
                $table->string('type', 20)->default('consent')->after('id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('privacy_texts', 'type')) {
            // Без типа политика стала бы новой версией согласия
            DB::table('privacy_texts')->where('type', '!=', 'consent')->delete();
            Schema::table('privacy_texts', static fn (Blueprint $table) => $table->dropColumn('type'));
        }
    }
};
