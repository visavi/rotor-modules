<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('articles', 'adult')) {
            return;
        }

        Schema::table('articles', function (Blueprint $table) {
            // Отметка 18+
            $table->boolean('adult')->default(false)->after('draft');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('articles', 'adult')) {
            return;
        }

        Schema::table('articles', function (Blueprint $table) {
            $table->dropColumn('adult');
        });
    }
};
